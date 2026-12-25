<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Termin zu einem Anliegen aus dem Modul Telefon (docs/MODUL-SCHNITTSTELLE.md, „Termin am Anliegen“). Der Kalender vergibt, der Browser trägt nur den Klick:
 * Das Telefon legt Patient, Nummer, Anlass und Wünsche verschlüsselt in den Ordner kalender_telefon/uebergabe und gibt dem Browser einen einmaligen Code (120 s).
 * Zurück geht nur die Standdatei kalender_telefon/termine/<Anliegen>.json: Uhrzeit, Stand, SMS, wer – nie Patient, Terminart oder Anlass. Sie entsteht allein aus
 * der Datenbank (abgleichen); ließ sie sich nicht schreiben, holt das der nächste Aufruf nach. Je Anliegen gilt höchstens ein Termin.
 */
final class Anliegen {
    public static string $austausch = '/var/spool/praxisherz/austausch/kalender_telefon';
    /** Sekunden, die eine Übergabe gilt; so lange darf die Seite „Andere Zeit“ danach offen bleiben. */
    public const FRIST = 120;
    public const SEITE = 7200;
    public const VORGANG = '/^[A-Za-z0-9_-]{1,80}$/D';
    private const LEBT = "('halten', 'vorgemerkt', 'gebucht', 'da')";
    private const SCHRITTE = "('vergeben', 'eingeschoben', 'verlegt', 'verlegen zurückgenommen', 'abgesagt', 'per Link abgesagt', 'auf Wunsch abgesagt', 'allen abgesagt', 'zurückgenommen', 'zurückgeholt', 'online gebucht', 'am Telefon gebucht')";
    private const ABGELAUFEN = 'Das hat zu lange gedauert. Es wurde nichts vergeben. Bitte noch einmal klicken.';

