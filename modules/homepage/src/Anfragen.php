<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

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
    public const ABGABE = ['karte' => 'E-Rezept auf die Versichertenkarte', 'abholen' => 'In der Praxis abholen'];
    private const INFO = 'praxisherz-anfrage-v1';
    private const INFO2 = 'praxisherz-anfrage-v2';
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    public const ROUTE = '/?rest_route=/praxisherz/v1/anfragen';
    /** Höchstens so viele Überweisungen und Anliegen in einer Anfrage (Plugin: PRAXISHERZ_ANFRAGE_UEBERWEISUNGEN). */
    public const MAX_UEBERWEISUNGEN = 5;
    public const MAX_TEILE = 8;
    /** Link zur Online-Terminbuchung (z. B. von T2med): nur https, höchstens so lang. */
    public const TERMIN_MAX = 500;

    /** Austauschordner mit dem Modul Telefon. */
    public static string $austausch = '/var/spool/praxisherz/austausch/homepage_telefon';

    // ---- Einstellungen ---------------------------------------------------------------------------------------------------

    /**
     * Terminbuchung aus Einrichtung → Praxisdaten → Internet merken (der Hintergrunddienst kennt sie sonst nicht). Ein eigener, gleicher Wert entfällt;
     * nach einer Änderung überträgt der Dienst „anfragen“ neu (nicht hier: Seitenaufrufe warten nicht auf WordPress).
     */
    public static function praxisMerken(array $internet): void {
        $neu = self::terminGueltig((string)($internet['termin'] ?? '')) ? (string)$internet['termin'] : '';
        $vorher = self::einstellungen();
        if ($neu !== '' && $vorher['eigen'] === $neu) {
            $d = json_decode(Speicher::wert('anfrage'), true);
            Speicher::setzen('anfrage', (string)json_encode(['termin' => ''] + (array)$d));
        }
        if (Speicher::wert('praxis_termin') === $neu) return;
        Speicher::setzen('praxis_termin', $neu);
        if ($vorher['aktiv'] && self::einstellungen()['termin'] !== $vorher['termin']) Speicher::setzen('praxis_web_neu', '1');
    }

    /** @return array{aktiv:bool, knopf:bool, arten:list<string>, termin:string, eigen:string, kachel:bool} termin = was gilt, eigen = abweichender eigener Link */
    public static function einstellungen(): array {
        $d = json_decode(Speicher::wert('anfrage'), true);
        $arten = is_array($d['arten'] ?? null) ? array_values(array_intersect(array_keys(self::ARTEN), $d['arten'])) : array_keys(self::ARTEN);
        $eigen = is_string($d['termin'] ?? null) && self::terminGueltig($d['termin']) ? $d['termin'] : '';
        $kachel = ($d['kachel'] ?? true) !== false;
        $termin = $kachel ? ($eigen !== '' ? $eigen : Speicher::wert('praxis_termin')) : '';
        return ['aktiv' => ($d['aktiv'] ?? false) === true, 'knopf' => ($d['knopf'] ?? true) === true, 'arten' => $arten, 'termin' => $termin, 'eigen' => $eigen, 'kachel' => $kachel];
    }

    /** Link zur Terminbuchung: https, ohne Leerzeichen und Anführungszeichen (gleiche Regel wie praxisherz_anfrage_termin im Plugin). */
    public static function terminGueltig(string $url): bool {
        return strlen($url) <= self::TERMIN_MAX && preg_match('~^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?([/?#][^\s"\'<>\\\\]*)?$~D', $url) === 1;
    }

    public static function speichern(\PraxisherzModul $k, bool $aktiv, bool $knopf, array $arten, string $termin = '', bool $kachel = true): void {
        $arten = array_values(array_intersect(array_keys(self::ARTEN), array_map('strval', $arten)));
        $termin = trim($termin);
        if ($termin !== '' && !self::terminGueltig($termin)) throw new \InvalidArgumentException('Der Link zur Terminbuchung muss mit https:// beginnen (ohne Leerzeichen).');
        if ($termin === Speicher::wert('praxis_termin')) $termin = '';   // gleich wie in den Praxisdaten: nicht doppelt führen
        if ($aktiv && !$arten && (!$kachel || ($termin === '' && Speicher::wert('praxis_termin') === ''))) throw new \InvalidArgumentException('Bitte mindestens eine Art wählen (Rezept, Überweisung oder Sonstiges) oder den Link zur Terminbuchung eintragen.');
        if ($aktiv) self::schluessel($k);
        Speicher::setzen('anfrage', (string)json_encode(['aktiv' => $aktiv, 'knopf' => $knopf, 'arten' => $arten, 'termin' => $termin, 'kachel' => $kachel]));
    }

    /** Für die Übertragung an WordPress: öffentlicher Schlüssel und Einstellungen, oder null (Formular aus). */
    public static function fuerHomepage(\PraxisherzModul $k): ?array {
        $e = self::einstellungen();
        if (!$e['aktiv']) return null;
        return ['schluessel' => self::schluessel($k)['oeffentlich'], 'arten' => $e['arten'], 'knopf' => $e['knopf'], 'termin' => $e['termin']];
    }

    // ---- Schlüssel ---------------------------------------------------------------------------------------------------------

    /** Ab dieser Plugin-Version kennt WordPress Hybridschlüssel (Fassung 2); ein älteres Plugin schaltete die Anfrage sonst ab. */
    public const PLUGIN_HYBRID = '0.9.0';

    /**
     * Welches Verfahren der Schlüssel der Online-Anfrage haben soll: hybrid (X25519 + ML-KEM-768), wenn dieser Server ML-KEM kann und das
     * Plugin es kennt (Version aus der letzten Übertragung). @return array{hybrid:bool, grund:string} grund = ''|mlkem|plugin
     */
    public static function verfahren(): array {
        if (!Mlkem::verfuegbar()) return ['hybrid' => false, 'grund' => 'mlkem'];
        $wp = json_decode(Speicher::wert('plugin_wp'), true);
        $v = is_array($wp) && is_string($wp['version'] ?? null) ? $wp['version'] : '';
        if ($v === '' || !version_compare($v, self::PLUGIN_HYBRID, '>=')) return ['hybrid' => false, 'grund' => 'plugin'];
        return ['hybrid' => true, 'grund' => ''];
    }

    /** Ist der gespeicherte öffentliche Schlüssel hybrid („PHQ1“, 1220 Byte)? */
    public static function istHybrid(string $oeffentlichB64): bool {
        $roh = base64_decode($oeffentlichB64, true);
        return $roh !== false && strlen($roh) === 1220 && str_starts_with($roh, 'PHQ1');
    }

    /**
     * Schlüsselpaar der Online-Anfrage: öffentlicher Teil (Base64) für den Browser, geheimer Teil nur verschlüsselt mit dem Modulschlüssel
     * der Basis. Hybrid „PHQ1“ + X25519 + ML-KEM-768 (geheim = JSON {x, m}), sonst P-256 (geheim = PEM). Ein P-256-Schlüssel wird ersetzt,
     * sobald das Hybridverfahren geht.
     * @return array{oeffentlich:string, geheim:string}
     */
    public static function schluessel(\PraxisherzModul $k, string $name = 'anfrage'): array {
        // $name: eigenes Paar je Verwendung (anfrage = Online-Anfrage, bewerbung = Bewerbungen); Zweck der Verschlüsselung gleich dem Namen.
        $pub = Speicher::wert($name . '_oeffentlich');
        $geheim = Speicher::wert($name . '_geheim');
        $hybrid = self::verfahren()['hybrid'];
        if ($pub !== '' && $geheim !== '' && (self::istHybrid($pub) || !$hybrid)) return ['oeffentlich' => $pub, 'geheim' => $geheim];
        $paar = null;
        if ($hybrid && ($m = Mlkem::erzeugen()) !== null) {
            $x = random_bytes(32);
            $paar = [base64_encode('PHQ1' . sodium_crypto_scalarmult_base($x) . $m['ek']), (string)json_encode(['x' => base64_encode($x), 'm' => base64_encode($m['seed'])])];
        }
        if ($paar === null) {
            if ($pub !== '' && $geheim !== '') return ['oeffentlich' => $pub, 'geheim' => $geheim];
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            if ($key === false || !openssl_pkey_export($key, $pem)) throw new \RuntimeException('Schlüssel für die Online-Anfrage ließ sich nicht erzeugen.');
            $der = base64_decode((string)preg_replace('/-----[A-Z ]+-----|\s+/', '', (string)(openssl_pkey_get_details($key)['key'] ?? '')), true);
            if ($der === false || strlen($der) !== 91 || !str_starts_with(bin2hex($der), self::SPKI_P256)) throw new \RuntimeException('Schlüssel für die Online-Anfrage ließ sich nicht erzeugen.');
            $paar = [base64_encode($der), $pem];
        }
        $geheim = $k->verschluesseln($paar[1], $name);
        Speicher::setzen($name . '_geheim', $geheim);
        Speicher::setzen($name . '_oeffentlich', $paar[0]);
        return ['oeffentlich' => $paar[0], 'geheim' => $geheim];
    }

    // ---- Entschlüsseln und prüfen ------------------------------------------------------------------------------------------

    /**
     * Paket aus dem Browser entschlüsseln. Fassung 1: {v:1, epk (65 Byte P-256), iv, ct}, ECDH → HKDF-SHA-256 (Salz epk, Info INFO) → AES-256-GCM
     * (Zusatzdaten INFO). Fassung 2: {v:2, epk (X25519, 32), kem (ML-KEM-768, 1088), iv, ct}, ML-KEM- ‖ X25519-Geheimnis → HKDF (Salz epk ‖ kem,
     * Info INFO2) → AES-256-GCM (Zusatzdaten INFO2). $geheim: P-256-Schlüssel oder Text (PEM bzw. JSON {x, m}).
     */
    public static function entschluesseln(array $paket, \OpenSSLAsymmetricKey|string $geheim, string $info = self::INFO, string $info2 = self::INFO2): array {
        $epk = base64_decode((string)($paket['epk'] ?? ''), true);
        $iv = base64_decode((string)($paket['iv'] ?? ''), true);
        $ct = base64_decode((string)($paket['ct'] ?? ''), true);
        if ($epk === false || $iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) < 17 || strlen($ct) > 20000) throw new \InvalidArgumentException('Unbekanntes Format.');
        if (is_string($geheim) && !str_starts_with($geheim, '{')) {
            $geheim = openssl_pkey_get_private($geheim);
            if ($geheim === false) throw new \RuntimeException('Schlüssel');
        }
        if (($paket['v'] ?? null) === 2) {
            $kem = base64_decode((string)($paket['kem'] ?? ''), true);
            $g = is_string($geheim) ? json_decode($geheim, true) : null;
            $x = is_array($g) ? base64_decode((string)($g['x'] ?? ''), true) : false;
            $m = is_array($g) ? base64_decode((string)($g['m'] ?? ''), true) : false;
            if (strlen($epk) !== 32 || $kem === false || strlen($kem) !== 1088) throw new \InvalidArgumentException('Unbekanntes Format.');
            if ($x === false || $m === false || strlen($x) !== 32) throw new \InvalidArgumentException('Schlüssel passt nicht.');
            try {
                $xg = sodium_crypto_scalarmult($x, $epk);
            } catch (\SodiumException) {
                throw new \InvalidArgumentException('Schlüssel passt nicht.');
            }
            $schluessel = hash_hkdf('sha256', Mlkem::entkapseln($m, $kem) . $xg, 32, $info2, $epk . $kem);
            $zusatz = $info2;
        } elseif (($paket['v'] ?? null) === 1 && $geheim instanceof \OpenSSLAsymmetricKey && strlen($epk) === 65 && $epk[0] === "\x04") {
            $peer = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::SPKI_P256) . $epk), 64, "\n") . "-----END PUBLIC KEY-----\n");
            $gemeinsam = $peer === false ? false : openssl_pkey_derive($peer, $geheim, 32);
            if ($gemeinsam === false || strlen($gemeinsam) !== 32) throw new \InvalidArgumentException('Schlüssel passt nicht.');
            $schluessel = hash_hkdf('sha256', $gemeinsam, 32, $info, $epk);
            $zusatz = $info;
        } else {
            throw new \InvalidArgumentException('Unbekanntes Format.');
        }
        $klar = openssl_decrypt(substr($ct, 0, -16), 'aes-256-gcm', $schluessel, OPENSSL_RAW_DATA, $iv, substr($ct, -16), $zusatz);
        $d = $klar === false ? null : json_decode($klar, true);
        if (!is_array($d)) throw new \InvalidArgumentException('Inhalt beschädigt oder verändert.');
        unset($d['fuell']);      // Füllzeichen: Der Browser bringt jedes Paket auf eine feste Länge (ab Plugin 0.15.0)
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
     * Inhalt prüfen und ins Format der Anliegen bringen. Verworfen (Ausnahme) wird nur, was sicher kein echtes Anliegen ist: unbekannte Art,
     * fehlende Einwilligung, kaputte Zeichen oder mehr als zwei Links (Spam). Fehlerhafte Angaben (Name, Geburtsdatum, Telefon, Medikamente …)
     * kommen trotzdem im Telefon an, mit dem Feld „pruefen“ (was nicht stimmt); die Eingabe bleibt so, wie sie geschickt wurde (gekürzt).
     * Eine Anfrage trägt ein oder mehrere Anliegen ({anliegen: [{art, …}, …]}, dazu mehrere Überweisungen). Die Anfrage bleibt
     * im Telefon eine Karte: bei einem Anliegen wie bisher, bei mehreren als „Mehrere Anliegen“ mit einer Liste zum Abhaken (anliegen_liste).
     */
    public static function pruefen(array $d, int $zeit): array {
        if (($d['einwilligung'] ?? false) !== true) throw new \InvalidArgumentException('Einwilligung');
        $roh = is_array($d['anliegen'] ?? null) ? array_values($d['anliegen']) : [];
        $roh = array_values(array_filter($roh, static fn($a) => is_array($a) && isset(self::ARTEN[(string)($a['art'] ?? '')])));
        if (!$roh) throw new \InvalidArgumentException('Art');
        $maengel = [];
        // Text holen; zu lang oder leer (Pflicht) ist ein Mangel, kein Grund zum Verwerfen.
        $feld = static function (mixed $w, int $max, string $name, bool $pflicht = false, bool $zeilen = false) use (&$maengel): string {
            $t = self::text($w, 100000, false, $zeilen);
            if (mb_strlen($t) > $max) { $maengel[] = $name . ' zu lang (gekürzt)'; $t = mb_substr($t, 0, $max); }
            if ($pflicht && $t === '') $maengel[] = $name . ' fehlt';
            return $t;
        };
        $name = '/^[\p{L}][\p{L}\p{M} .\'-]{0,59}$/uD';
        $vorname = $feld($d['vorname'] ?? '', 60, 'Vorname', true);
        $nachname = $feld($d['nachname'] ?? '', 60, 'Nachname', true);
        if ($vorname !== '' && !preg_match($name, $vorname)) $maengel[] = 'Vorname enthält ungewöhnliche Zeichen';
        if ($nachname !== '' && !preg_match($name, $nachname)) $maengel[] = 'Nachname enthält ungewöhnliche Zeichen';
        $gebRoh = is_string($d['geburtsdatum'] ?? null) ? mb_substr(trim($d['geburtsdatum']), 0, 20) : '';
        $geb = \DateTimeImmutable::createFromFormat('!Y-m-d', $gebRoh, new \DateTimeZone('Europe/Berlin'));
        if ($geb && $geb->format('Y-m-d') === $gebRoh && (int)$geb->format('Y') >= 1900 && $geb->getTimestamp() <= $zeit) {
            $gebText = $geb->format('d.m.Y');
        } else {
            $gebText = (string)preg_replace('/[^0-9.\/ -]/', '', $gebRoh);
            $maengel[] = $gebRoh === '' ? 'Geburtsdatum fehlt' : 'Geburtsdatum ungültig';
        }
        $telefon = $feld($d['telefon'] ?? '', 30, 'Telefonnummer', true);
        if ($telefon !== '' && (!preg_match('/^\+?[0-9 ()\/-]{6,30}$/D', $telefon) || strlen((string)preg_replace('/\D/', '', $telefon)) < 6)) $maengel[] = 'Telefonnummer ungültig';
        $p = ['quelle' => 'homepage', 'vorname' => $vorname, 'nachname' => $nachname, 'geburtsdatum' => $gebText, 'telefon' => $telefon];

        // Anliegen einzeln prüfen: höchstens ein Rezept und ein sonstiges Anliegen, höchstens MAX_UEBERWEISUNGEN Überweisungen.
        $teile = [];
        $zahl = ['rezept' => 0, 'ueberweisung' => 0, 'sonstiges' => 0];
        $grenze = ['rezept' => 1, 'ueberweisung' => self::MAX_UEBERWEISUNGEN, 'sonstiges' => 1];
        foreach (array_slice($roh, 0, self::MAX_TEILE + 4) as $a) {
            $art = (string)$a['art'];
            if (++$zahl[$art] > $grenze[$art] || count($teile) >= self::MAX_TEILE) { $maengel[] = 'zu viele Anliegen (gekürzt)'; continue; }
            $t = ['typ' => self::TYP[$art]];
            if ($art === 'rezept') {
                $zeilen = [];
                foreach (array_slice(is_array($a['medikamente'] ?? null) ? $a['medikamente'] : [], 0, 11) as $m) {
                    if (!is_array($m)) continue;
                    $mn = $feld($m['name'] ?? '', 80, 'Medikament');
                    if ($mn === '') continue;
                    $zusatz = trim($feld($m['staerke'] ?? '', 30, 'Stärke') . ' ' . $feld($m['menge'] ?? '', 30, 'Menge'));
                    $zeilen[] = $mn . ($zusatz !== '' ? ' – ' . $zusatz : '');
                }
                if (!$zeilen) $maengel[] = 'kein Medikament angegeben';
                if (count($zeilen) > 10) { $maengel[] = 'mehr als 10 Medikamente (gekürzt)'; $zeilen = array_slice($zeilen, 0, 10); }
                $t['medikamente'] = implode("\n", $zeilen);
                $abgabe = (string)($a['abgabe'] ?? '');
                if (!in_array($abgabe, ['karte', 'abholen'], true)) $maengel[] = 'Abgabe nicht gewählt';
                else $t['abgabe'] = self::ABGABE[$abgabe];
            } elseif ($art === 'ueberweisung') {
                $t['fachrichtung'] = $feld($a['fachrichtung'] ?? '', 80, 'Fachrichtung', true);
                $t['grund'] = $feld($a['grund'] ?? '', 500, 'Grund', false, true);
                $t['abgabe'] = self::ABGABE['abholen'];   // Überweisungen gibt es nur zum Abholen (kein Versand per Post)
            } else {
                $t['anliegen'] = $feld($a['nachricht'] ?? '', 1500, 'Anliegen', true, true);
            }
            $teile[] = $t;
        }
        $alles = (string)json_encode([$p, $teile], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (preg_match_all('#https?://|www\.#i', $alles) > 2) throw new \InvalidArgumentException('Links');
        if (count($teile) === 1) {
            $typ = $teile[0]['typ'];
            unset($teile[0]['typ']);
            $p += $teile[0];
        } else {
            $typ = 'mehrere_anliegen';
            $p['anliegen_liste'] = $teile;
        }
        if ($maengel) $p['pruefen'] = 'Bitte prüfen: ' . implode(', ', array_unique($maengel)) . '.';
        $p['_kienzlefon'] = ['erstellt_am' => date('c', $zeit)];
        return ['typ' => $typ, 'received_at' => date('c', $zeit), 'payload' => $p];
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
     * Anfragen bei WordPress abholen (Dienst praxisherz-homepage-anfragen, jede Minute): bis zu fünf Runden mit je höchstens 50 Anfragen;
     * jede Runde quittiert die zuvor übernommenen (WordPress löscht sie dann). Unlesbare oder unsinnige Anfragen werden verworfen und
     * ebenfalls quittiert. Ohne Telefon-Modul bleiben sie verschlüsselt in WordPress liegen.
     */
    public static function abholen(\PraxisherzModul $k): array {
        if (!Homepage::eingerichtet() || Speicher::wert('anfrage_geheim') === '') return ['zeit' => time(), 'ok' => true, 'meldung' => 'aus', 'neu' => 0, 'verworfen' => 0];
        $telefon = self::telefonSchluessel();
        if ($telefon === null) return self::festhalten(false, 'Das Modul Telefon fehlt oder ist noch nicht verbunden; die Anfragen bleiben verschlüsselt auf der Homepage.');
        try {
            $geheim = $k->entschluesseln(Speicher::wert('anfrage_geheim'), 'anfrage');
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
                } catch (\InvalidArgumentException $x) {
                    $verworfen++;        // unlesbar oder sicher kein Anliegen (Spam): löschen, Grund merken (ohne Inhalt)
                    self::verworfenMerken($x->getMessage(), $zeit);
                } catch (\Throwable) {
                    continue;            // Austauschordner gerade nicht beschreibbar: liegen lassen, später erneut
                }
                $quittung[] = $wpId;
                Speicher::setzen('anfrage_quittung', (string)json_encode($quittung));
            }
        }
        Homepage::schluesselPruefen($k, 'anfrage', $antwort);
        return self::festhalten(true, '', $neu, $verworfen);
    }

    /** Gründe fürs Verwerfen in Alltagssprache (die Ausnahmen tragen nur Kurzwörter, nie Inhalte). */
    public const VERWORFEN = ['Links' => 'mehr als zwei Links (Spam)', 'Einwilligung' => 'ohne Einwilligung', 'Art' => 'unbekannte Art', 'Zeichenkodierung' => 'unlesbare Zeichen'];

    /** Verworfene Anfrage festhalten: nur Zeit und Grund, höchstens 50 Einträge, 30 Tage. */
    private static function verworfenMerken(string $grund, int $zeit): void {
        $l = self::verworfen();
        $l[] = ['zeit' => $zeit, 'grund' => self::VERWORFEN[$grund] ?? 'nicht lesbar oder beschädigt'];
        Speicher::setzen('anfrage_verworfen', (string)json_encode(array_slice($l, -50), JSON_UNESCAPED_UNICODE));
    }

    /** @return list<array{zeit:int,grund:string}> verworfene Anfragen der letzten 30 Tage */
    public static function verworfen(): array {
        $l = json_decode(Speicher::wert('anfrage_verworfen'), true);
        return array_values(array_filter(is_array($l) ? $l : [], static fn($x) => is_array($x) && (int)($x['zeit'] ?? 0) > time() - 30 * 86400 && is_string($x['grund'] ?? null)));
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
