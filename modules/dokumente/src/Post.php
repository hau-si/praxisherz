<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Postfächer als Eingang: E-Mail (IMAP oder POP3) und KIM (POP3 über das KIM-Clientmodul im Praxisnetz). Der Dienst
 * praxisherz-dokumente-post ruft jede Minute ab (lib/postabruf.py, nur Python-Bordmittel) und legt PDF- und Bildanhänge in den
 * Posteingang. Gelöscht wird auf dem Server nur, wenn es am Postfach eingeschaltet ist – und dann nur Nachrichten, aus denen ein Dokument
 * übernommen wurde.
 *
 * Den Zugang (Server, Anmeldung, Zertifikat) hält seit 21.12.2026 die Basis: Einrichtung → Verbindungen → E-Mail bzw. KIM, Verbindung
 * „postfaecher“. Hier steht nur, was mit den Nachrichten geschieht (UMGANG) und der Stand des Abrufs, je Kennung in der Einstellung „post“.
 * Ins Protokoll kommen nur Zahlen, nie Absender, Betreff oder Inhalte.
 */
final class Post {
    public const ARTEN = ['email' => 'E-Mail', 'kim' => 'KIM'];
    public const PAUSE = 55;              // Sekunden zwischen zwei Abrufen eines Postfachs
    public const PAUSE_FEHLER = 300;      // nach einem Fehler
    public const JE_LAUF = 20;            // Nachrichten je Abruf
    public const WARTEN_MAX = 40;         // so oft wird eine nicht entschlüsselte KIM-Nachricht erneut versucht
    public const WARTEN_PAUSE = 600;
    public const FEHLER_HINWEIS = 1800;   // so lange darf der Abruf scheitern, bevor ein Hinweis erscheint
    public const ZEIT = 240;              // Sekunden je Abruf
    /** KIM-Nachrichten dieser Dienste (Anfang der Dienstkennung) gehören der Praxissoftware und bleiben unberührt. */
    public const OHNE_DIENSTE = ['eAU', 'EEB', 'eEB', 'DALE-UV', 'ZBM', 'KVDT', '1ClickAbrechnung', 'Sammelerklaerung', 'eNachricht-Zustell'];
    /**
     * KIM: Nur Nachrichten dieser Dienste (Anfang der Dienstkennung) sind Befunde für den Posteingang (Arztbrief, freie KIM-Mail; ohne Kennung = ältere KIM-Fassung).
     * Alles andere (Rückmeldungen, DMP, Abrechnung, Labordaten als LDT …) bleibt für die Praxissoftware liegen und wird nie gelöscht.
     */
    public const BEFUND_DIENSTE = ['Arztbrief', 'eArztbrief', 'KIM-Mail'];

    /** Für Tests: anderes Abrufprogramm (Liste wie für proc_open). */
    public static ?array $programm = null;

    public static function marke(): string { return Speicher::$data . '/post.an'; }

    /** Was die Basis je Postfach liefert (Zugang) und was dieses Modul dazu speichert (Umgang und Stand). */
    private const ZUGANG = ['name', 'an', 'protokoll', 'host', 'port', 'sicher', 'abdruck', 'nutzer', 'passwort', 'ordner', 'adresse', 'fachdienst', 'mandant', 'client', 'platz', 'smtp_port', 'smtp_fachdienst'];
    private const UMGANG = ['loeschen', 'erst', 'stand', 'anliegen', 'spam_abruf', 'spam_lernen', 'spam_ordner', 'spam_ort', 'spam_meldung', 'zugang'];

    /** @return ?list<array> Postfächer der Basis; null = die Basis hat (noch) nichts verteilt, dann bleibt alles, wie es ist. */
    private static function basis(): ?array {
        $v = dk_modul()->verbindung('postfaecher');
        if (!is_array($v['faecher'] ?? null)) return null;
        return array_values(array_filter($v['faecher'], fn($p) => is_array($p) && preg_match('/^[0-9a-f]{8}$/D', (string)($p['id'] ?? '')) && isset(self::ARTEN[$p['art'] ?? ''])));
    }

    /** Umgang und Stand je Kennung (Einstellung „post“). @return array<string, array> */
    private static function eigene(): array {
        $roh = json_decode(Speicher::wert('post', '[]'), true);
        $aus = [];
        foreach (is_array($roh) ? $roh : [] as $p) if (is_array($p) && preg_match('/^[0-9a-f]{8}$/D', (string)($p['id'] ?? ''))) $aus[$p['id']] = $p;
        return $aus;
    }

    /** Prüfwert des Zugangs: Ändert er sich, ist es ein anderes Postfach und beginnt neu. */
    private static function zugangswert(array $p): string {
        return substr(hash('sha256', json_encode([$p['host'], (int)$p['port'], $p['art'] === 'kim' ? $p['adresse'] : $p['nutzer'], $p['protokoll'], $p['ordner']])), 0, 16);
    }

    /** @return list<array> alle Postfächer: Zugang aus der Basis, Umgang und Stand von hier */
    public static function alle(): array {
        $eigene = self::eigene();
        $aus = [];
        foreach (self::basis() ?? [] as $b) {
            $leer = self::leer((string)$b['art']);
            $e = $eigene[$b['id']] ?? null;
            $p = ['id' => $b['id']] + array_intersect_key($b, array_flip(self::ZUGANG)) + $leer;
            if ($e) $p = array_merge($p, array_intersect_key($e, array_flip(self::UMGANG)));
            else $p['erst'] = empty($b['alles']);           // neu: vorhandene Nachrichten nur merken, außer es ist in der Basis anders gewählt
            if ($p['zugang'] === '') $p['zugang'] = self::zugangswert($p);
            $aus[] = $p;
        }
        return $aus;
    }