    public static function ordnerDa(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    // ---- Was am Anliegen steht --------------------------------------------------------------------------------------

    /** So viele Terminarten stehen am Anliegen höchstens zur Wahl; die übrigen gibt es unter „Andere Zeit“. */
    private const ARTEN = 8;

    /** Terminarten mit eingetragenen Zeiten. @return list<array<string,mixed>> */
    private static function arten(): array { return array_values(array_filter(Terminarten::liste(), static fn(array $a): bool => Zeitplan::hatZeiten((string)$a['kennung']))); }

    /** Sind Terminzeiten eingetragen? Sonst sagt das Telefon auch nicht „Erst den Patienten wählen“. */
    public static function da(): bool { return self::arten() !== []; }

    /**
     * Angebot für das Anliegen (POST /kalender/patient-karte, nur = „angebot“): die drei nächsten freien Zeiten, seine offenen Termine und der Wortlaut der SMS
     * an eine hinterlegte Nummer. null = keine Terminzeiten eingetragen, dann bleibt am Anliegen alles wie ohne Kalender.
     * @return array<string,mixed>|null
     */
    public static function angebot(\PraxisherzModul $k, string $base, array $patient): ?array {
        $arten = array_slice(self::arten(), 0, self::ARTEN);
        if (!$arten) return null;
        $paket = Oeffnung::paket($k); $sms = $k->nachrichtenBereit()['sms'];
        $je = array_map(static fn(array $art): array => ['art' => (string)$art['kennung'], 'name' => (string)$art['name'], 'dauer' => (int)$art['dauer'],
            'zeiten' => array_map(static fn(array $p): array => ['beginn' => $p['beginn'], 'nah' => Zeit::nah($p['tag']), 'uhr' => $p['uhr'], 'wann' => self::wann($p['beginn']), 'satz' => Zeit::satz($p['tag'], $p['uhr'], Anruf::istAnruf($art))], Frei::naechste((string)$art['kennung'], $paket, 3)),
            'sms' => $sms ? Nachricht::text($k, ['hinweis' => (string)$art['hinweis'], 'art_name' => (string)$art['name'], 'anruf' => Anruf::istAnruf($art), 'patient' => $patient], 'neu', true, Nachricht::WANN) : ''], $arten);
        // Gewählt ist zuerst die erste Terminart; hat die Praxis mehrere, stehen alle zur Wahl
        return $je[0] + (count($je) > 1 ? ['arten' => $je] : []) + ['seite' => $base . '/vergeben',
            'termine' => array_map(static fn(array $t): array => ['wann' => self::wann($t['beginn']), 'name' => $t['art_name'], 'link' => $base . '/?tag=' . $t['tag'] . '&id=' . $t['id'] . '#t' . $t['id']], Termine::fuerPatient($k, $patient, true)),
            'platz' => Nachricht::WANN] + (($link = Terminlink::angebot($k, $patient)) ? ['link' => $link] : []);
    }

    /** „Di 12.01., 10:30 Uhr“ */
    public static function wann(int $beginn): string { return Zeit::kurz(Zeit::tagVon($beginn)) . ', ' . Zeit::uhrVon($beginn) . ' Uhr'; }

    // ---- Übergabe einlösen ------------------------------------------------------------------------------------------

    /** Dateiname und Schlüssel stecken nur im Code; auf der Platte liegt nichts Lesbares. */
    public static function name(string $code): string { return bin2hex(sodium_crypto_generichash('praxisherz-termin-v1|datei', (string)hex2bin($code), 16)); }
    public static function schluessel(string $code): string { return sodium_crypto_generichash('praxisherz-termin-v1|schluessel', (string)hex2bin($code), SODIUM_CRYPTO_SECRETBOX_KEYBYTES); }

    /**
     * Übergabe einmal lesen; die Datei ist danach weg, auch wenn sie nicht passt. Sie gilt nur für die Person, die im Telefon geklickt hat.
     * @return array{vorgang:string, kennung:string, fuer:string, patient:array<string,string>, handy:string, rueckruf:string, weg:string, stimmt:bool, anlass:string, rezept:bool, au:bool}
     */
    public static function lesen(mixed $code, string $login): array {
        $weg = new \InvalidArgumentException(self::ABGELAUFEN);
        if (!is_string($code) || !preg_match('/^[0-9a-f]{32}$/D', $code) || !self::ordnerDa()) throw $weg;
        $ordner = self::$austausch . '/uebergabe';
        $datei = $ordner . '/' . self::name($code) . '.json';
        // Wer zuerst umbenennt, hat sie: Zwei Anfragen mit demselben Code ergeben höchstens eine Vergabe
        $mein = $ordner . '/.' . bin2hex(random_bytes(8)) . '.offen';
        if (is_link($datei) || !@rename($datei, $mein)) throw $weg;
        $roh = (int)@filesize($mein) <= 20000 ? (string)@file_get_contents($mein) : '';
        @unlink($mein);
        $huelle = json_decode($roh, true);
        $kiste = is_array($huelle) && ($huelle['v'] ?? null) === 1 && is_string($huelle['daten'] ?? null) ? base64_decode($huelle['daten'], true) : false;
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $klar = is_string($kiste) && strlen($kiste) > $n ? sodium_crypto_secretbox_open(substr($kiste, $n), substr($kiste, 0, $n), self::schluessel($code)) : false;
        $d = $klar !== false ? json_decode($klar, true) : null;
        $zeit = is_array($d) && is_int($d['zeit'] ?? null) ? $d['zeit'] : 0;
        if (!is_array($d) || $zeit < time() - self::FRIST || $zeit > time() + 60 || ($d['login'] ?? '') !== $login || $login === '' || !preg_match(self::VORGANG, (string)($d['vorgang'] ?? '')) || !preg_match('/^[0-9a-f]{32}$/D', (string)($d['kennung'] ?? ''))) throw $weg;
        $t = static fn(string $f): string => is_string($d[$f] ?? null) ? $d[$f] : '';
        return ['vorgang' => $d['vorgang'], 'kennung' => $d['kennung'], 'fuer' => mb_substr($t('fuer'), 0, 4000), 'patient' => Angaben::patient(is_array($d['patient'] ?? null) ? $d['patient'] : []), 'handy' => \PraxisherzModul::handy($t('handy')), 'rueckruf' => Anruf::sauber($t('rueckruf')),
            'weg' => $t('weg'), 'stimmt' => ($d['stimmt'] ?? false) === true, 'anlass' => mb_substr($t('anlass'), 0, Angaben::TEXT_MAX), 'rezept' => ($d['rezept'] ?? false) === true, 'au' => ($d['au'] ?? false) === true];
    }

    /** Übergaben, die niemand eingelöst hat, und Reste früherer Seiten. */
    private static function aufraeumen(): void {
        foreach (array_merge(@glob(self::$austausch . '/uebergabe/*.json') ?: [], @glob(self::$austausch . '/uebergabe/.*.{offen,tmp}', GLOB_BRACE) ?: []) as $f) if (!is_link($f) && abs(time() - (int)@filemtime($f)) > self::FRIST + 60) @unlink($f);
        Speicher::tun('DELETE FROM uebergaben WHERE zeit < ?', [time() - self::SEITE]);
    }

    /** „Andere Zeit“: Angaben bis zum Vergeben hier behalten, damit sie nie in einer Adresse stehen. @return string Kennung für /vergeben?vorgang= */
    public static function merken(\PraxisherzModul $k, mixed $code, string $login): string {
        return self::merkenDaten($k, self::lesen($code, $login), $login);
    }

    /** Dasselbe ohne Anliegen, zum Beispiel aus einem Terminlink, den niemand benutzt hat; vorgang darf dann '' sein. @param array<string,mixed> $d wie lesen() @return string Kennung für /vergeben?vorgang= */
    public static function merkenDaten(\PraxisherzModul $k, array $d, string $login): string {
        self::aufraeumen();
        $id = bin2hex(random_bytes(16));
        Speicher::tun('INSERT INTO uebergaben(id, login, daten, zeit) VALUES(?, ?, ?, ?)', [$id, $login, $k->verschluesseln((string)json_encode($d, JSON_UNESCAPED_UNICODE), 'termin'), time()]);
        return $id;
    }

    /** Die gemerkten Angaben dieser Person; null = zu alt, fremd oder schon vergeben. @return array<string,mixed>|null */
    public static function gemerkt(\PraxisherzModul $k, mixed $id, string $login): ?array {
        $z = is_string($id) && preg_match('/^[0-9a-f]{32}$/D', $id) ? Speicher::zeile('SELECT daten FROM uebergaben WHERE id = ? AND login = ? AND zeit > CAST(? AS INTEGER)', [$id, $login, time() - self::SEITE]) : null;
        if (!$z) return null;
        try { $d = json_decode($k->entschluesseln((string)$z['daten'], 'termin'), true); } catch (\Throwable) { return null; }
        return is_array($d) ? $d : null;
    }

    // ---- Vergeben ---------------------------------------------------------------------------------------------------

    /** „Carla Beispiel hat für dieses Anliegen schon Di 12.01., 10:30 Uhr vergeben.“, '' = es gilt noch keiner */
    public static function schon(string $vorgang): string { $t = self::termin($vorgang); return $t ? self::schonText((int)$t['id'], (int)$t['beginn']) : ''; }

    /** Hat das Anliegen schon einen Termin, der gilt? */
    private static function termin(string $vorgang): ?array {
        if ($vorgang === '') return null;
        return Speicher::zeile('SELECT t.id, t.beginn FROM vorgaenge v JOIN termine t ON t.id = v.termin WHERE v.vorgang = ? AND t.stand IN ' . self::LEBT, [$vorgang]);
    }

    /**
     * Termin vergeben und dem Anliegen zuordnen, in einem Schritt: Zwei Klicks an zwei PCs ergeben einen Termin. $in wie Termine::vergeben.
     * $keiner = am Anliegen stand, dass der Patient sonst keinen Termin hat; stimmt das nicht mehr (auch aus einem zweiten Anliegen), geschieht nichts.
     * @return array{id:int, neu:bool, hinweise:list<string>}
     */
    private static function zuordnen(\PraxisherzModul $k, array $d, array $in, string $wer, bool $keiner = false): array {
        return Speicher::schreiben(static function () use ($k, $d, $in, $wer, $keiner): array {
            $da = self::termin($d['vorgang']);
            $selbst = Speicher::zeile('SELECT id FROM termine WHERE kennung = ?', [$in['kennung'] ?? '']);
            if ($da && (!$selbst || (int)$selbst['id'] !== (int)$da['id'])) throw new Schon(self::schonText((int)$da['id'], (int)$da['beginn']));
            if ($keiner && !$da && ($termine = Termine::fuerPatient($k, $d['patient'], true))) throw new \InvalidArgumentException('Der Patient hat inzwischen einen Termin: ' . self::wann($termine[0]['beginn']) . '. Bitte noch einmal ansehen.');
            $e = Termine::vergeben($k, $in, $wer);
            if ($d['vorgang'] !== '') { self::verbinden($d['vorgang'], $e['id'], $d['fuer']); Terminlink::anliegenHat($d['vorgang']); }
            return $e;
        });
    }

    private static function schonText(int $id, int $beginn): string {
        $wer = (string)(Speicher::zeile('SELECT wer FROM verlauf WHERE termin = ? AND was IN ' . self::SCHRITTE . ' ORDER BY id DESC LIMIT 1', [$id])['wer'] ?? '');
        return ($wer !== '' ? $wer . ' hat' : 'Es ist') . ' für dieses Anliegen schon ' . self::wann($beginn) . ' vergeben.';
    }

    /**
     * Ein Klick auf eine Zeit am Anliegen. $in: code, art, beginn, stimmt (Knopf „Nummer stimmt“ gedrückt), zweiter (seine anderen Termine standen da).
     * Wirft Belegt, Schon oder InvalidArgumentException; dann ist nichts vergeben. @return array<string,mixed> siehe ergebnis()
     */
    public static function vergeben(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $d = self::lesen($in['code'] ?? null, $login);
        $e = self::zuordnen($k, $d, ['terminart' => $in['art'] ?? '', 'beginn' => $in['beginn'] ?? '', 'patient' => $d['patient'], 'handy' => $d['handy'], 'anlass' => $d['anlass'], 'rezept' => $d['rezept'], 'au_fragen' => $d['au'], 'kennung' => $d['kennung'], 'quelle' => 'telefon', 'schon' => 1] + ($d['rueckruf'] !== '' ? ['rueckruf' => $d['rueckruf']] : []), $wer, empty($in['zweiter']));
        if ($e['neu']) {
            [$n, $grund] = self::sms($k, $d, !empty($in['stimmt']), $e['id'], $wer);
            Rueckgaengig::merken($login, 'vergeben', [$e['id']], $n);
        }
        self::abgleichen($k);
        return self::ergebnis($k, $e['id'], $login) + ['grund' => $grund ?? ''];
    }

    /** Bestätigung nach den Regeln der SMS; geht keine, bleibt der Termin und das Anliegen offen. @return array{0:list<int>, 1:string} Nummern der Nachrichten, sonst der Grund */
    private static function sms(\PraxisherzModul $k, array $d, bool $stimmt, int $id, string $wer): array {
        if ($d['weg'] !== 'sms') return [[], ''];                                                     // stand so vor dem Klick da: per E-Mail oder anrufen
        try {
            if ($stimmt && $d['stimmt'] && $d['handy'] !== '') Kontakt::bestaetigen($d['patient'], $d['handy'], $wer);      // zuerst: So stand es am Knopf, auch wenn gerade keine SMS geht
            if (!$k->nachrichtenBereit()['sms']) throw new \InvalidArgumentException('SMS ist nicht eingerichtet.');
            return [[Nachricht::senden($k, $id, 'neu', $wer, '', false, true)], ''];
        } catch (\InvalidArgumentException $e) { return [[], $e->getMessage()]; }
    }

    /** Seite „Andere Zeit“: dasselbe über das gewöhnliche Formular. Der Patient steht fest und kommt nie aus dem Formular. @param array<string,mixed> $in Formular */
    public static function ausFormular(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $d = self::gemerkt($k, $in['vorgang'] ?? null, $login) ?? throw new \InvalidArgumentException('Die Angaben aus dem Telefon sind nicht mehr da. Bitte dort noch einmal auf „Andere Zeit“ klicken.');
        return self::zuordnen($k, $d, ['patient' => $d['patient'], 'au_fragen' => $d['au']] + $in, $wer);
    }

    /**
     * Stand eines Klicks, dessen Antwort nicht ankam. stand = unbekannt: Es wurde nichts vergeben. Damit das so bleibt, gilt der Code danach nicht mehr – sonst vergäbe
     * eine Anfrage, die noch unterwegs ist, erst nach dieser Auskunft. @return array<string,mixed>
     */
    public static function stand(\PraxisherzModul $k, mixed $kennung, string $login, mixed $code = null): array {
        $t = is_string($kennung) && preg_match('/^[0-9a-f]{32}$/D', $kennung) ? Speicher::zeile('SELECT t.id FROM termine t JOIN vorgaenge v ON v.termin = t.id WHERE t.kennung = ?', [$kennung]) : null;
        if (!$t) {
            if (is_string($kennung) && ($l = Terminlink::stand($k, $kennung)) !== null) return $l;       // „Link schicken“ statt einer Uhrzeit
            if (is_string($code) && preg_match('/^[0-9a-f]{32}$/D', $code) && self::ordnerDa()) @unlink(self::$austausch . '/uebergabe/' . self::name($code) . '.json');
            return ['stand' => 'unbekannt'];
        }
        self::abgleichen($k);
        return self::ergebnis($k, (int)$t['id'], $login);
    }

    /** @return array{stand:string, termin:int, beginn:int, wann:string, sms:string, rueck:array{id:int,rest:int}|null, link:string} */
    private static function ergebnis(\PraxisherzModul $k, int $id, string $login): array {
        $z = self::zeilen('WHERE v.termin = ?', [$id])[0];
        $r = Rueckgaengig::offen($k, $login);
        $da = $r ? Speicher::zahl("SELECT COUNT(*) FROM rueck, json_each(rueck.termine) j WHERE rueck.id = ? AND j.value = CAST(? AS INTEGER) AND rueck.aktion = 'vergeben'", [$r['id'], $id]) : 0;
        return ['stand' => $z['stand'], 'termin' => $id, 'beginn' => $z['beginn'], 'wann' => self::wann($z['beginn']), 'sms' => $z['sms'], 'rueck' => $da ? ['id' => $r['id'], 'rest' => $r['rest']] : null, 'link' => self::link($z['beginn'], $id)];
    }

    private static function link(int $beginn, int $id): string { return Ansicht::u('/?tag=' . Zeit::tagVon($beginn) . '&id=' . $id . '#t' . $id); }

    /** „Rückgängig“ am Anliegen: Termin und SMS zusammen oder gar nicht. $termin = der Termin, der dort steht. @return array<string,mixed> */
    public static function zurueck(\PraxisherzModul $k, mixed $termin, string $login, string $wer): array {
        $id = is_int($termin) || (is_string($termin) && ctype_digit($termin)) ? (int)$termin : 0;
        $z = self::zeilen('WHERE v.termin = ?', [$id])[0] ?? null;
        if (!$z) throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
        if ($z['stand'] !== 'zurueck') {                                                              // zweimal geklickt oder die Antwort kam nicht an: Er ist schon zurückgenommen
            $r = Speicher::zeile("SELECT rueck.id FROM rueck, json_each(rueck.termine) j WHERE login = ? AND aktion = 'vergeben' AND j.value = CAST(? AS INTEGER)", [$login, $id]);
            if (!$r) throw new \InvalidArgumentException('Das lässt sich hier nicht mehr zurücknehmen. Bitte im Kalender verlegen oder absagen.');
            try { Rueckgaengig::ausfuehren($k, (int)$r['id'], $login, $wer); }
            catch (\InvalidArgumentException $e) { throw str_contains($e->getMessage(), 'SMS') ? new \InvalidArgumentException('Zu spät: Die SMS ist schon unterwegs. Bitte im Kalender verlegen oder absagen.') : $e; }
        }
        self::abgleichen($k);
        return ['stand' => 'zurueck', 'termin' => $id];
    }

    // ---- Stand für das Telefon --------------------------------------------------------------------------------------

    /**
     * Was das Telefon wissen darf, frisch aus der Datenbank. sms = die letzte, die nicht angehalten wurde; nach dem Zurückholen zählt eine Absage nicht: Der Patient
     * weiß dann nicht, dass sein Termin wieder gilt. @return list<array<string,mixed>>
     */
    private static function zeilen(string $wo = '', array $w = []): array {
        $letzter = static fn(string $feld): string => "(SELECT $feld FROM verlauf WHERE termin = t.id AND was IN " . self::SCHRITTE . ' ORDER BY id DESC LIMIT 1)';
        $o = [];
        foreach (Speicher::zeilen('SELECT v.vorgang, v.termin, v.fuer, v.fassung, v.gemeldet, t.beginn, t.stand, t.ersetzt, t.menue, ' . $letzter('was') . ' AS was, ' . $letzter('wer') . ' AS wer, ' . $letzter('zeit') . ' AS zeit,
            ' . "(SELECT CASE WHEN n.art = 'absage' AND t.stand <> 'abgesagt' THEN 'keine' ELSE n.stand END FROM nachrichten n WHERE n.termin = t.id AND n.art <> 'verzug' AND n.stand <> 'zurueck' ORDER BY n.id DESC LIMIT 1) AS sms" . '
            FROM vorgaenge v JOIN termine t ON t.id = v.termin ' . $wo, $w) as $z) {
            $stand = $z['stand'] === 'abgesagt' ? ($z['was'] === 'zurückgenommen' ? 'zurueck' : 'abgesagt') : ($z['ersetzt'] !== null ? 'verlegt' : 'gebucht');
            $o[] = ['vorgang' => (string)$z['vorgang'], 'termin' => (int)$z['termin'], 'beginn' => (int)$z['beginn'], 'stand' => $stand, 'sms' => in_array($z['sms'], ['wartet', 'gesendet', 'fehler'], true) ? $z['sms'] : 'keine',
                'wer' => (string)$z['wer'], 'zeit' => (int)$z['zeit'], 'fuer' => (string)$z['fuer'], 'fassung' => (int)$z['fassung'], 'gemeldet' => (string)$z['gemeldet']]
                + (in_array($stand, ['abgesagt', 'zurueck'], true) && Ausfall::still((int)$z['termin']) ? ['still' => true] : [])      // Arzt fällt aus: Darum kümmert sich die Telefonliste, das Anliegen bleibt zu
                + ((int)$z['menue'] ? ['menue' => true] : []);                                       // nur dann: Sonst änderten sich die Standdateien aller Termine
        }
        return $o;
    }

    private static function wert(array $z): string { return substr(hash('sha256', (string)json_encode(array_diff_key($z, ['fassung' => 1, 'gemeldet' => 1]))), 0, 32); }
    /** $ordner = termine (hier) oder links (Terminlink) */
    private static function datei(string $vorgang, string $ordner = 'termine'): string { return self::$austausch . '/' . $ordner . '/' . $vorgang . '.json'; }
    public static function standDa(string $vorgang, string $ordner): bool { return @is_file(self::datei($vorgang, $ordner)); }
    public static function standWeg(string $vorgang, string $ordner): void { @unlink(self::datei($vorgang, $ordner)); }

    /** Dieser Termin gehört ab jetzt zu diesem Anliegen (in der Schreibsperre). $fuer = Angabe des Telefons, die es in der Standdatei wiederfindet */
    public static function verbinden(string $vorgang, int $termin, string $fuer): void {
        Speicher::tun('INSERT INTO vorgaenge(vorgang, termin, fuer) VALUES(?, ?, ?) ON CONFLICT(vorgang) DO UPDATE SET termin = excluded.termin, fuer = excluded.fuer', [$vorgang, $termin, $fuer]);
    }

    /** Wie verbinden, wenn dieses Anliegen noch keinen Termin hat, der gilt (Buchung über einen Terminlink) */
    public static function verbindenWennFrei(string $vorgang, int $termin, string $fuer): void { if (!self::termin($vorgang)) self::verbinden($vorgang, $termin, $fuer); }

    /** Standdateien schreiben, die fehlen oder nicht mehr stimmen. Wirft nie: Der Termin steht dann trotzdem, und der nächste Aufruf holt es nach. @return int geschrieben */
    public static function abgleichen(\PraxisherzModul $k): int {
        Terminlink::meldeStand();
        try {
            if (!self::ordnerDa()) return 0;
            $offen = static fn(): array => array_filter(self::zeilen(), static fn(array $z): bool => $z['gemeldet'] !== self::wert($z) || !@is_file(self::datei($z['vorgang'])));
            if (!$offen()) return 0;
            // In der Schreibsperre: Eine ältere Fassung überschreibt nie eine neuere, und was nicht auf der Platte steht, gilt nicht als gemeldet
            return Speicher::schreiben(static function () use ($offen): int {
                $n = 0;
                foreach ($offen() as $z) {
                    $fassung = max($z['fassung'] + 1, Zeit::jetzt());
                    if (!self::ablegen($z['vorgang'], ['format' => 1, 'fassung' => $fassung] + array_diff_key($z, ['gemeldet' => 1]))) continue;
                    Speicher::tun('UPDATE vorgaenge SET fassung = ?, gemeldet = ? WHERE vorgang = ?', [$fassung, self::wert($z), $z['vorgang']]);
                    $n++;
                }
                return $n;
            });
        } catch (\Throwable $e) { error_log('kalender: Stand für das Telefon: ' . get_class($e)); return 0; }
    }

    /** Standdatei in einem Zug schreiben. @param array<string,mixed> $d */
    public static function ablegen(string $vorgang, array $d, string $ordner = 'termine'): bool {
        $neu = (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!is_dir($o = self::$austausch . '/' . $ordner)) { @mkdir($o, 0770); @chmod($o, 0770); }
        $tmp = $o . '/.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $neu) !== strlen($neu)) { @unlink($tmp); return false; }
        @chmod($tmp, 0660);
        if (@rename($tmp, self::datei($vorgang, $ordner))) return true;
        @unlink($tmp);
        return false;
    }

    /** Vor dem Löschen vergangener Termine (Pflege): Zuordnung und Standdatei mitnehmen. @param list<mixed> $w */
    public static function loeschen(string $termine, array $w): void {
        foreach (Speicher::zeilen("SELECT vorgang FROM vorgaenge WHERE termin IN ($termine)", $w) as $z) @unlink(self::datei((string)$z['vorgang']));
        Speicher::tun("DELETE FROM vorgaenge WHERE termin IN ($termine)", $w);
        self::aufraeumen();
    }

    /** Anliegen zu einem Termin, '' = keines. */
    public static function zumTermin(int $id): string { return (string)(Speicher::zeile('SELECT vorgang FROM vorgaenge WHERE termin = ?', [$id])['vorgang'] ?? ''); }

    /** Adresse des Anliegens im Telefon, '' = diese Person öffnet das Telefon nicht. */
    public static function telefon(\PraxisherzModul $k, string $vorgang): string {
        foreach ($vorgang !== '' ? (array)($k->menue()['ids'] ?? []) : [] as $href => $id) if ($id === 'telefon') return $href . '?id=' . rawurlencode($vorgang);
        return '';
    }
}
