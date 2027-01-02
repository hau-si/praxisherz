<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Postfächer als Eingang: E-Mail (IMAP oder POP3) und KIM (POP3 über das KIM-Clientmodul im Praxisnetz). Der Dienst
 * praxisherz-dokumente-post ruft jede Minute ab (lib/postabruf.py, nur Python-Bordmittel) und legt PDF- und Bildanhänge in den
 * Posteingang, bei KIM jeden Anhang (Beilagen). Gelöscht wird auf dem Server nur, wenn es am Postfach eingeschaltet ist – und dann nur, was vollständig übernommen ist (Stand
 * „ok“). Alles andere bleibt liegen; was jemand ansehen muss, zählt ansehen(). Im Zweifel nie löschen.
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
    public const VERSUCHE_MAX = 3;        // scheitert dieselbe Nachricht so oft, wird sie gemeldet und nur noch stündlich versucht
    public const SPAET_PAUSE = 3600;      // Gemeldetes (nicht entschlüsselt, nicht abrufbar, Fehlermeldung) noch einmal versuchen …
    public const SPAET_MAX = 200;         // … höchstens so oft
    public const SPERRE_ABRUF = 10;       // Sekunden, die der Abruf bzw. das Senden auf dasselbe KIM-Konto wartet
    public const SPERRE_SENDEN = 20;
    public const FEHLER_HINWEIS = 1800;   // so lange darf der Abruf scheitern, bevor ein Hinweis erscheint
    public const ZEIT = 240;              // Sekunden je Abruf
    /** KIM-Nachrichten dieser Dienste (Anfang der Dienstkennung) gehören der Praxissoftware und bleiben unberührt. */
    public const OHNE_DIENSTE = ['eAU', 'EEB', 'eEB', 'DALE-UV', 'ZBM', 'KVDT', '1ClickAbrechnung', 'Sammelerklaerung', 'eNachricht-Zustell'];
    /**
     * KIM: Nur Nachrichten dieser Dienste (Anfang der Dienstkennung) sind Befunde für den Posteingang (Arztbrief, freie KIM-Mail; ohne Kennung = ältere KIM-Fassung).
     * Alles andere (Rückmeldungen, DMP, Abrechnung, Labordaten als LDT …) bleibt für die Praxissoftware liegen und wird nie gelöscht.
     */
    public const BEFUND_DIENSTE = ['Arztbrief', 'eArztbrief', 'KIM-Mail'];
    /** Gleicher Anfang, aber kein Befund: gehört der Praxissoftware. */
    public const KEINE_BEFUNDE = ['Arztbrief;Eingangsbest', 'eArztbrief;Eingangsbest', 'KIM-Mail;Abwesen', 'KIM-Mail;Eingangsbest'];
    /** Nur diese dürfen nach der Übernahme gelöscht werden; eine unbekannte Art wird übernommen und bleibt zugleich im Postfach. */
    public const SICHERE_DIENSTE = ['Arztbrief;VHitG', 'eArztbrief;VHitG', 'KIM-Mail;Default'];
    /** Nachrichten, die ein Mensch ansehen soll; sie bleiben im Postfach. */
    private const ANSEHEN = "(stand IN ('teil', 'gross', 'fehler', 'defekt') OR (stand = 'virus' AND versuche > 0) OR (stand = 'warten' AND versuche >= " . self::WARTEN_MAX . ") OR (stand = 'versuch' AND versuche >= " . self::VERSUCHE_MAX . '))';

    /** Für Tests: anderes Abrufprogramm (Liste wie für proc_open). */
    public static ?array $programm = null;

    /** Antworten per KIM im letzten Durchgang (Zahlen fürs Protokoll). */
    public static int $geantwortet = 0;
    public static int $gescheitert = 0;

    public static function marke(): string { return Speicher::$data . '/post.an'; }

    /** Was die Basis je Postfach liefert (Zugang) und was dieses Modul dazu speichert (Umgang und Stand). */
    private const ZUGANG = ['name', 'an', 'protokoll', 'host', 'port', 'sicher', 'abdruck', 'nutzer', 'passwort', 'ordner', 'adresse', 'fachdienst', 'mandant', 'client', 'platz', 'smtp_port', 'smtp_fachdienst'];
    private const UMGANG = ['loeschen', 'erst', 'stand', 'anliegen', 'kimtext', 'spam_abruf', 'spam_lernen', 'spam_ordner', 'spam_ort', 'spam_meldung', 'zugang', 'konto'];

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

    /** Prüfwert des KIM-Kontos: Ein neuer Server oder Port des Clientmoduls ändert es nicht. */
    private static function kontowert(array $p): string { return $p['art'] === 'kim' ? substr(hash('sha256', mb_strtolower(trim((string)$p['adresse']))), 0, 16) : ''; }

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
            if ($p['konto'] === '' && $p['zugang'] === self::zugangswert($p)) $p['konto'] = self::kontowert($p);
            $aus[] = $p;
        }
        return $aus;
    }

    public static function leer(string $art): array {
        return ['id' => '', 'art' => $art, 'name' => self::ARTEN[$art] ?? '', 'an' => false, 'protokoll' => $art === 'kim' ? 'pop3' : 'imap', 'host' => '', 'port' => $art === 'kim' ? 995 : 993,
            'sicher' => 'tls', 'abdruck' => '', 'nutzer' => '', 'passwort' => '', 'ordner' => 'INBOX', 'loeschen' => $art === 'kim', 'erst' => true,
            'adresse' => '', 'fachdienst' => '', 'mandant' => '', 'client' => '', 'platz' => '', 'stand' => [], 'zugang' => '', 'konto' => '',
            'smtp_port' => 0, 'smtp_fachdienst' => '', 'anliegen' => false, 'kimtext' => $art === 'kim', 'spam_abruf' => false, 'spam_lernen' => false, 'spam_ordner' => '', 'spam_ort' => '', 'spam_meldung' => ''];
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
            // Dasselbe KIM-Konto über eine neue Adresse des Clientmoduls: Urteile behalten, sonst bekäme T2med Schadsoftware und nicht Entschlüsseltes
            $konto = self::kontowert($p);
            if ($konto === '' || $p['konto'] !== $konto) self::vergessen($p['id']);
            $p = ['zugang' => $wert, 'konto' => $konto, 'erst' => true, 'stand' => [], 'spam_ort' => $p['spam_ordner'], 'spam_meldung' => ''] + $p;
        }
        unset($p);
        self::schreiben($alle);
        KimFilter::abgleichen();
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
        foreach (['post_gesehen', 'kim_frei', 'kim_dokumente'] as $t) Speicher::pdo()->prepare("DELETE FROM $t WHERE postfach = ?")->execute([$id]);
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
        if (!$p['loeschen'] && $p['art'] === 'kim' && $p['an'] && KimFilter::haelt()) throw new \InvalidArgumentException('Der KIM-Filter hält Nachrichten für T2med zurück, die Praxisherz übernommen hat. Ohne Löschen blieben sie für immer im Postfach. Stellen Sie ihn zuerst auf „Nur durchreichen“ oder schalten Sie ihn aus.');
        if (!$p['loeschen'] && $p['art'] === 'kim' && KimFilter::raeumt()) throw new \InvalidArgumentException('Praxisherz löscht gerade noch, was der KIM-Filter zurückgehalten hat. Bitte in einigen Minuten noch einmal versuchen.');
        if ($p['art'] === 'kim') $p['kimtext'] = !empty($f['kimtext']);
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
            'nutzer' => $nutzer, 'passwort' => (string)$p['passwort'], 'ordner' => $p['ordner'], 'ohne_dienste' => $p['art'] === 'kim' ? [...self::OHNE_DIENSTE, ...self::KEINE_BEFUNDE] : [],
            'nur_dienste' => $p['art'] === 'kim' ? self::BEFUND_DIENSTE : [], 'sichere_dienste' => $p['art'] === 'kim' ? self::SICHERE_DIENSTE : []];
    }

    /**
     * Ein KIM-Konto nimmt nur einen Zugriff zugleich an: Abruf (bis alles gemerkt und gelöscht ist) und Senden schließen sich gegenseitig aus.
     * Liefert den Griff der Sperre, true ohne nötige Sperre (E-Mail) oder null, wenn das Konto nach $sekunden noch belegt ist.
     * @return resource|true|null
     */
    private static function sperre(array $p, int $sekunden) {
        if ($p['art'] !== 'kim') return true;
        $f = @fopen(self::sperrdatei((string)$p['adresse']), 'c');
        if (!$f) return null;
        $ende = microtime(true) + $sekunden;
        while (!flock($f, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $ende) { fclose($f); return null; }
            usleep(200000);
        }
        return $f;
    }

    /** Sperrdatei eines KIM-Kontos; der KIM-Filter nimmt dieselbe (kimfilter.json). */
    public static function sperrdatei(string $adresse): string { return Speicher::$data . '/.kim-' . substr(hash('sha256', strtolower($adresse)), 0, 12) . '.lock'; }

    private static function entsperren(mixed $f): void {
        if (!is_resource($f)) return;
        flock($f, LOCK_UN);
        fclose($f);
    }

    /** So lange (Sekunden) wartet unterSperre(): Der Dienst hat mehr Zeit als jemand am Knopf. */
    public static int $warten = PHP_SAPI === 'cli' ? 20 : 4;

    /** $f ausführen, während weder der Abruf noch T2med (KIM-Filter) am Postfach ist. */
    public static function unterSperre(string $id, callable $f): mixed {
        $p = self::eins($id);
        if (!$p || $p['art'] !== 'kim' || !$p['an']) throw new \InvalidArgumentException('Das KIM-Postfach ist nicht mehr eingeschaltet.');
        $sperre = self::sperre($p, self::$warten) ?? throw new \InvalidArgumentException('Das KIM-Postfach ist gerade belegt, weil Praxisherz oder T2med es abruft. Bitte in einer Minute noch einmal versuchen.');
        try { return $f(); } finally { self::entsperren($sperre); }
    }

    /** KIM-Postfach, über das gesendet werden kann (eingeschaltet, mit SMTP-Port), sonst null. */
    public static function kimSendefach(): ?array {
        foreach (self::alle() as $p) if (self::kimSendet($p)) return $p;
        return null;
    }

    public static function kimSendet(array $p): bool { return $p['art'] === 'kim' && $p['an'] && (int)$p['smtp_port'] > 0 && $p['smtp_fachdienst'] !== ''; }

    /** Dienstkennung für freie Nachrichten mit Anhang (kein eArztbrief). Aus der Spezifikation, nicht an einem echten Clientmodul geprüft. */
    public const KIM_DIENST = 'KIM-Mail;Default;V1.0';

    /**
     * Eine Nachricht per KIM senden, mit PDFs oder nur Text: geht per SMTP an das Clientmodul, das signiert und verschlüsselt.
     * $n = [an, betreff, text, dateien (Liste {datei, name}, leer = nur Text), antwort_auf, bezuege, kennung (eigene Message-ID)].
     * Liefert die Message-ID; wirft RuntimeException mit dem Grund, PraxisherzUnklar, wenn sie vielleicht doch hinausging (nie von selbst wiederholen), InvalidArgumentException, wenn das Konto gerade belegt ist (nichts versucht, der
     * Entwurf bleibt). Nie Inhalte ins Protokoll.
     */
    public static function kimSenden(array $p, array $n, \PraxisherzModul $k): string {
        $a = ['modus' => 'senden', 'host' => $p['host'], 'port' => (int)$p['smtp_port'], 'sicher' => $p['sicher'], 'abdruck' => $p['abdruck'],
            'nutzer' => $p['adresse'] . '#' . $p['smtp_fachdienst'] . '#' . $p['mandant'] . '#' . $p['client'] . '#' . $p['platz'],
            'passwort' => (string)$p['passwort'], 'von' => $p['adresse'], 'dienst' => self::KIM_DIENST] + $n;
        $sperre = self::sperre($p, self::SPERRE_SENDEN) ?? throw new \InvalidArgumentException('Das KIM-Postfach ist gerade belegt, weil ' . (KimFilter::an() ? 'Praxisherz oder T2med' : 'Praxisherz') . ' es abruft. Es wurde nichts gesendet. Bitte in einer Minute noch einmal senden.');
        try { $r = self::rufen($a, 120); } finally { self::entsperren($sperre); }
        if (!empty($r['unklar'])) throw new \PraxisherzUnklar(isset($r['abbruch']) ? 'Das KIM-Clientmodul hat beim Senden nicht rechtzeitig geantwortet. Ob die Nachricht hinausging, ist ungeklärt. Bitte beim Empfänger nachfragen, bevor Sie sie noch einmal senden.' : (string)$r['fehler']);
        if (!($r['ok'] ?? false)) throw new \RuntimeException((string)($r['fehler'] ?? 'Senden gescheitert.'));
        return (string)($r['kennung'] ?? '');
    }

    /**
     * Abrufprogramm starten: Auftrag über die Standardeingabe, Antwort (JSON) von der Standardausgabe. Mit „zeilen“ kommt jede Nachricht als eigene
     * Zeile; was vor einem Abbruch fertig war, steht dann trotzdem in „nachrichten“, angefangene ohne Ergebnis in „offen“.
     */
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
            if (microtime(true) > $ende || strlen($aus) > 12_000_000) { proc_terminate($p, 9); fclose($pipes[1]); fclose($pipes[2]); proc_close($p); return self::antwort($aus, 'Der Abruf hat zu lange gedauert.'); }
            usleep(50000);
        }
        fclose($pipes[1]); fclose($pipes[2]);
        proc_close($p);
        return self::antwort($aus, 'Das Abrufprogramm hat nicht geantwortet.');
    }

    /** Ausgabe des Abrufprogramms lesen; fehlt das Ergebnis am Ende, gilt $fehler. */
    private static function antwort(string $aus, string $fehler): array {
        $ende = null;
        $nachrichten = []; $offen = [];
        foreach (explode("\n", $aus) as $zeile) {
            $j = $zeile === '' ? null : json_decode($zeile, true);
            if (!is_array($j)) continue;
            if (isset($j['ok'])) $ende = $j;
            elseif (is_string($j['beginnt'] ?? null)) $offen[$j['beginnt']] = $j['beginnt'];
            elseif (is_array($j['nachricht'] ?? null)) { $nachrichten[] = $j['nachricht']; unset($offen[(string)($j['nachricht']['kennung'] ?? '')]); }
        }
        $ende ??= ['ok' => false, 'fehler' => $fehler, 'unklar' => true, 'abbruch' => true];      // wer sendet, weiß dann nicht, ob es geklappt hat
        $ende['nachrichten'] = array_merge($nachrichten, array_values((array)($ende['nachrichten'] ?? [])));
        $ende['offen'] = array_values($offen);
        return $ende;
    }

    /** Stand eines Postfachs festhalten (liest es dafür frisch: Die Einstellungen können sich während eines Abrufs geändert haben). */
    private static function stand(string $id, bool $ok, string $meldung, int $neu = 0, ?int $zahl = null, array $mehr = [], bool $belegt = false): void {
        $p = self::eins($id);
        if (!$p) return;
        $alt = is_array($p['stand']) ? $p['stand'] : [];
        // Alles wie zuletzt: nur alle fünf Minuten die neue Uhrzeit speichern (der Abruf läuft jede Minute). Fehler immer, danach richtet sich die Pause.
        $her = time() - (int)($alt['zeit'] ?? 0);
        if ($ok && !empty($alt['ok']) && $neu === 0 && !$mehr && ($zahl ?? (int)($alt['zahl'] ?? 0)) === (int)($alt['zahl'] ?? 0) && $alt['meldung'] === mb_substr($meldung, 0, 200) && $her >= 0 && $her < 300) return;
        $p['stand'] = ['zeit' => time(), 'ok' => $ok, 'meldung' => mb_substr($meldung, 0, 200), 'gut' => $ok ? time() : (int)($alt['gut'] ?? 0), 'seit' => $ok ? 0 : ((int)($alt['seit'] ?? 0) ?: time()),
            'zuletzt' => $neu > 0 ? time() : (int)($alt['zuletzt'] ?? 0), 'zahl' => $zahl ?? (int)($alt['zahl'] ?? 0)] + ($belegt ? ['belegt' => true] : []);
        self::ersetzen($mehr + $p);
    }

    // ---- Abruf (Dienst) --------------------------------------------------------------------------------------------
    private static function merken(string $id, string $kennung, string $stand): void {
        Speicher::pdo()->prepare('INSERT INTO post_gesehen (postfach, kennung, stand, versuche, zeit) VALUES (?, ?, ?, 1, ?)
            ON CONFLICT (postfach, kennung) DO UPDATE SET stand = excluded.stand, versuche = versuche + 1, zeit = excluded.zeit')->execute([$id, mb_substr($kennung, 0, 250), $stand, time()]);
    }

    /**
     * Merkliste eines Postfachs: [nicht noch einmal holen, zuletzt holen, vollständig übernommen]. Nicht entschlüsselte KIM-Nachrichten kommen später noch
     * einmal dran; woran der Abruf scheiterte, nach allen anderen; was schon gemeldet ist, nur noch stündlich. „telefon“ = Textnachricht, die das Telefon
     * gerade nicht abholt: wieder, sobald es läuft.
     * @return array{0:list<string>,1:list<string>,2:list<string>}
     */
    private static function bekannt(string $schluessel): array {
        $s = Speicher::pdo()->prepare('SELECT kennung, stand, versuche, zeit FROM post_gesehen WHERE postfach = ?');
        $s->execute([$schluessel]);
        $kennt = $zuletzt = $ok = [];
        $telefon = null;
        foreach ($s->fetchAll(\PDO::FETCH_ASSOC) as $z) {
            $n = (int)$z['versuche'];
            $pause = match ($z['stand']) { 'warten' => $n < self::WARTEN_MAX ? self::WARTEN_PAUSE : self::SPAET_PAUSE, 'versuch' => $n < self::VERSUCHE_MAX ? 0 : self::SPAET_PAUSE, 'fehler' => self::SPAET_PAUSE, 'telefon' => $telefon ??= KimAustausch::bereit() ? 0 : PHP_INT_MAX, default => null };
            if ($pause !== null && $n < self::SPAET_MAX && time() - (int)$z['zeit'] >= $pause) {
                if ($z['stand'] === 'versuch') $zuletzt[] = $z['kennung'];
                continue;
            }
            $kennt[] = $z['kennung'];
            if ($z['stand'] === 'ok') $ok[] = $z['kennung'];
        }
        return [$kennt, $zuletzt, $ok];
    }

    /** Ein Postfach abrufen. Liefert die Zahl neuer Dokumente. */
    public static function abruf(array $p, \PraxisherzModul $k): int {
        $sperre = self::sperre($p, self::SPERRE_ABRUF);
        if ($sperre === null) { self::stand($p['id'], false, KimFilter::an() ? 'Das Postfach ist gerade belegt: T2med ruft es ab, oder es wird darüber gesendet.' : 'Das Postfach ist gerade belegt: Über dieses KIM-Konto wird gesendet.', belegt: true); return 0; }
        try { return self::abrufen($p, $k); } finally { self::entsperren($sperre); }
    }

    private static function abrufen(array $p, \PraxisherzModul $k): int {
        $pdo = Speicher::pdo();
        $ziel = Speicher::ordner('arbeit') . '/post-' . bin2hex(random_bytes(6));
        mkdir($ziel, 0700);
        try {
            // Erster Abruf: Was schon im Postfach liegt, nur merken (sonst käme die ganze alte Post in den Eingang).
            if ($p['erst']) {
                $a = self::rufen(self::auftrag($p, 'liste'), 60);
                if (empty($a['ok'])) { self::stand($p['id'], false, self::zeile($a['fehler'] ?? 'Fehler', 200), belegt: !empty($a['belegt'])); return 0; }
                $liste = array_filter((array)($a['alle'] ?? []), static fn($x): bool => is_string($x) && $x !== '');
                // Nur der Weg zum selben KIM-Konto ist neu und die Kennungen stimmen noch: weitermachen, Unbekanntes ist neue Post
                $s = $pdo->prepare('SELECT kennung FROM post_gesehen WHERE postfach = ? UNION SELECT kennung FROM kim_frei WHERE postfach = ?');
                $s->execute([$p['id'], $p['id']]);
                if (!array_intersect($liste, $s->fetchAll(\PDO::FETCH_COLUMN))) {
                    $pdo->beginTransaction();
                    foreach ($liste as $kennung) self::merken($p['id'], $kennung, 'alt');
                    $pdo->commit();
                }
                self::stand($p['id'], true, '', 0, count((array)($a['alle'] ?? [])), ['erst' => false]);
                return 0;
            }
            // KIM-Filter: Was T2med schon bekommen hat, gehört T2med – nicht übernehmen und nicht löschen
            $frei = $p['art'] === 'kim' ? KimFilter::freieMerken($p['id']) : [];
            [$kennt, $zuletzt, $ok] = self::bekannt($p['id']);
            if ($frei) [$kennt, $zuletzt, $ok] = [array_values(array_unique(array_merge($kennt, $frei))), array_values(array_diff($zuletzt, $frei)), array_values(array_diff($ok, $frei))];
            $weg = !$p['loeschen'] ? [] : ($p['art'] === 'kim' ? KimFilter::faellig($p['id'], $ok) : $ok);
            // Postfach für Anliegen: mit Text und Bewertung abrufen und an das Telefon geben (nur, solange das Telefon seinen Schlüssel bereitstellt)
            $anliegen = $p['art'] === 'email' && !empty($p['anliegen']) && Anliegen::moeglich();
            // Messgeräte der Kühlschränke (nur E-Mail, nur vom Modul QM genannte Absender): CSV und PDF gehen dorthin
            $messdaten = $p['art'] === 'email' ? Messdaten::absender() : [];
            $a = self::rufen(self::auftrag($p, 'abruf') + ['kennt' => $kennt, 'weg' => $weg, 'ziel' => $ziel, 'max' => self::JE_LAUF, 'mit_text' => $anliegen, 'messdaten' => $messdaten,
                'zuletzt' => $zuletzt, 'frist' => self::ZEIT - 60, 'zeilen' => true]
                + ($p['art'] === 'kim' ? ['gesendet' => Kim::kennungen()] : []), self::ZEIT);
            $neu = 0;
            foreach ($a['nachrichten'] as $n) {
                if (!is_array($n) || !is_string($n['kennung'] ?? null) || $n['kennung'] === '') continue;
                // Jede Nachricht für sich: Scheitert eine, kommen die übrigen trotzdem an, und sie wird später noch einmal versucht.
                try { $neu += self::nachricht($p, $n, $ziel, $anliegen, $messdaten); }
                catch (\Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    self::merken($p['id'], $n['kennung'], 'versuch');
                    error_log('dokumente: Nachricht aus einem Postfach nicht übernommen: ' . get_class($e));
                }
            }
            foreach ($a['offen'] as $kennung) if ($kennung !== '') self::merken($p['id'], $kennung, 'versuch');
            // Abgebrochen: Was fertig war, ist oben übernommen und gemerkt. Gelöscht und aufgeräumt wird erst nach einem vollständigen Abruf.
            if (empty($a['ok'])) { self::stand($p['id'], false, self::zeile($a['fehler'] ?? 'Fehler', 200), $neu, belegt: !empty($a['belegt'])); return $neu; }
            // Löschen gleich nach dem Ablegen (Meldung des Nutzers 21.12.2026: KIM-Nachrichten kamen trotz „Löschen“ in T2med an, weil erst der
            // nächste Abruf eine Minute später löschte und T2med dazwischen abholte). Nur, was jetzt vollständig im Posteingang liegt (Stand ok).
            // Mit KIM-Filter sieht T2med es nicht: Dann bleibt es noch liegen, falls jemand „An T2med geben“ wählt.
            if ($p['loeschen'] && !($p['art'] === 'kim' && KimFilter::behaelt($p['id']))) {
                $jetzt = array_values(array_filter(array_map(fn($n) => is_array($n) && is_string($n['kennung'] ?? null) ? $n['kennung'] : '', $a['nachrichten']), 'strlen'));
                $ok = [];
                if ($jetzt) {
                    $s = $pdo->prepare('SELECT kennung FROM post_gesehen g WHERE postfach = ? AND stand = ? AND kennung IN (' . implode(',', array_fill(0, count($jetzt), '?'))
                        . ') AND NOT EXISTS (SELECT 1 FROM kim_frei f WHERE f.postfach = g.postfach AND f.kennung = g.kennung)');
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
            $s = $pdo->prepare('SELECT kennung FROM post_gesehen WHERE postfach = ? UNION SELECT kennung FROM kim_frei WHERE postfach = ?');
            $s->execute([$p['id'], $p['id']]);
            $fort = array_filter($s->fetchAll(\PDO::FETCH_COLUMN), fn($kennung) => !isset($alle[$kennung]));
            if ($fort) {
                $pdo->beginTransaction();
                if ($p['art'] === 'kim') KimFilter::verschwunden($p['id'], array_map('strval', array_values($fort)));
                foreach (['post_gesehen', 'kim_frei', 'kim_dokumente'] as $t) {
                    $l = $pdo->prepare("DELETE FROM $t WHERE postfach = ? AND kennung = ?");
                    foreach ($fort as $kennung) $l->execute([$p['id'], $kennung]);
                }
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

    /** Eine abgerufene Nachricht übernehmen und merken. Liefert die Zahl neuer Dokumente bzw. Anliegen. */
    private static function nachricht(array $p, array $n, string $ziel, bool $anliegen, array $messdaten): int {
        $kim = $p['art'] === 'kim';
        $stand = in_array($n['stand'] ?? '', ['ok', 'teil', 'leer', 'gross', 'warten', 'dienst', 'fehler', 'defekt'], true) ? $n['stand'] : 'leer';
        if ($messdaten && is_array($n['messdaten'] ?? null)) {
            $stand = Messdaten::uebergeben($n, $ziel);   // null: QM nimmt gerade nichts an, die Nachricht kommt wieder
            if ($stand !== null) self::merken($p['id'], $n['kennung'], $stand);
            return 0;
        }
        // Unzustellbar-Meldung zu einer per KIM gesendeten Nachricht: den Eintrag im Ausgang rot zeigen. Die Meldung selbst bleibt im Postfach.
        // Gehört sie zu keinem Eintrag und keinem Dienst der Praxissoftware, soll sie jemand ansehen.
        if ($kim && is_array($n['unzustellbar'] ?? null)) {
            // Stündlich wiederholt (Stand „fehler“): nicht noch einmal zuordnen, sonst träfe eine Meldung ohne Datum eine erst später gesendete Nachricht
            $s = Speicher::pdo()->prepare("SELECT 1 FROM post_gesehen WHERE postfach = ? AND kennung = ? AND stand = 'fehler'");
            $s->execute([$p['id'], $n['kennung']]);
            $treffer = $s->fetchColumn() === false ? Kim::unzustellbar($n['unzustellbar'], (int)($n['zeit'] ?? 0)) : 0;
            self::merken($p['id'], $n['kennung'], $treffer === 0 && empty($n['fremd']) ? 'fehler' : 'leer');
            return 0;
        }
        // Unzustellbar-Meldung zu einer Antwort aus dem Telefon: dem Anliegen melden statt ein neues anzulegen
        if ($anliegen && is_array($n['fehler'] ?? null)) {
            if (Anliegen::zustellfehler($n['fehler'], (int)($n['zeit'] ?? 0))) self::merken($p['id'], $n['kennung'], 'ok');
            return 0;
        }
        if ($anliegen && in_array($stand, ['ok', 'teil', 'leer'], true) && (trim((string)($n['text'] ?? '')) !== '' || !empty($n['dateien']))) {
            return self::alsAnliegen($p, $p['id'], (string)$p['ordner'], $n, $stand, $ziel);
        }
        // Freie KIM-Mail ohne Anhang: Anliegen im Telefon. Nimmt das Telefon keine an, bleibt sie wie bisher im Postfach (Stand „leer“).
        $frei = $kim && $stand === 'leer' && is_string($n['nurtext'] ?? null) && !empty($p['kimtext']);
        if ($frei && KimAustausch::telefonStill()) { self::merken($p['id'], $n['kennung'], 'telefon'); return 0; }        // holt nichts ab: liegen lassen, bis es wieder läuft
        if ($frei && KimAustausch::bereit()) {
            if (!KimAustausch::uebergeben($p, $n)) return 0;                  // kommt beim nächsten Abruf wieder
            self::merken($p['id'], $n['kennung'], empty($n['bleibt']) ? 'ok' : 'gesehen');
            return 1;
        }
        $neu = 0;
        if (($stand === 'ok' || $stand === 'teil') && !empty($n['dateien'])) {
            $fehlt = 0;
            $rechnung = false;
            $zeit = (int)($n['zeit'] ?? 0);
            if ($zeit <= 0 || $zeit > time() + 300) $zeit = time();
            $von = self::zeile($n['von'] ?? '', 120);
            $betreff = self::zeile($n['betreff'] ?? '', 150);
            $vorgabe = self::beigabe($n, $kim);
            $bleibt = self::bleibtText($n);
            $fertig = $neue = $beiwerk = $gesehen = [];
            $virus = false;
            $muster = $kim ? '/^[0-9a-f]{16}\.(pdf|jpg|png|bin)$/D' : '/^[0-9a-f]{16}\.(pdf|jpg|png)$/D';
            // Gemeinsame Kennung aller Dokumente dieser Nachricht; aus ihr selbst berechnet, damit ein zweiter Versuch nach einem Abbruch dieselbe ergibt
            $gruppe = substr(hash('sha256', $p['id'] . '|' . $n['kennung'] . '|' . $von . '|' . (int)($n['zeit'] ?? 0)), 0, 16);
            $ende = microtime(true) + Beilagen::ZEIT_NACHRICHT;
            $verweis = $kim ? KimAustausch::merken($p, $n) : 0;          // wohin eine Antwort geht
            // Virenprüfung (nur mit ClamAV auf dem Server): erst alle Anhänge, dann ablegen. Gelingt sie gerade nicht, kommt die ganze Nachricht später wieder.
            $geprueft = Virenscan::alle(array_map(static fn($d): string => is_array($d) && preg_match($muster, (string)($d['datei'] ?? '')) ? $ziel . '/' . $d['datei'] : '', array_values((array)$n['dateien'])));
            if (in_array('spaeter', $geprueft, true)) return 0;
            foreach ((array)$n['dateien'] as $d) {
                $datei = is_array($d) && preg_match($muster, (string)($d['datei'] ?? '')) ? $ziel . '/' . $d['datei'] : '';
                if ($datei === '' || !is_file($datei) || is_link($datei)) { $fehlt++; continue; }
                // Befallenes kommt nie in den Posteingang; die Nachricht bleibt im Postfach
                if (($geprueft[$datei] ?? '') === 'virus') { @unlink($datei); $virus = true; continue; }
                $ungeprueft = ($geprueft[$datei] ?? '') === 'ungeprueft';
                $anhang = self::zeile($d['name'] ?? '', 120);
                if ($kim && !empty($d['beiwerk'])) { $beiwerk[] = [$datei, $anhang, $ungeprueft]; continue; }
                // Dieselbe Datei zweimal angehängt: ein Dokument
                $wert = (string)hash_file('sha256', $datei);
                if (isset($gesehen[$wert])) { @unlink($datei); continue; }
                $gesehen[$wert] = true;
                try {
                    $original = null;
                    if (str_ends_with($datei, '.pdf') || !$kim) $pdf = Verarbeitung::alsPdf((string)file_get_contents($datei, false, null, 0, Dokumente::MAX_PDF + 1));
                    else {
                        [$pdf, $wie] = Beilagen::umwandeln($datei, $anhang, self::zeile($d['typ'] ?? '', 100), (int)ceil($ende - microtime(true)));
                        if (str_ends_with($datei, '.bin') || $wie === 'deckblatt') $original = (string)file_get_contents($datei);
                    }
                    // E-Mail: ohne Skripte und eingebettete Dateien neu schreiben (KIM kommt geprüft und unterschrieben, bleibt also unverändert)
                    $sauber = !$kim && str_ends_with($datei, '.pdf') ? Verarbeitung::sauber($pdf) : ['pdf' => $pdf, 'rechnung' => false];
                    if ($sauber['rechnung'] ?? false) $rechnung = true;           // E-Rechnung: das Original mit den Rechnungsdaten bleibt im Postfach
                    $pdf = $sauber['pdf'] ?? $pdf;
                    $dok = Dokumente::anlegen($p['art'], $pdf, $von !== '' ? $von : 'unbekanntem Absender', $zeit);
                    if ($dok > 0) {
                        $neu++;
                        $neue[] = $dok;
                        // KIM-Arztbrief: Absender, Datum, Titel und Patient stehen in der beiliegenden Datei und gelten vor der KI.
                        Dokumente::setzen($dok, ['nachricht' => $gruppe, 'kim' => $verweis] + ($vorgabe ? ['vorgabe' => (string)json_encode($vorgabe, JSON_UNESCAPED_UNICODE)] : []));
                        if ($ungeprueft) Dokumente::vermerken($dok, '', 'Nicht auf Viren geprüft: Der Virenschutz des Servers antwortete nicht. Bitte nur öffnen, wenn Sie den Absender kennen');
                        if ($sauber === null) Dokumente::vermerken($dok, '', 'Die PDF ließ sich nicht bereinigen (zum Beispiel mit Kennwort geschützt)');
                        elseif ($sauber['rechnung']) Dokumente::vermerken($dok, '', 'E-Rechnung: Das Original mit den Rechnungsdaten bleibt im Postfach');
                        Dokumente::vermerken($dok, '', ($betreff !== '' ? 'Betreff der Nachricht: „' . $betreff . '“' : 'Nachricht ohne Betreff') . ($anhang !== '' ? ', Anhang „' . $anhang . '“' : ''));
                    } else {
                        $dok = Dokumente::nochmalEingegangen($pdf, $p['art'], $fertig, $vorgabe);
                        if ($dok === 0) { $fehlt++; continue; }                // gerade gelöscht: nicht übernommen, also nie vom Server löschen
                        if ($verweis > 0) Dokumente::setzen($dok, ['kim' => $verweis]);      // geantwortet wird auf die jüngste Nachricht
                    }
                    if ($original !== null) Beilagen::hinzufuegen($dok, $anhang, $original, 'original' . ($ungeprueft ? ' ungeprueft' : ''));
                    if ($bleibt !== '' && !in_array($dok, $fertig, true)) Dokumente::vermerken($dok, '', $bleibt);
                    $fertig[] = $dok;
                } catch (\InvalidArgumentException) {
                    // Anhang nicht lesbar oder zu groß: auslassen, die Nachricht aber nie löschen
                    $fehlt++;
                }
                @unlink($datei);
            }
            // Beiwerk (XML des Arztbriefs, Signatur …) ans erste Dokument der Nachricht, damit nichts fehlt, wenn sie im Postfach gelöscht wird
            $erstes = $neue[0] ?? $fertig[0] ?? 0;
            foreach ($beiwerk as [$datei, $anhang, $ungeprueft]) {
                if ($erstes > 0) Beilagen::hinzufuegen($erstes, $anhang, (string)file_get_contents($datei), 'beiwerk' . ($ungeprueft ? ' ungeprueft' : ''));
                else $fehlt++;
                @unlink($datei);
            }
            // Ein einzelnes Dokument braucht keine gemeinsame Kennung (beim zweiten Versuch zählen die vom ersten mit)
            $pdo = Speicher::pdo();
            $s = $pdo->prepare('SELECT COUNT(*) FROM dokumente WHERE nachricht = ?');
            $s->execute([$gruppe]);
            if ((int)$s->fetchColumn() === 1) $pdo->prepare("UPDATE dokumente SET nachricht = '' WHERE nachricht = ?")->execute([$gruppe]);
            if ($virus) foreach (array_unique($fertig) as $dok) Dokumente::vermerken($dok, '', 'Ein weiterer Anhang dieser Nachricht enthielt Schadsoftware und wurde nicht übernommen. Die Nachricht bleibt im Postfach');
            if ($virus) $stand = 'virus';
            elseif ($fehlt > 0) $stand = 'teil';
            elseif ($stand === 'ok' && ($rechnung || !empty($n['bleibt']))) $stand = 'gesehen';
            if ($kim && $fertig) KimFilter::verweisen($p['id'], $n['kennung'], $fertig);
        } elseif ($stand === 'ok') $stand = 'leer';
        self::merken($p['id'], $n['kennung'], $stand);
        return $neu;
    }

    /** Was das Dokument aus der Nachricht mitbringt (Spalte „vorgabe“): Angaben des eArztbriefs, Text der Nachricht, Warnung zur Signatur. */
    private static function beigabe(array $n, bool $kim): array {
        $unecht = in_array('signatur', (array)($n['bleibt'] ?? []), true);
        $aus = $kim && !$unecht && is_array($n['brief'] ?? null) ? self::brief($n['brief']) : [];       // ungeprüften Angaben zum Patienten nicht folgen
        $text = is_string($n['nachricht'] ?? null) ? trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', '', $n['nachricht'])) : '';
        if ($text !== '') $aus['text'] = mb_substr($text, 0, 20000);
        if ($unecht) $aus['warnung'] = 'Absender und Inhalt dieser KIM-Nachricht sind nicht bestätigt. Bitte beim Absender nachfragen, bevor Sie das Dokument verwenden.';
        return $aus;
    }

    /** Vermerk am Dokument, warum die Nachricht im Postfach bleibt ('' = sie ist vollständig übernommen). */
    private static function bleibtText(array $n): string {
        $gruende = [];
        $rest = array_map(static fn($r): string => '„' . self::zeile($r, 60) . '“', array_slice(array_filter((array)($n['rest'] ?? []), 'is_string'), 0, 3));
        $mehr = count((array)($n['rest'] ?? [])) - count($rest);
        if ($rest) $gruende[] = 'nicht übernommen: ' . implode(', ', $rest) . ($mehr > 0 ? " und $mehr weitere" : '');
        foreach (['signatur' => 'Signatur nicht gültig', 'dienst' => 'unbekannte Art der Nachricht', 'antwort' => 'automatische Antwort', 'text' => 'ihr Text steht hier nicht vollständig', 'daten' => 'sie enthält Daten für T2med'] as $g => $wort)
            if (in_array($g, (array)($n['bleibt'] ?? []), true)) $gruende[] = $wort;
        return $gruende ? 'Die Nachricht bleibt im Postfach (' . implode('; ', $gruende) . ')' : '';
    }

    /**
     * Eine Nachricht als Anliegen ans Telefon und ins E-Mail-Archiv. $schluessel = Merkliste (Postfach oder „<id>-s“ für den Spamordner),
     * $ort = Ordner auf dem Server. Liefert 1 bei einer neuen Nachricht, sonst 0 (Telefon nicht erreichbar: nicht gemerkt, kommt wieder).
     */
    private static function alsAnliegen(array $p, string $schluessel, string $ort, array $n, string $stand, string $ziel): int {
        $zeit = (int)($n['zeit'] ?? 0);
        if ($zeit <= 0 || $zeit > time() + 300) $zeit = time();
        $msgid = self::zeile($n['antwort_id'] ?? '', 200);
        // Gelöscht werden darf nur, was ganz im Telefon ankommt: kein ausgelassener Anhang, kein gekürzter Text
        $ganz = $stand === 'teil' ? 'teil' : (!empty($n['bleibt']) || mb_strlen((string)($n['text'] ?? '')) > Anliegen::TEXT_MAX ? 'gesehen' : 'ok');
        // Selbst auf dem Server verschoben (Spam ↔ Eingang): schon im Archiv – nur den neuen Ort merken, kein zweites Anliegen
        $da = $msgid !== '' ? Mailarchiv::schonDa($p['id'], $msgid) : 0;
        if ($da > 0) {
            Mailarchiv::serverOrt($da, $ort, $n['kennung']);
            self::merken($schluessel, $n['kennung'], $ganz === 'ok' ? 'ok' : 'gesehen');
            return 0;
        }
        $info = null;
        if (!Anliegen::uebergeben($n, $ziel, $zeit, $info)) return 0;
        // Jede E-Mail kommt zusätzlich ins E-Mail-Archiv (Spam in den Ordner „Spam“); ein Fehler dort hält die Übergabe ans Telefon nie auf
        try { if (is_array($info)) Mailarchiv::aufnehmen($info + ['postfach' => $p['id'], 'ort' => $ort, 'server' => $n['kennung']], $zeit); } catch (\Throwable) { /* nur das Archiv fehlt dann */ }
        // Anhang unterwegs ausgefallen (Virus, nicht lesbar): Das Telefon nennt ihn nicht oder nur mit Namen, das Original bleibt deshalb im Postfach
        if ($ganz === 'ok' && is_array($info) && count((array)($info['anhaenge'] ?? [])) < count((array)($n['dateien'] ?? []))) $ganz = 'gesehen';
        self::merken($schluessel, $n['kennung'], $ganz);
        return 1;
    }

    /**
     * Spamordner des Postfachs lesen (nur lesen, nie löschen). Alles von dort gilt als Spam und liegt im E-Mail-Archiv unter „Spam“
     * (im Telefon bei den Spam-Anliegen); „Kein Spam“ holt es von dort zurück. Liefert die Zahl neuer Nachrichten.
     */
    private static function spamAbruf(array $p, \PraxisherzModul $k, string $ziel): int {
        $pdo = Speicher::pdo();
        $schluessel = $p['id'] . '-s';
        [$kennt, $zuletzt] = self::bekannt($schluessel);
        $a = self::rufen(array_merge(self::auftrag($p, 'abruf'), ['ordner' => $p['spam_ordner'], 'spam_suchen' => true, 'kennt' => $kennt, 'weg' => [], 'ziel' => $ziel, 'max' => self::JE_LAUF, 'mit_text' => true,
            'zuletzt' => $zuletzt, 'frist' => self::ZEIT - 60, 'zeilen' => true]), self::ZEIT);
        $q = self::eins($p['id']);
        if (!$q) return 0;
        // Abgebrochen: Was fertig war, wird trotzdem übernommen und gemerkt (wie beim Posteingang).
        $ort = self::zeile($a['ordner'] ?? '', 80);
        if ($ort === '') $ort = (string)$q['spam_ort'];
        self::ersetzen(['spam_meldung' => empty($a['ok']) ? self::zeile($a['fehler'] ?? 'Fehler', 200) : '', 'spam_ort' => $ort] + $q);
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
            try { $neu += self::alsAnliegen($p, $schluessel, $ort, $n, $stand, $ziel); }
            catch (\Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                self::merken($schluessel, $n['kennung'], 'versuch');
                error_log('dokumente: Nachricht aus einem Spamordner nicht übernommen: ' . get_class($e));
            }
        }
        foreach ($a['offen'] as $kennung) if ($kennung !== '') self::merken($schluessel, $kennung, 'versuch');
        if (empty($a['ok'])) return $neu;
        $alle = array_flip(array_filter((array)($a['alle'] ?? []), 'is_string'));
        $s = $pdo->prepare('SELECT kennung FROM post_gesehen WHERE postfach = ?');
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
            KimFilter::dienstPruefen();
            // Antworten per KIM zuerst: Darauf wartet jemand. Ein Fehler hier hält den Abruf nie auf.
            try { [self::$geantwortet, self::$gescheitert] = KimAustausch::lauf($k); } catch (\Throwable $e) {
                if (Speicher::pdo()->inTransaction()) Speicher::pdo()->rollBack();
                error_log('dokumente: Antworten per KIM gescheitert: ' . get_class($e));
            }
            foreach (self::alle() as $p) {
                if (!$p['an']) continue;
                $st = $p['stand'];
                $pause = !empty($st) && empty($st['ok']) && empty($st['belegt']) ? self::PAUSE_FEHLER : self::PAUSE;      // belegt ist kein Fehler: gleich beim nächsten Mal wieder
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
                $st = (self::eins($p['id']) ?? $p)['stand'];
                if (empty($st['ok']) && empty($st['belegt'])) $fehler++;
            }
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        return [$neu, $fehler];
    }

    private const GRUENDE = ['teil' => 'teil', 'gross' => 'teil', 'virus' => 'virus', 'fehler' => 'fehler', 'warten' => 'warten', 'versuch' => 'defekt', 'defekt' => 'defekt'];
    /** Worum es geht: [eine, mehrere] */
    private const GRUND_TEXT = ['teil' => ['1 Nachricht nicht vollständig übernommen (zu viele, zu große oder andere Anhänge)', '%d Nachrichten nicht vollständig übernommen (zu viele, zu große oder andere Anhänge)'],
        'virus' => ['1 Nachricht mit Schadsoftware im Anhang', '%d Nachrichten mit Schadsoftware im Anhang'],
        'fehler' => ['1 Fehlermeldung zu einer gesendeten oder empfangenen Nachricht', '%d Fehlermeldungen zu gesendeten oder empfangenen Nachrichten'],
        'warten' => ['1 Nachricht konnte das KIM-Clientmodul nicht entschlüsseln', '%d Nachrichten konnte das KIM-Clientmodul nicht entschlüsseln'],
        'defekt' => ['1 Nachricht ließ sich nicht abrufen oder nicht lesen', '%d Nachrichten ließen sich nicht abrufen oder nicht lesen']];

    /**
     * Nachrichten, die jemand im Postfach ansehen soll: unvollständig, zu groß, Schadsoftware, Fehlermeldung, nicht entschlüsselt, nicht abrufbar. Sie werden nie
     * gelöscht; der Hinweis bleibt, bis die Nachricht doch noch ankommt, vom Server verschwindet oder ein Admin „Erledigt“ wählt.
     * @return array<string, array<string, int>> Postfach → Grund → Zahl
     */
    public static function ansehen(): array {
        $out = [];
        // Hält der KIM-Filter zurück, sieht auch T2med nicht Entschlüsseltes nicht: schon nach einer Stunde melden
        $auch = KimFilter::haelt() ? " OR (stand = 'warten' AND versuche >= " . KimFilter::WARTEN_AB . ')' : '';
        foreach (Speicher::pdo()->query('SELECT postfach, stand, COUNT(*) n FROM post_gesehen WHERE ' . self::ANSEHEN . $auch . ' GROUP BY postfach, stand')->fetchAll(\PDO::FETCH_ASSOC) as $z) {
            $id = substr((string)$z['postfach'], 0, 8);   // Spamordner („<id>-s“) zählt zum Postfach
            $grund = self::GRUENDE[$z['stand']];
            $out[$id][$grund] = ($out[$id][$grund] ?? 0) + (int)$z['n'];
        }
        return $out;
    }

    /** @param array<string, int> $gruende @return list<string> je Grund ein Satzteil */
    public static function ansehenText(array $gruende): array {
        $o = [];
        foreach (self::GRUND_TEXT as $g => [$eine, $mehrere]) if (($n = $gruende[$g] ?? 0) > 0) $o[] = $n === 1 ? $eine : sprintf($mehrere, $n);
        return $o;
    }

    /** @return array<string,int> Postfach → Zahl der Nachrichten, die jemand ansehen soll */
    public static function unvollstaendig(): array { return array_map('array_sum', self::ansehen()); }

    /** „Erledigt“ für diese Nachrichten eines Postfachs (von Hand nachgesehen); gelöscht werden sie weiterhin nie. */
    public static function unvollstaendigErledigt(string $id): void {
        if (!preg_match('/^[0-9a-f]{8}$/D', $id)) throw new \RuntimeException('Postfach nicht gefunden.');
        // Hält der KIM-Filter zurück, entscheidet über Ungelesenes nur „An T2med geben“: „gesehen“ zeigte es T2med nebenbei
        $ohne = KimFilter::haelt() ? " AND stand NOT IN ('warten', 'versuch')" : '';
        // Schadsoftware bleibt „virus“ (versuche 0 = erledigt): Der KIM-Filter gibt sie nie an T2med
        Speicher::pdo()->prepare("UPDATE post_gesehen SET stand = CASE stand WHEN 'virus' THEN 'virus' ELSE 'gesehen' END, versuche = CASE stand WHEN 'virus' THEN 0 ELSE versuche END WHERE postfach IN (?, ?) AND " . self::ANSEHEN . $ohne)->execute([$id, $id . '-s']);
    }

    /** Postfächer, deren Abruf seit längerem scheitert (für den Hinweis an Admins). */
    public static function gestoert(): int {
        return count(array_filter(self::alle(), fn($p) => $p['an'] && !empty($p['stand']) && empty($p['stand']['ok']) && (int)($p['stand']['seit'] ?? 0) > 0 && time() - (int)$p['stand']['seit'] >= self::FEHLER_HINWEIS));
    }
}