    public static function leer(string $art): array {
        return ['id' => '', 'art' => $art, 'name' => self::ARTEN[$art] ?? '', 'an' => false, 'protokoll' => $art === 'kim' ? 'pop3' : 'imap', 'host' => '', 'port' => $art === 'kim' ? 995 : 993,
            'sicher' => 'tls', 'abdruck' => '', 'nutzer' => '', 'passwort' => '', 'ordner' => 'INBOX', 'loeschen' => $art === 'kim', 'erst' => true,
            'adresse' => '', 'fachdienst' => '', 'mandant' => '', 'client' => '', 'platz' => '', 'stand' => [], 'zugang' => '',
            'smtp_port' => 0, 'smtp_fachdienst' => '', 'anliegen' => false, 'spam_abruf' => false, 'spam_lernen' => false, 'spam_ordner' => '', 'spam_ort' => '', 'spam_meldung' => ''];
    }

    /** Adresse des Zugangs in der Basis (Einrichtung → Verbindungen), direkt beim Postfach. */
    public static function basisLink(string $art = 'email', string $id = ''): string {
        $v = $art === 'kim' ? 'kim' : 'mail';
        return '/verwaltung/verbindungen?v=' . $v . '&a=' . ($id !== '' ? $id : 'neu') . '#' . ($id !== '' ? ($art === 'kim' ? 'kim-' : 'adr-') . $id : $v . '-neu');
    }

    /**
     * An die Postfächer der Basis angleichen (jede Minute und beim Öffnen der Einstellungen): entfernte vergessen, geänderte Zugänge neu
     * beginnen, neue aufnehmen. Hat die Basis nichts verteilt oder steht die Übergabe noch aus, geschieht nichts.
     */
    public static function abgleichen(): void {
        self::uebergeben();
        $basis = self::basis();
        if ($basis === null || is_file(self::uebergabe())) return;
        $alle = self::alle();
        $da = array_column($alle, 'id');
        foreach (array_keys(self::eigene()) as $id) if (!in_array((string)$id, $da, true)) self::vergessen((string)$id);   // Kennungen nur aus Ziffern macht PHP als Schlüssel zu Zahlen
        foreach ($alle as &$p) {
            $wert = self::zugangswert($p);
            if ($p['zugang'] === $wert) continue;
            self::vergessen($p['id']);
            $p = ['zugang' => $wert, 'erst' => true, 'stand' => [], 'spam_ort' => $p['spam_ordner'], 'spam_meldung' => ''] + $p;
        }
        unset($p);
        self::schreiben($alle);
        Messdaten::stand();
    }

    private static function uebergabe(): string { return Speicher::$data . '/post-uebergabe.json'; }

    /**
     * Einmalig (21.12.2026): Postfächer, deren Zugang noch hier gespeichert ist, der Basis übergeben. Sie trägt sie beim nächsten Verteilen ein
     * (nach dem Update von selbst) und löscht die Datei. Hier bleiben nur Umgang und Stand; Passwörter liegen danach nur noch in der Basis.
     */
    public static function uebergeben(): int {
        $alt = array_filter(self::eigene(), fn($p) => ($p['host'] ?? '') !== '');
        if (!$alt || is_file(self::uebergabe())) return 0;
        $k = dk_modul();
        $liste = [];
        foreach ($alt as $p) {
            $p += self::leer((string)($p['art'] ?? 'email'));
            $unlesbar = false;                      // die Basis weist dann darauf hin, dass das Passwort neu eingetragen werden muss
            try { $pw = $p['passwort'] === '' ? '' : $k->entschluesseln((string)$p['passwort'], 'post'); } catch (\Throwable) { $pw = ''; $unlesbar = true; }
            $liste[] = array_merge(array_intersect_key($p, array_flip(['id', 'art', ...self::ZUGANG])), ['passwort' => $pw] + ($unlesbar ? ['passwort_unlesbar' => true] : []));
        }
        $datei = self::uebergabe();
        $neu = $datei . '.neu';
        @unlink($neu);
        $um = umask(0077);
        $ok = file_put_contents($neu, json_encode(['format' => 1, 'postfaecher' => $liste], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false && rename($neu, $datei);
        umask($um);
        if (!$ok) return 0;
        $rest = [];
        foreach (self::eigene() as $p) $rest[] = isset($alt[$p['id']]) ? ['zugang' => self::zugangswert($p + self::leer((string)($p['art'] ?? 'email')))] + $p : $p;
        self::ablegen($rest);
        return count($liste);
    }

    public static function eins(string $id): ?array {
        foreach (self::alle() as $p) if ($p['id'] === $id) return $p;
        return null;
    }

    private static function ablegen(array $alle): void {
        $nur = array_flip(['id', ...self::UMGANG]);
        Speicher::setzen('post', (string)json_encode(array_values(array_map(fn($p) => array_intersect_key($p, $nur), $alle)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function schreiben(array $alle): void {
        self::ablegen($alle);
        self::markeSetzen();
    }

    private static function vergessen(string $id): void {
        Speicher::pdo()->prepare('DELETE FROM post_gesehen WHERE postfach = ?')->execute([$id]);
        self::spamVergessen($id);
    }

    private static function ersetzen(array $p): void {
        $alle = self::alle();
        $da = false;
        foreach ($alle as $i => $q) if ($q['id'] === $p['id']) { $alle[$i] = $p; $da = true; }
        if (!$da) $alle[] = $p;
        self::schreiben($alle);
    }

    /** Marke für den Dienst: nur da, wenn ein Postfach eingeschaltet ist. */
    public static function markeSetzen(): void {
        $soll = (bool)array_filter(self::alle(), fn($p) => $p['an']);
        if ($soll && !is_file(self::marke())) { file_put_contents(self::marke(), "an\n"); @chmod(self::marke(), 0600); }
        if (!$soll && is_file(self::marke())) @unlink(self::marke());
    }

    private static function zeile(mixed $v, int $max): string {
        return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]/u', '', is_scalar($v) ? (string)$v : '')), 0, $max);
    }

    /** Einstellungen → Postfächer abrufen: was mit den Nachrichten eines Postfachs geschieht. */
    public static function umgangSpeichern(string $id, array $f): void {
        $p = self::eins($id) ?? throw new \InvalidArgumentException('Das Postfach gibt es nicht mehr.');
        $p['loeschen'] = !empty($f['loeschen']);
        if ($p['art'] === 'email') {
            // E-Mails von Patienten als Anliegen ins Telefon (statt Anhänge in den Posteingang). Spamordner des Postfachs (nur IMAP, nur mit
            // Anliegen): mit abrufen (E-Mail-Archiv unter „Spam“) und/oder eigene Spam-Entscheidungen auf dem Server nachziehen, damit der
            // Spamfilter des Anbieters mitlernt (Wunsch des Nutzers 20.12.2026)
            $imap = $p['protokoll'] === 'imap';
            $ordner = $imap ? self::zeile($f['spam_ordner'] ?? '', 80) : '';
            $abruf = $imap && !empty($f['spam_abruf']);
            if ($p['spam_ordner'] !== $ordner || !$abruf) self::spamVergessen($id);
            if ($p['spam_ordner'] !== $ordner) $p['spam_ort'] = $ordner;
            if (!$abruf) $p['spam_meldung'] = '';
            $p = ['anliegen' => !empty($f['anliegen']), 'spam_abruf' => $abruf, 'spam_lernen' => $imap && !empty($f['spam_lernen']), 'spam_ordner' => $ordner] + $p;
        }
        self::ersetzen($p);
    }

    /** Merkliste des Spamordners (eigener Schlüssel „<id>-s“ in post_gesehen). */
    private static function spamVergessen(string $id): void {
        Speicher::pdo()->prepare('DELETE FROM post_gesehen WHERE postfach = ?')->execute([$id . '-s']);
    }

    // ---- Abrufprogramm ---------------------------------------------------------------------------------------------
    private static function auftrag(array $p, string $modus): array {
        $nutzer = $p['nutzer'];
        // KIM: Das Clientmodul erwartet Adresse, Mailserver des Anbieters und den Aufrufkontext des Konnektors im Benutzernamen.
        if ($p['art'] === 'kim') $nutzer = $p['adresse'] . '#' . $p['fachdienst'] . '#' . $p['mandant'] . '#' . $p['client'] . '#' . $p['platz'];
        return ['modus' => $modus, 'kim' => $p['art'] === 'kim', 'protokoll' => $p['protokoll'], 'host' => $p['host'], 'port' => (int)$p['port'], 'sicher' => $p['sicher'], 'abdruck' => $p['abdruck'],
            'nutzer' => $nutzer, 'passwort' => (string)$p['passwort'], 'ordner' => $p['ordner'], 'ohne_dienste' => $p['art'] === 'kim' ? self::OHNE_DIENSTE : [],
            'nur_dienste' => $p['art'] === 'kim' ? self::BEFUND_DIENSTE : []];
    }

    /** KIM-Postfach, über das gesendet werden kann (eingeschaltet, mit SMTP-Port), sonst null. */
    public static function kimSendefach(): ?array {
        foreach (self::alle() as $p) if ($p['art'] === 'kim' && $p['an'] && (int)$p['smtp_port'] > 0 && $p['smtp_fachdienst'] !== '') return $p;
        return null;
    }

    /** Dienstkennung für freie Nachrichten mit Anhang (kein eArztbrief). Aus der Spezifikation, nicht an einem echten Clientmodul geprüft. */
    public const KIM_DIENST = 'KIM-Mail;Default;V1.0';

    /**
     * Eine PDF per KIM senden: geht per SMTP an das Clientmodul, das signiert und verschlüsselt. $n = [an, betreff, text, datei, datei_name].
     * Liefert die Message-ID; wirft RuntimeException mit dem Grund. Nie Inhalte ins Protokoll.
     */
    public static function kimSenden(array $p, array $n, \PraxisherzModul $k): string {
        $a = ['modus' => 'senden', 'host' => $p['host'], 'port' => (int)$p['smtp_port'], 'sicher' => $p['sicher'], 'abdruck' => $p['abdruck'],
            'nutzer' => $p['adresse'] . '#' . $p['smtp_fachdienst'] . '#' . $p['mandant'] . '#' . $p['client'] . '#' . $p['platz'],
            'passwort' => (string)$p['passwort'], 'von' => $p['adresse'], 'dienst' => self::KIM_DIENST] + $n;
        $r = self::rufen($a, 120);
        if (!($r['ok'] ?? false)) throw new \RuntimeException((string)($r['fehler'] ?? 'Senden gescheitert.'));
        return (string)($r['kennung'] ?? '');
    }

    /** Abrufprogramm starten: Auftrag über die Standardeingabe, Antwort (JSON) von der Standardausgabe. */
    private static function rufen(array $auftrag, int $sekunden): array {
        $befehl = self::$programm ?? ['/usr/bin/python3', '-I', '-B', dirname(__DIR__) . '/lib/postabruf.py'];
        $p = @proc_open($befehl, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) return ['ok' => false, 'fehler' => 'Das Abrufprogramm ließ sich nicht starten (python3 fehlt?).'];
        fwrite($pipes[0], (string)json_encode($auftrag, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $aus = '';
        $ende = microtime(true) + $sekunden;
        while (true) {
            $aus .= (string)stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            if (!(proc_get_status($p)['running'] ?? false)) { $aus .= (string)stream_get_contents($pipes[1]); break; }
            if (microtime(true) > $ende || strlen($aus) > 4_000_000) { proc_terminate($p, 9); fclose($pipes[1]); fclose($pipes[2]); proc_close($p); return ['ok' => false, 'fehler' => 'Der Abruf hat zu lange gedauert.']; }
            usleep(50000);
        }
        fclose($pipes[1]); fclose($pipes[2]);
        proc_close($p);
        $antwort = json_decode($aus, true);
        return is_array($antwort) && isset($antwort['ok']) ? $antwort : ['ok' => false, 'fehler' => 'Das Abrufprogramm hat nicht geantwortet.'];
    }

    /** Stand eines Postfachs festhalten (liest es dafür frisch: Die Einstellungen können sich während eines Abrufs geändert haben). */
    private static function stand(string $id, bool $ok, string $meldung, int $neu = 0, ?int $zahl = null, array $mehr = []): void {
        $p = self::eins($id);
        if (!$p) return;
        $alt = is_array($p['stand']) ? $p['stand'] : [];
        // Alles wie zuletzt: nur alle fünf Minuten die neue Uhrzeit speichern (der Abruf läuft jede Minute). Fehler immer, danach richtet sich die Pause.
        $her = time() - (int)($alt['zeit'] ?? 0);
        if ($ok && !empty($alt['ok']) && $neu === 0 && !$mehr && ($zahl ?? (int)($alt['zahl'] ?? 0)) === (int)($alt['zahl'] ?? 0) && $alt['meldung'] === mb_substr($meldung, 0, 200) && $her >= 0 && $her < 300) return;
        $p['stand'] = ['zeit' => time(), 'ok' => $ok, 'meldung' => mb_substr($meldung, 0, 200), 'gut' => $ok ? time() : (int)($alt['gut'] ?? 0), 'seit' => $ok ? 0 : ((int)($alt['seit'] ?? 0) ?: time()),
            'zuletzt' => $neu > 0 ? time() : (int)($alt['zuletzt'] ?? 0), 'zahl' => $zahl ?? (int)($alt['zahl'] ?? 0)];
        self::ersetzen($mehr + $p);
    }

    // ---- Abruf (Dienst) --------------------------------------------------------------------------------------------
    private static function merken(string $id, string $kennung, string $stand): void {
        Speicher::pdo()->prepare('INSERT INTO post_gesehen (postfach, kennung, stand, versuche, zeit) VALUES (?, ?, ?, 1, ?)
            ON CONFLICT (postfach, kennung) DO UPDATE SET stand = excluded.stand, versuche = versuche + 1, zeit = excluded.zeit')->execute([$id, mb_substr($kennung, 0, 250), $stand, time()]);
    }

    /** Ein Postfach abrufen. Liefert die Zahl neuer Dokumente. */
    public static function abruf(array $p, \PraxisherzModul $k): int {
        $pdo = Speicher::pdo();
        $ziel = Speicher::ordner('arbeit') . '/post-' . bin2hex(random_bytes(6));
        mkdir($ziel, 0700);
        try {
            // Erster Abruf: Was schon im Postfach liegt, nur merken (sonst käme die ganze alte Post in den Eingang).
            if ($p['erst']) {
                $a = self::rufen(self::auftrag($p, 'liste'), 60);
                if (empty($a['ok'])) { self::stand($p['id'], false, self::zeile($a['fehler'] ?? 'Fehler', 200)); return 0; }
                $pdo->beginTransaction();
                foreach ((array)($a['alle'] ?? []) as $kennung) if (is_string($kennung) && $kennung !== '') self::merken($p['id'], $kennung, 'alt');
                $pdo->commit();
                self::stand($p['id'], true, '', 0, count((array)($a['alle'] ?? [])), ['erst' => false]);
                return 0;
            }
            $s = $pdo->prepare('SELECT kennung, stand, versuche, zeit FROM post_gesehen WHERE postfach = ?');
            $s->execute([$p['id']]);
            $kennt = []; $weg = [];
            foreach ($s->fetchAll(\PDO::FETCH_ASSOC) as $z) {
                // Nicht entschlüsselte KIM-Nachrichten später noch einmal versuchen.
                if ($z['stand'] === 'warten' && (int)$z['versuche'] < self::WARTEN_MAX && time() - (int)$z['zeit'] >= self::WARTEN_PAUSE) continue;
                $kennt[] = $z['kennung'];
                if ($p['loeschen'] && $z['stand'] === 'ok') $weg[] = $z['kennung'];
            }
            // Postfach für Anliegen: mit Text und Bewertung abrufen und an das Telefon geben (nur, solange das Telefon seinen Schlüssel bereitstellt)
            $anliegen = $p['art'] === 'email' && !empty($p['anliegen']) && Anliegen::moeglich();
            // Messgeräte der Kühlschränke (nur E-Mail, nur vom Modul QM genannte Absender): CSV und PDF gehen dorthin
            $messdaten = $p['art'] === 'email' ? Messdaten::absender() : [];
            $a = self::rufen(self::auftrag($p, 'abruf') + ['kennt' => $kennt, 'weg' => $weg, 'ziel' => $ziel, 'max' => self::JE_LAUF, 'mit_text' => $anliegen, 'messdaten' => $messdaten]
                + ($p['art'] === 'kim' ? ['gesendet' => Kim::kennungen()] : []), self::ZEIT);
            if (empty($a['ok'])) { self::stand($p['id'], false, self::zeile($a['fehler'] ?? 'Fehler', 200)); return 0; }
            $neu = 0;
            foreach ((array)($a['nachrichten'] ?? []) as $n) {
                if (!is_array($n) || !is_string($n['kennung'] ?? null) || $n['kennung'] === '') continue;
                $stand = in_array($n['stand'] ?? '', ['ok', 'teil', 'leer', 'gross', 'warten', 'dienst'], true) ? $n['stand'] : 'leer';
                if ($messdaten && is_array($n['messdaten'] ?? null)) {
                    $stand = Messdaten::uebergeben($n, $ziel);   // null: QM nimmt gerade nichts an, die Nachricht kommt wieder
                    if ($stand !== null) self::merken($p['id'], $n['kennung'], $stand);
                    continue;
                }
                // Unzustellbar-Meldung zu einer per KIM gesendeten Nachricht: den Eintrag im Ausgang rot zeigen. Die Meldung selbst bleibt im Postfach.
                if ($p['art'] === 'kim' && is_array($n['unzustellbar'] ?? null)) {
                    Kim::unzustellbar($n['unzustellbar'], (int)($n['zeit'] ?? 0));
                    self::merken($p['id'], $n['kennung'], 'leer');
                    continue;
                }
                // Unzustellbar-Meldung zu einer Antwort aus dem Telefon: dem Anliegen melden statt ein neues anzulegen
                if ($anliegen && is_array($n['fehler'] ?? null)) {
                    if (!Anliegen::zustellfehler($n['fehler'], (int)($n['zeit'] ?? 0))) continue;
                    self::merken($p['id'], $n['kennung'], 'ok');
                    continue;
                }
                if ($anliegen && in_array($stand, ['ok', 'teil', 'leer'], true) && (trim((string)($n['text'] ?? '')) !== '' || !empty($n['dateien']))) {
                    $neu += self::alsAnliegen($p, $p['id'], (string)$p['ordner'], $n, $stand, $ziel);
                    continue;
                }
                if ($stand === 'ok' || $stand === 'teil') {
                    $fehlt = 0;
                    $original = false;
                    $zeit = (int)($n['zeit'] ?? 0);
                    if ($zeit <= 0 || $zeit > time() + 300) $zeit = time();
                    $von = self::zeile($n['von'] ?? '', 120);
                    $betreff = self::zeile($n['betreff'] ?? '', 150);
                    $da = 0;
                    // Virenprüfung (nur mit ClamAV auf dem Server): erst alle Anhänge, dann ablegen. Gelingt sie gerade nicht, kommt die ganze Nachricht später wieder.
                    $geprueft = Virenscan::alle(array_map(static fn($d): string => is_array($d) && preg_match('/^[0-9a-f]{16}\.(pdf|jpg|png)$/D', (string)($d['datei'] ?? '')) ? $ziel . '/' . $d['datei'] : '', array_values((array)($n['dateien'] ?? []))));
                    if (in_array('spaeter', $geprueft, true)) continue;
                    foreach ((array)($n['dateien'] ?? []) as $d) {
                        $datei = is_array($d) && preg_match('/^[0-9a-f]{16}\.(pdf|jpg|png)$/D', (string)($d['datei'] ?? '')) ? $ziel . '/' . $d['datei'] : '';
                        if ($datei === '' || !is_file($datei) || is_link($datei)) { $fehlt++; continue; }
                        // Befallenes kommt nie in den Posteingang; die Nachricht bleibt im Postfach
                        if (($geprueft[$datei] ?? '') === 'virus') { @unlink($datei); $fehlt++; continue; }
                        try {
                            $pdf = Verarbeitung::alsPdf((string)file_get_contents($datei, false, null, 0, Dokumente::MAX_PDF + 1));
                            // E-Mail: ohne Skripte und eingebettete Dateien neu schreiben (KIM kommt geprüft und unterschrieben, bleibt also unverändert)
                            $sauber = $p['art'] === 'email' && str_ends_with($datei, '.pdf') ? Verarbeitung::sauber($pdf) : ['pdf' => $pdf, 'rechnung' => false];
                            if ($sauber['rechnung'] ?? false) $original = true;           // E-Rechnung: das Original mit den Rechnungsdaten bleibt im Postfach
                            $dok = Dokumente::anlegen($p['art'], $sauber['pdf'] ?? $pdf, $von !== '' ? $von : 'unbekanntem Absender', $zeit);
                            if ($dok > 0) {
                                $neu++;
                                // KIM-Arztbrief: Absender, Datum, Titel und Patient stehen in der beiliegenden Datei und gelten vor der KI.
                                if ($p['art'] === 'kim' && is_array($n['brief'] ?? null)) Dokumente::setzen($dok, ['vorgabe' => (string)json_encode(self::brief($n['brief']), JSON_UNESCAPED_UNICODE)]);
                                if (($geprueft[$datei] ?? '') === 'ungeprueft') Dokumente::vermerken($dok, '', 'Nicht auf Viren geprüft: Der Virenschutz des Servers antwortete nicht. Bitte nur öffnen, wenn Sie den Absender kennen');
                                if ($sauber === null) Dokumente::vermerken($dok, '', 'Die PDF ließ sich nicht bereinigen (zum Beispiel mit Kennwort geschützt)');
                                elseif ($sauber['rechnung']) Dokumente::vermerken($dok, '', 'E-Rechnung: Das Original mit den Rechnungsdaten bleibt im Postfach');
                                $anhang = self::zeile($d['name'] ?? '', 120);
                                Dokumente::vermerken($dok, '', ($betreff !== '' ? 'Betreff der Nachricht: „' . $betreff . '“' : 'Nachricht ohne Betreff') . ($anhang !== '' ? ', Anhang „' . $anhang . '“' : ''));
                            }
                            $da++;
                        } catch (\InvalidArgumentException) {
                            // Anhang nicht lesbar oder zu groß: auslassen, die Nachricht aber nie löschen
                            $fehlt++;
                        }
                        @unlink($datei);
                    }
                    if ($fehlt > 0) $stand = 'teil';
                    elseif ($original) $stand = 'gesehen';
                    elseif ($da === 0 && $stand === 'ok') $stand = 'leer';
                }
                self::merken($p['id'], $n['kennung'], $stand);
            }
            // Löschen gleich nach dem Ablegen (Meldung des Nutzers 21.12.2026: KIM-Nachrichten kamen trotz „Löschen“ in T2med an, weil erst der
            // nächste Abruf eine Minute später löschte und T2med dazwischen abholte). Nur, was jetzt vollständig im Posteingang liegt (Stand ok).
            if ($p['loeschen']) {
                $jetzt = array_values(array_filter(array_map(fn($n) => is_array($n) && is_string($n['kennung'] ?? null) ? $n['kennung'] : '', (array)($a['nachrichten'] ?? [])), 'strlen'));
                $ok = [];
                if ($jetzt) {
                    $s = $pdo->prepare('SELECT kennung FROM post_gesehen WHERE postfach = ? AND stand = ? AND kennung IN (' . implode(',', array_fill(0, count($jetzt), '?')) . ')');
                    $s->execute([$p['id'], 'ok', ...$jetzt]);
                    $ok = $s->fetchAll(\PDO::FETCH_COLUMN);
                }
                if ($ok) {
                    $w = self::rufen(self::auftrag($p, 'abruf') + ['kennt' => array_values(array_filter((array)($a['alle'] ?? []), 'is_string')), 'weg' => $ok, 'ziel' => $ziel, 'max' => -1, 'mit_text' => false], self::ZEIT);
                    // Scheitert das sofortige Löschen, löscht der nächste Abruf wie bisher.
                    if (!empty($w['ok'])) $a['geloescht'] = array_merge((array)($a['geloescht'] ?? []), (array)($w['geloescht'] ?? []));
                }
            }
            // Was es auf dem Server nicht mehr gibt, braucht keinen Merker mehr.
            $alle = array_flip(array_filter((array)($a['alle'] ?? []), 'is_string'));
            foreach ((array)($a['geloescht'] ?? []) as $g) if (is_string($g)) unset($alle[$g]);
            $s = $pdo->prepare('SELECT kennung FROM post_gesehen WHERE postfach = ?');
            $s->execute([$p['id']]);
            $fort = array_filter($s->fetchAll(\PDO::FETCH_COLUMN), fn($kennung) => !isset($alle[$kennung]));
            if ($fort) {
                $pdo->beginTransaction();
                $l = $pdo->prepare('DELETE FROM post_gesehen WHERE postfach = ? AND kennung = ?');
                foreach ($fort as $kennung) $l->execute([$p['id'], $kennung]);
                $pdo->commit();
            }
            self::stand($p['id'], true, '', $neu, count($alle));
            if ($p['art'] === 'email') Messdaten::stand(time());
            if ($anliegen && $p['protokoll'] === 'imap' && $p['spam_abruf']) $neu += self::spamAbruf($p, $k, $ziel);
            return $neu;
        } finally {
            foreach (glob($ziel . '/*') ?: [] as $f) @unlink($f);
            @rmdir($ziel);
        }
    }

    /**
     * Eine Nachricht als Anliegen ans Telefon und ins E-Mail-Archiv. $schluessel = Merkliste (Postfach oder „<id>-s“ für den Spamordner),
     * $ort = Ordner auf dem Server. Liefert 1 bei einer neuen Nachricht, sonst 0 (Telefon nicht erreichbar: nicht gemerkt, kommt wieder).
     */
    private static function alsAnliegen(array $p, string $schluessel, string $ort, array $n, string $stand, string $ziel): int {
        $zeit = (int)($n['zeit'] ?? 0);
        if ($zeit <= 0 || $zeit > time() + 300) $zeit = time();
        $msgid = self::zeile($n['antwort_id'] ?? '', 200);
        // Selbst auf dem Server verschoben (Spam ↔ Eingang): schon im Archiv – nur den neuen Ort merken, kein zweites Anliegen
        $da = $msgid !== '' ? Mailarchiv::schonDa($p['id'], $msgid) : 0;
        if ($da > 0) {
            Mailarchiv::serverOrt($da, $ort, $n['kennung']);
            self::merken($schluessel, $n['kennung'], 'ok');
            return 0;
        }
        $info = null;
        if (!Anliegen::uebergeben($n, $ziel, $zeit, $info)) return 0;
        // Jede E-Mail kommt zusätzlich ins E-Mail-Archiv (Spam in den Ordner „Spam“); ein Fehler dort hält die Übergabe ans Telefon nie auf
        try { if (is_array($info)) Mailarchiv::aufnehmen($info + ['postfach' => $p['id'], 'ort' => $ort, 'server' => $n['kennung']], $zeit); } catch (\Throwable) { /* nur das Archiv fehlt dann */ }
        self::merken($schluessel, $n['kennung'], $stand === 'teil' ? 'teil' : 'ok');
        return 1;
    }

    /**
     * Spamordner des Postfachs lesen (nur lesen, nie löschen). Alles von dort gilt als Spam und liegt im E-Mail-Archiv unter „Spam“
     * (im Telefon bei den Spam-Anliegen); „Kein Spam“ holt es von dort zurück. Liefert die Zahl neuer Nachrichten.
     */
    private static function spamAbruf(array $p, \PraxisherzModul $k, string $ziel): int {
        $pdo = Speicher::pdo();
        $schluessel = $p['id'] . '-s';
        $s = $pdo->prepare('SELECT kennung FROM post_gesehen WHERE postfach = ?');
        $s->execute([$schluessel]);
        $kennt = $s->fetchAll(\PDO::FETCH_COLUMN);
        $a = self::rufen(array_merge(self::auftrag($p, 'abruf'), ['ordner' => $p['spam_ordner'], 'spam_suchen' => true, 'kennt' => $kennt, 'weg' => [], 'ziel' => $ziel, 'max' => self::JE_LAUF, 'mit_text' => true]), self::ZEIT);
        $q = self::eins($p['id']);
        if (!$q) return 0;
        if (empty($a['ok'])) { self::ersetzen(['spam_meldung' => self::zeile($a['fehler'] ?? 'Fehler', 200)] + $q); return 0; }
        $ort = self::zeile($a['ordner'] ?? '', 80);
        self::ersetzen(['spam_meldung' => '', 'spam_ort' => $ort !== '' ? $ort : $q['spam_ort']] + $q);
        $neu = 0;
        foreach ((array)($a['nachrichten'] ?? []) as $n) {
            if (!is_array($n) || !is_string($n['kennung'] ?? null) || $n['kennung'] === '') continue;
            $stand = in_array($n['stand'] ?? '', ['ok', 'teil', 'leer', 'gross', 'warten', 'dienst'], true) ? $n['stand'] : 'leer';
            if (is_array($n['fehler'] ?? null) || !in_array($stand, ['ok', 'teil', 'leer'], true) || (trim((string)($n['text'] ?? '')) === '' && empty($n['dateien']))) {
                self::merken($schluessel, $n['kennung'], 'gesehen');
                continue;
            }
            $sp = is_array($n['spam'] ?? null) ? $n['spam'] : [];
            // Bleibt Spam, auch wenn der eigene Filter die Nachricht für erwünscht hält (sie lag ja im Spamordner)
            $n['spam'] = ['punkte' => max(Spamfilter::SPAM_AB, (int)($sp['punkte'] ?? 0)) + Spamfilter::MINUS, 'spam' => true,
                'gruende' => array_slice(array_merge(['lag im Spamordner des Postfachs'], array_values(array_filter((array)($sp['gruende'] ?? []), 'is_string'))), 0, 6)];
            $neu += self::alsAnliegen($p, $schluessel, $ort, $n, $stand, $ziel);
        }
        $alle = array_flip(array_filter((array)($a['alle'] ?? []), 'is_string'));
        $s->execute([$schluessel]);
        $fort = array_filter($s->fetchAll(\PDO::FETCH_COLUMN), fn($kennung) => !isset($alle[$kennung]));
        if ($fort) {
            $pdo->beginTransaction();
            $l = $pdo->prepare('DELETE FROM post_gesehen WHERE postfach = ? AND kennung = ?');
            foreach ($fort as $kennung) $l->execute([$schluessel, $kennung]);
            $pdo->commit();
        }
        return $neu;
    }

    // ---- Spam-Entscheidungen auf dem Server nachziehen -----------------------------------------------------------------
    /** Eine E-Mail des Archivs wurde zu Spam (oder kein Spam): beim nächsten Abruf auf dem Server in den Spamordner (bzw. zurück) legen. */
    public static function vormerken(int $dok, bool $spam): void {
        $d = Dokumente::eins($dok);
        $m = $d ? Mailarchiv::mail($d) : [];
        $p = ($m['postfach'] ?? '') !== '' ? self::eins($m['postfach']) : null;
        if (!$p || !$p['spam_lernen'] || $p['protokoll'] !== 'imap' || ($m['antwort_id'] === '' && $m['server'] === '')) return;
        $jobs = self::vorgemerkt();
        $jobs[(string)$dok] = ['spam' => $spam, 'versuche' => 0];
        Speicher::setzen('post_verschieben', (string)json_encode($jobs));
    }

    private static function vorgemerkt(): array {
        $j = json_decode(Speicher::wert('post_verschieben', '{}'), true);
        $aus = [];
        foreach (is_array($j) ? $j : [] as $id => $w) if (ctype_digit((string)$id) && is_array($w) && is_bool($w['spam'] ?? null)) $aus[(string)$id] = ['spam' => $w['spam'], 'versuche' => (int)($w['versuche'] ?? 0)];
        return $aus;
    }

    /** Vorgemerkte Verschiebungen eines Postfachs ausführen. Liefert die Zahl erledigter. */
    public static function verschiebenLauf(array $p, \PraxisherzModul $k): int {
        $jobs = self::vorgemerkt();
        $auftraege = []; $tot = [];
        foreach ($jobs as $id => $w) {
            $d = Dokumente::eins((int)$id);
            $m = $d ? Mailarchiv::mail($d) : null;
            if (!$m) { unset($jobs[$id]); $tot[] = $id; continue; }
            if ($m['postfach'] !== $p['id']) continue;
            $von = $m['ort'] !== '' ? $m['ort'] : (string)$p['ordner'];
            $nach = $w['spam'] ? (string)$p['spam_ort'] : (string)$p['ordner'];
            $auftraege[] = ['id' => (string)$id, 'msgid' => $m['antwort_id'], 'kennung' => $m['server'], 'von' => $von, 'nach' => $nach, 'nach_spam' => $w['spam']];
        }
        if (!$auftraege) { Speicher::setzen('post_verschieben', (string)json_encode((object)$jobs)); return 0; }
        $a = self::rufen(self::auftrag($p, 'verschieben') + ['auftraege' => array_slice($auftraege, 0, 50)], 60);
        $jobs = array_diff_key(self::vorgemerkt(), array_flip($tot));   // inzwischen neu Vorgemerktes behalten
        $n = 0;
        if (empty($a['ok'])) {
            foreach (array_slice($auftraege, 0, 50) as $j) {
                if (!isset($jobs[$j['id']])) continue;
                if (++$jobs[$j['id']]['versuche'] >= 5) {
                    unset($jobs[$j['id']]);
                    Dokumente::vermerken((int)$j['id'], '', 'Auf dem Server nicht verschoben: ' . self::zeile($a['fehler'] ?? 'Fehler', 150));
                }
            }
        } else {
            $ziele = is_array($a['ziel'] ?? null) ? $a['ziel'] : [];
            foreach ((array)($a['erledigt'] ?? []) as $id) {
                if (!is_string($id) || !ctype_digit($id)) continue;
                $nach = self::zeile($ziele[$id] ?? '', 80);
                $alt = ($m = Mailarchiv::mail(Dokumente::eins((int)$id) ?? [])) ? $m['ort'] : '';
                if ($nach !== '' && $nach !== $alt) {
                    Mailarchiv::serverOrt((int)$id, $nach, '');
                    Dokumente::vermerken((int)$id, '', 'Auf dem Server in den Ordner „' . $nach . '“ gelegt');
                    $n++;
                }
                unset($jobs[$id]);
            }
            foreach ((array)($a['fehlt'] ?? []) as $id) {
                if (!is_string($id) || !ctype_digit($id)) continue;
                Dokumente::vermerken((int)$id, '', 'Auf dem Server nicht mehr gefunden – dort nicht verschoben');
                unset($jobs[$id]);
            }
        }
        Speicher::setzen('post_verschieben', (string)json_encode((object)$jobs));
        return $n;
    }

    /** Angaben aus einem eArztbrief prüfen (kommen aus einer fremden Datei). */
    public static function brief(array $b): array {
        $p = is_array($b['patient'] ?? null) ? $b['patient'] : [];
        // Den Titel des Briefs („E-Arztbrief zu <Name> …“) nicht übernehmen: den Betreff schreibt die KI.
        return ['absender' => self::zeile($b['absender'] ?? '', 120), 'datum' => Dokumente::datum(self::zeile($b['datum'] ?? '', 10)),
            'patient' => ['vorname' => self::zeile($p['vorname'] ?? '', 80), 'nachname' => self::zeile($p['nachname'] ?? '', 80), 'geburtsdatum' => Dokumente::datum(self::zeile($p['geburtsdatum'] ?? '', 10))]];
    }

    /** Alle eingeschalteten Postfächer abrufen, die an der Reihe sind. Liefert [neue Dokumente, Postfächer mit Fehler]. */
    public static function lauf(\PraxisherzModul $k): array {
        $lock = fopen(Speicher::$data . '/.post.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return [0, 0];
        $neu = 0; $fehler = 0;
        try {
            self::abgleichen();
            foreach (self::alle() as $p) {
                if (!$p['an']) continue;
                $st = $p['stand'];
                $pause = !empty($st) && empty($st['ok']) ? self::PAUSE_FEHLER : self::PAUSE;
                if (!empty($st['zeit']) && time() - (int)$st['zeit'] < $pause) continue;
                try {
                    if ($p['spam_lernen'] && $p['protokoll'] === 'imap') {
                        try { self::verschiebenLauf($p, $k); } catch (\Throwable) { /* bleibt vorgemerkt */ }
                    }
                    $neu += self::abruf($p, $k);
                } catch (\Throwable $e) {
                    if (Speicher::pdo()->inTransaction()) Speicher::pdo()->rollBack();
                    self::stand($p['id'], false, 'Der Abruf ist gescheitert.');
                    error_log('dokumente: Postfach-Abruf gescheitert: ' . get_class($e));
                }
                if (empty((self::eins($p['id']) ?? $p)['stand']['ok'])) $fehler++;
            }
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        return [$neu, $fehler];
    }

    /**
     * Nachrichten, die nicht vollständig übernommen wurden (Stand „teil“: Anhang ausgelassen; „gross“: ganze Nachricht zu groß).
     * Sie werden nie gelöscht; der Hinweis bleibt, bis die Nachricht vom Server verschwindet oder ein Admin „Erledigt“ wählt.
     * @return array<string,int> Postfach → Zahl
     */
    public static function unvollstaendig(): array {
        $out = [];
        foreach (Speicher::pdo()->query("SELECT postfach, COUNT(*) n FROM post_gesehen WHERE stand IN ('teil', 'gross') GROUP BY postfach")->fetchAll(\PDO::FETCH_ASSOC) as $z) {
            $id = substr((string)$z['postfach'], 0, 8);   // Spamordner („<id>-s“) zählt zum Postfach
            $out[$id] = ($out[$id] ?? 0) + (int)$z['n'];
        }
        return $out;
    }

    /** „Erledigt“ für die unvollständigen Nachrichten eines Postfachs (von Hand nachgesehen); gelöscht werden sie weiterhin nie. */
    public static function unvollstaendigErledigt(string $id): void {
        if (!preg_match('/^[0-9a-f]{8}$/D', $id)) throw new \RuntimeException('Postfach nicht gefunden.');
        Speicher::pdo()->prepare("UPDATE post_gesehen SET stand = 'gesehen' WHERE postfach IN (?, ?) AND stand IN ('teil', 'gross')")->execute([$id, $id . '-s']);
    }

    /** Postfächer, deren Abruf seit längerem scheitert (für den Hinweis an Admins). */
    public static function gestoert(): int {
        return count(array_filter(self::alle(), fn($p) => $p['an'] && !empty($p['stand']) && empty($p['stand']['ok']) && (int)($p['stand']['seit'] ?? 0) > 0 && time() - (int)$p['stand']['seit'] >= self::FEHLER_HINWEIS));
    }
}
