<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Einstellungen der Telefonanlage (anlage.json im Datenordner). Passwörter der Leitungen und Telefone liegen dort nur
 * verschlüsselt (Schlüssel des Moduls von der Basis). Prüfen und Erzeugen der Asterisk-Dateien macht lib/anlage.py;
 * PHP reicht die Einstellungen samt entschlüsselten Passwörtern nur über stdin weiter.
 */
final class Anlage {
    public static string $data = '/var/lib/praxisherz/telefon';
    /** @var callable|null Nur Tests: statt python3 lib/anlage.py */
    public static $runner = null;

    public const ANBIETER = [
        '1und1' => '1&1 (UDP)', '1und1-tls' => '1&1 (TLS, verschlüsselt)', 'telekom' => 'Telekom', 'sipgate' => 'sipgate (Basic/Team)',
        'voip2gsm' => 'voip2gsm', 'fonial' => 'Fonial / Plusnet', 'sipgate-trunk' => 'sipgate trunking (nur Überlauf)', 'andere' => 'Anderer Anbieter',
    ];

    public static function leer(): array {
        return ['leitungen' => [], 'fax' => ['leitung' => '', 'nummer' => '', 'kennung' => '', 'name' => 'Fax'],
            'telefon' => ['leitung_ein' => '', 'nummer_ein' => '', 'leitung_aus' => '', 'kennung_aus' => '', 'aus_zaehlt' => true, 'ausland' => false, 'sonderrufnummern' => false],
            'ueberlauf' => ['leitung' => '', 'nummer' => ''], 'durchwahlen' => [], 'kanaele' => ['gesamt' => 4, 'telefon' => 3, 'fax' => 3, 'ueberlauf' => 2],
            'warteschlange' => ['max_wartend' => 5, 'rufversuch' => 120], 'nebenstellen' => [], 'netz' => ['lokal' => '', 'erlaubt' => '', 'extern' => ''],
            'provisionierung' => ['aktiv' => false, 'schluessel' => ''], 'tasten' => [],
            'kienzlefon' => ['aktiv' => false, 'tts' => 'piper', 'google' => ['schluessel' => '', 'stimme' => '', 'tempo' => ''], 'wartemusik' => 'klingelzeichen', 'whisper_genau' => false, 'rufgruppen' => false,
                'einfach' => ['an' => true, 'tasten' => Einfach::TASTEN, 'texte' => []]]];
    }

    public static function laden(): array {
        $d = json_decode((string)@file_get_contents(self::$data . '/anlage.json'), true);
        $leer = self::leer();
        if (!is_array($d)) return $leer;
        foreach ($leer as $k => $v) {
            if (!array_key_exists($k, $d) || gettype($d[$k]) !== gettype($v)) $d[$k] = $v;
            elseif (is_array($v) && !array_is_list($v) && $v !== []) $d[$k] += $v;
        }
        return $d;
    }

    public static function eingerichtet(): bool { return is_file(self::$data . '/anlage.json'); }

    /** Prüfen (lib/anlage.py), speichern, anwenden. Liefert das Ergebnis von „anwenden“. */
    public static function speichern(array $cfg, \PraxisherzModul $k): array {
        $cfg = self::adminErgaenzen($cfg, $k);
        $klar = self::klartext($cfg, $k);
        $r = self::python('pruefen', $klar);
        if (($r['ok'] ?? false) !== true) throw new \InvalidArgumentException((string)($r['fehler'] ?? 'Einstellungen ungültig.'));
        $json = json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        $tmp = self::$data . '/.anlage.json.neu';
        if (file_put_contents($tmp, $json) !== strlen($json)) throw new \RuntimeException('Einstellungen ließen sich nicht speichern.');
        chmod($tmp, 0600);
        rename($tmp, self::$data . '/anlage.json');
        return self::anwenden($k, $cfg);
    }

    /** Gespeicherte Einstellungen an Asterisk geben (nach dem Speichern und nach einem Update). */
    public static function anwenden(\PraxisherzModul $k, ?array $cfg = null): array {
        $cfg ??= self::laden();
        // Schlüsselpaar für die Vorgänge vor dem ersten Start des Whisper-Workers (der braucht den öffentlichen Teil).
        if ($cfg['kienzlefon']['aktiv'] ?? false) Vorgaenge::schluesselSicherstellen($k);
        $vw = Verzeichnis::einstellungen()['ortsvorwahl'];
        $r = self::python('anwenden', self::klartext($cfg, $k));
        if (($r['ok'] ?? false) !== true) throw new \RuntimeException((string)($r['fehler'] ?? 'Die Anlage ließ sich nicht neu laden.'));
        @file_put_contents(self::vorwahlDatei(), $vw);
        return $r;
    }

    private static function vorwahlDatei(): string { return self::$data . '/vorwahl-angewendet'; }

    /**
     * Die Ortsvorwahl steht im Patientenverzeichnis der Basis (Praxis → Patienten). Ändert sie sich dort, schreibt das Telefon die Wahlregeln
     * mit Sprachmenü beim nächsten Hinweis-Abruf neu (sonst wählt die Anlage Nummern ohne 0 mit der alten Vorwahl). true = neu angewendet.
     */
    public static function vorwahlNachziehen(\PraxisherzModul $k): bool {
        if (!self::eingerichtet() || !(self::laden()['kienzlefon']['aktiv'] ?? false)) return false;
        $vw = Verzeichnis::einstellungen()['ortsvorwahl'];
        $alt = @file_get_contents(self::vorwahlDatei());
        if ($alt === $vw) return false;
        @file_put_contents(self::vorwahlDatei(), $vw);      // zuerst merken: nur ein Abruf wendet an
        try { self::anwenden($k); }
        catch (\Throwable $e) { @unlink(self::vorwahlDatei()); error_log('telefon: Wahlregeln nach neuer Ortsvorwahl nicht geschrieben: ' . get_class($e)); return false; }
        return true;
    }

    /** Offene Kanäle der Anlage (Name, Kontext, Zustand, Dauer); leer, wenn sie nicht läuft oder nicht antwortet. */
    public static function kanaele(): array {
        try { $d = self::python('kanaele', null); } catch (\RuntimeException) { return []; }
        return array_values(array_filter((array)($d['kanaele'] ?? []), 'is_array'));
    }

    /** Jedes Telefon bekommt einen eigenen Admin-Zugang (Webmenü-Passwort und Admin-PIN am Gerät), verschlüsselt gespeichert. */
    public static function adminErgaenzen(array $cfg, \PraxisherzModul $k): array {
        foreach ($cfg['nebenstellen'] ?? [] as $i => $n) {
            if ((string)($n['admin'] ?? '') !== '') continue;
            $pin = '';
            for ($j = 0; $j < 8; $j++) $pin .= (string)random_int(0, 9);
            $cfg['nebenstellen'][$i]['admin'] = $k->verschluesseln(substr(self::neuesPasswort(), 0, 20) . ':' . $pin, 'telefon-admin');
        }
        return $cfg;
    }

    /** Admin-Zugang eines Telefons im Klartext: ['passwort' => …, 'pin' => …] (nur für die Anzeige „Zugang“). */
    public static function nebenstelleAdmin(array $cfg, string $nr, \PraxisherzModul $k): array {
        foreach ($cfg['nebenstellen'] as $n) {
            if ($n['nummer'] !== $nr) continue;
            $teile = explode(':', self::offen((string)($n['admin'] ?? ''), $k, 'telefon-admin'), 2);
            return ['passwort' => $teile[0], 'pin' => $teile[1] ?? ''];
        }
        throw new \InvalidArgumentException('Dieses Telefon gibt es nicht.');
    }

    /** Letzter Abruf der Einstellungen je MAC-Adresse (schreibt lib/prov-dienst): Zeit, Adresse, Modell, Firmware. */
    public static function provStand(): array {
        static $merk = null;
        if ($merk !== null) return $merk;
        $out = [];
        // unter „#Nummer“: was das angemeldete Telefon selbst nennt (aktueller als der letzte Abruf; „eigene“ = seine Adresse im eigenen Netz)
        foreach (self::telefonDetails() as $nr => $x) $out['#' . $nr] = ['zeit' => 0, 'ip' => '', 'modell' => $x['modell'], 'firmware' => $x['firmware'], 'eigene' => $x['eigene']];
        foreach (glob(self::$data . '/prov-stand/*.json') ?: [] as $f) {
            if (!preg_match('/\/([0-9a-f]{12})\.json$/D', $f, $m) || is_link($f)) continue;
            $d = json_decode((string)@file_get_contents($f, false, null, 0, 4096), true);
            if (is_array($d)) $out[$m[1]] = ['zeit' => (int)($d['zeit'] ?? 0), 'ip' => (string)($d['ip'] ?? ''), 'modell' => (string)($d['modell'] ?? ''), 'firmware' => (string)($d['firmware'] ?? ''),
                'pruef' => (string)($d['pruef'] ?? ''), 'abgewiesen' => is_array($d['abgewiesen'] ?? null) ? ['zeit' => (int)($d['abgewiesen']['zeit'] ?? 0), 'ip' => (string)($d['abgewiesen']['ip'] ?? '')] : null];
        }
        return $merk = $out;
    }

    /** So lange gilt „Einrichten erlauben“ (Minuten). Außerhalb gibt lib/prov-dienst die Einstellungen eines Telefons (mit Passwort) nicht heraus. */
    public const PROV_MINUTEN = 30;

    /** Offene Erlaubnisse: 'alle' oder MAC-Adresse => gilt bis (Unix-Zeit). Liest auch lib/prov-dienst (<daten>/prov-fenster.json). */
    public static function provFenster(): array {
        $d = json_decode((string)@file_get_contents(self::$data . '/prov-fenster.json', false, null, 0, 65536), true);
        $jetzt = time();
        return is_array($d) ? array_filter($d, static fn($bis) => is_int($bis) && $bis > $jetzt && $bis <= $jetzt + 3600) : [];
    }

    /** Restzeit der Erlaubnis in Minuten für ein Telefon ('' = nur „alle“); 0 = nicht erlaubt. */
    public static function provRest(string $mac = ''): int {
        $f = self::provFenster();
        $bis = max((int)($f['alle'] ?? 0), $mac !== '' ? (int)($f[$mac] ?? 0) : 0);
        return $bis > 0 ? (int)ceil(($bis - time()) / 60) : 0;
    }

    /** Einrichten erlauben: $macs = MAC-Adressen oder ['alle']. */
    public static function provErlauben(array $macs): void {
        $macs = array_values(array_filter($macs, static fn($m) => $m === 'alle' || preg_match('/^[0-9a-f]{12}$/D', (string)$m)));
        if (!$macs) return;
        self::gesperrt('provfenster', static function () use ($macs): void {
            $f = array_fill_keys($macs, time() + self::PROV_MINUTEN * 60) + self::provFenster();
            self::atomar(self::$data . '/prov-fenster.json', json_encode($f) . "\n");
        });
    }

    /** Alle Erlaubnisse sofort beenden. */
    public static function provSchliessen(): void {
        self::gesperrt('provfenster', static fn() => @unlink(self::$data . '/prov-fenster.json'));
    }

    /** „Einrichten erlauben“ für eine Nebenstelle oder 'alle' (nur Admins); liefert die Meldung. */
    public static function provErlaubenFuer(array $cfg, string $nummer): string {
        if (!($cfg['provisionierung']['aktiv'] ?? false)) throw new \InvalidArgumentException('Das automatische Einrichten ist ausgeschaltet. Bitte zuerst unter „Automatisch einrichten“ einschalten.');
        $macs = $nummer === 'alle' ? ['alle'] : self::macsZu($cfg, [$nummer]);
        if (!$macs) throw new \InvalidArgumentException('Bei diesem Telefon ist keine MAC-Adresse eingetragen.');
        self::provErlauben($macs);
        return ($nummer === 'alle' ? 'Alle Telefone dürfen' : 'Telefon ' . $nummer . ' darf') . ' sich jetzt ' . self::PROV_MINUTEN . ' Minuten lang einrichten. Bitte das Telefon jetzt neu starten: Stecker ziehen und wieder einstecken.';
    }

    /** MAC-Adressen der genannten Nebenstellen. */
    private static function macsZu(array $cfg, array $nummern): array {
        $out = [];
        foreach ($cfg['nebenstellen'] as $n) if (($n['mac'] ?? '') !== '' && in_array((string)$n['nummer'], $nummern, true)) $out[] = (string)$n['mac'];
        return $out;
    }

    /** Nach dem Speichern: Was braucht jetzt das Einrichten? Neue MAC-Adresse oder neues Passwort = dieses Telefon; eingeschaltet oder neuer Schlüssel = alle.
     *  Andere Änderungen (Tasten, Töne, Name) holt ein eingerichtetes Telefon von seiner bekannten Adresse auch ohne Erlaubnis einmal ab. */
    public static function provNachAenderung(array $alt, array $neu): bool {
        $pa = $alt['provisionierung'] ?? [];
        $pn = $neu['provisionierung'] ?? [];
        if (!($pn['aktiv'] ?? false)) return false;
        if (!($pa['aktiv'] ?? false) || ($pa['schluessel'] ?? '') !== ($pn['schluessel'] ?? '')) { self::provErlauben(['alle']); return true; }
        $vorher = [];
        foreach ($alt['nebenstellen'] ?? [] as $n) $vorher[(string)$n['nummer']] = [(string)($n['mac'] ?? ''), (string)($n['passwort'] ?? '')];
        $macs = [];
        foreach ($neu['nebenstellen'] ?? [] as $n) {
            if (($n['mac'] ?? '') !== '' && ($vorher[(string)$n['nummer']] ?? null) !== [(string)$n['mac'], (string)($n['passwort'] ?? '')]) $macs[] = (string)$n['mac'];
        }
        self::provErlauben($macs);
        return (bool)$macs;
    }

    /** Wartet auf dem Server eine neuere Fassung der Einstellungen, als dieses Telefon zuletzt geholt hat? (Prüfwert wie in lib/prov-dienst) */
    public static function provAusstehend(array $cfg, string $mac): bool {
        $s = self::provStand()[$mac] ?? null;
        $datei = self::$data . '/prov/' . ($cfg['provisionierung']['schluessel'] ?? '-') . '/' . $mac . '.xml';
        return $s !== null && $s['zeit'] > 0 && $s['pruef'] !== '' && ($cfg['provisionierung']['aktiv'] ?? false) && is_file($datei) && hash_file('sha256', $datei) !== $s['pruef'];
    }

    /** Hat ein Telefon in der letzten Stunde vergeblich nach seinen Einstellungen gefragt? ['zeit' => …, 'ip' => …] oder null. */
    public static function provAbgewiesen(string $mac): ?array {
        $a = self::provStand()[$mac]['abgewiesen'] ?? null;
        return $a !== null && $a['zeit'] > time() - 3600 ? $a : null;
    }

    /** Telefone neu einrichten lassen (Snom: Einstellungen neu holen und neu starten); $nummer = Nebenstelle oder 'alle'. Liefert die Meldung. */
    public static function telefoneNeu(array $cfg, string $nummer, bool $neustart = true): string {
        $alle = array_map(fn($n) => (string)$n['nummer'], $cfg['nebenstellen']);
        $ziele = $nummer === 'alle' ? $alle : (in_array($nummer, $alle, true) ? [$nummer] : []);
        // „modell:D735“: alle Telefone dieses Modells (Knopf an der Firmware)
        if (preg_match('/^modell:([A-Z][A-Z0-9]{1,9})$/D', $nummer, $mm)) $ziele = array_values(array_map(fn($n) => (string)$n['nummer'], array_filter($cfg['nebenstellen'], fn($n) => self::modellVon($n, self::provStand()) === $mm[1] && ($n['mac'] ?? '') !== '')));
        if (!$ziele) throw new \InvalidArgumentException('Telefon unbekannt.');
        // Der Knopf ist die Erlaubnis: diese Telefone dürfen ihre Einstellungen jetzt holen
        if ($cfg['provisionierung']['aktiv'] ?? false) self::provErlauben(self::macsZu($cfg, $ziele));
        $d = self::python('telefone-neu', ['nummern' => $ziele, 'neustart' => $neustart]);
        if (!($d['ok'] ?? false)) throw new \RuntimeException((string)($d['fehler'] ?? 'Die Telefonanlage hat nicht geantwortet.'));
        $teile = [];
        if ($d['neu'] ?? []) $teile[] = (count($d['neu']) === 1 ? 'Telefon ' . $d['neu'][0] . ' holt' : 'Telefone ' . implode(', ', $d['neu']) . ' holen') . ' die Einstellungen neu' . ($neustart ? ' und startet neu (etwa eine Minute).' : ' (ohne Neustart).');
        if ($d['gespraech'] ?? []) $teile[] = 'Im Gespräch, darum ausgelassen: ' . implode(', ', $d['gespraech']) . '.';
        if ($d['abgemeldet'] ?? []) $teile[] = 'Nicht angemeldet, darum nicht erreichbar: ' . implode(', ', $d['abgemeldet']) . ' (dort in den nächsten ' . self::PROV_MINUTEN . ' Minuten den Stecker ziehen und wieder einstecken).';
        return implode(' ', $teile);
    }

    /** Alle offenen Kanäle auflegen (hängengebliebene Gespräche). Liefert die Meldung für die Seite. */
    public static function kanaeleBeenden(): string {
        $d = self::python('kanaele-beenden', null);
        if (!($d['ok'] ?? false)) throw new \RuntimeException((string)($d['fehler'] ?? 'Die Telefonanlage hat nicht geantwortet.'));
        $n = (int)($d['beendet'] ?? 0);
        return $n === 0 ? 'Es waren keine Gespräche offen.' : ($n === 1 ? '1 offener Kanal wurde beendet.' : $n . ' offene Kanäle wurden beendet.');
    }

    /** Eine Leitung neu beim Anbieter anmelden (Knopf „Neu verbinden“). Liefert die Meldung für die Seite; steht sie danach nicht, eine Ausnahme mit dem Grund. */
    public static function leitungVerbinden(array $cfg, string $id): string {
        $l = array_values(array_filter($cfg['leitungen'], static fn($x) => $x['id'] === $id))[0] ?? throw new \InvalidArgumentException('Leitung unbekannt.');
        $name = 'Leitung „' . ($l['name'] ?: $l['id']) . '“: ';
        // Ein zweiter Klick oder ein zweiter PC meldet nicht noch einmal ab
        $sperre = @fopen(self::fluechtig() . '/leitung-verbinden.sperre', 'c');
        if ($sperre !== false && !flock($sperre, LOCK_EX | LOCK_NB)) { fclose($sperre); return $name . 'Wird gerade schon neu verbunden. Bitte die Seite gleich neu laden.'; }
        try { $d = self::python('leitung-verbinden', ['id' => $id]); } finally { if ($sperre !== false) fclose($sperre); }
        if (!($d['ok'] ?? false)) throw new \RuntimeException((string)($d['fehler'] ?? 'Die Telefonanlage hat nicht geantwortet.'));
        if ($d['angemeldet'] ?? false) return $name . 'Neu verbunden und beim Anbieter angemeldet.';
        if ($d['neustart'] ?? false) return $name . 'Die alte Verbindung hängt. Die Anlage startet neu, sobald kein Gespräch mehr läuft; danach meldet sich die Leitung wieder an.';
        throw new \RuntimeException($name . self::anmeldeText((string)($d['grund'] ?? '')));
    }

    /** Ein Satz zum Grund einer fehlenden Anmeldung (status()['gruende']): „still“, Antwort des Anbieters oder unbekannt. Abstände: ANMELDEN in lib/anlage.py. */
    public static function anmeldeText(string $grund): string {
        return match (true) {
            $grund === 'still' => 'Der Anbieter antwortet nicht. Praxisherz versucht es etwa jede Minute von selbst. Bitte das Internet prüfen.',
            in_array($grund, ['401', '403', '407'], true) => 'Der Anbieter lehnt die Anmeldung ab. Praxisherz versucht es alle fünf Minuten von selbst. Bitte die Zugangsdaten prüfen.',
            $grund !== '' => 'Der Anbieter meldet einen Fehler (' . $grund . '). Praxisherz versucht es von selbst weiter. Hält es an, bitte beim Anbieter nachfragen.',
            default => 'Beim Anbieter nicht angemeldet. Praxisherz versucht es von selbst weiter. Bitte Internet und Zugangsdaten prüfen.',
        };
    }

    /** So viele Sekunden gilt eine Auskunft der Anlage für alle Seiten und Leisten (jede frische Auskunft startet mehrere Prozesse). */
    public const STATUS_FRIST = 8;
    /** Seiten, die Leitungen und Telefone einzeln zeigen (Zustand, Einstellungen). */
    public const STATUS_GENAU = 2;
    /** Fragt gerade schon ein anderer Aufruf, reicht eine Auskunft bis zu diesem Alter (hängt die Anlage, stauen sich die Aufrufe nicht). */
    public const STATUS_ALT = 45;

    /** Lebenszeichen und Zwischenstände im Arbeitsspeicher; mit einer älteren Basis wie bisher im Datenordner. */
    public static function fluechtig(): string { return method_exists(\PraxisherzModul::class, 'fluechtig') ? \PraxisherzModul::fluechtig(self::$data) : self::$data; }

    private static function statusDatei(): string { return self::fluechtig() . '/status-zwischen.json'; }

    private static function statusGemerkt(int $hoechstens): ?array {
        $d = json_decode((string)@file_get_contents(self::statusDatei()), true);
        if (!is_array($d) || !is_array($d['status'] ?? null) || !is_bool($d['status']['laeuft'] ?? null)) return null;
        $alter = time() - (int)($d['zeit'] ?? 0);
        return $alter >= 0 && $alter <= $hoechstens ? $d['status'] : null;
    }

    /** Gemerkten Zustand und Live-Stand verwerfen (nach jeder Änderung an der Anlage): die nächste Seite fragt frisch. */
    public static function statusVergessen(): void { @unlink(self::statusDatei()); Anrufe::standVergessen(); }

    /**
     * Zustand der Anlage (läuft, Leitungen, Telefone, Gespräche, Wartende). Höchstens $frist Sekunden alt; 0 = frisch fragen.
     * Der Zwischenstand liegt im Arbeitsspeicher (fluechtig(), 0600) und enthält nur Kennungen der Leitungen, Nummern der Nebenstellen und Zahlen.
     */
    public static function status(int $frist = self::STATUS_FRIST): array {
        if ($frist > 0 && ($s = self::statusGemerkt($frist)) !== null) return $s;
        $sperre = $frist > 0 ? @fopen(self::statusDatei() . '.sperre', 'c') : false;
        if ($sperre !== false && !flock($sperre, LOCK_EX | LOCK_NB)) {
            // Ein anderer Aufruf fragt gerade: dessen Vorgänger-Auskunft nehmen, sonst auf sein Ergebnis warten.
            $s = self::statusGemerkt(self::STATUS_ALT);
            if ($s === null) { flock($sperre, LOCK_EX); $s = self::statusGemerkt($frist); }
            if ($s !== null) { fclose($sperre); return $s; }
        }
        try {
            try { $s = self::python('status', null); } catch (\RuntimeException) { $s = ['laeuft' => false]; }
            if (!is_bool($s['laeuft'] ?? null)) $s = ['laeuft' => false];
            try { self::atomar(self::statusDatei(), (string)json_encode(['zeit' => time(), 'status' => $s]), 0600); } catch (\RuntimeException) {}
        } finally {
            if ($sperre !== false) fclose($sperre);
        }
        return $s;
    }

    /** Wie eine frische Auskunft nach der Antwort eingeholt wird (Tests setzen einen eigenen Weg); null = nur unter php-fpm. */
    public static ?\Closure $nachher = null;

    /**
     * Zustand für Seiten, die davon nur eine Marke zeigen: Die letzte Auskunft (höchstens STATUS_ALT alt) gilt sofort; ist sie älter als STATUS_FRIST,
     * fragt dieser Aufruf erst nach seiner Antwort frisch, die nächste Seite hat dann den neuen Stand. Ohne brauchbare Auskunft wie status().
     */
    public static function statusGleich(): array {
        if (($s = self::statusGemerkt(self::STATUS_FRIST)) !== null) return $s;
        $nachher = self::$nachher ?? (PHP_SAPI === 'fpm-fcgi' && function_exists('fastcgi_finish_request')
            ? static function (\Closure $f): void { register_shutdown_function(static function () use ($f): void { fastcgi_finish_request(); $f(); }); } : null);
        if ($nachher === null || ($s = self::statusGemerkt(self::STATUS_ALT)) === null) return self::status();
        $nachher(static fn() => self::status());
        return $s;
    }

    /** Datei in einem Schritt ersetzen (tmp + rename im selben Ordner). Ohne $modus bleiben die Rechte der vorhandenen Datei (sonst 0600). */
    public static function atomar(string $ziel, string $inhalt, ?int $modus = null): void {
        $modus ??= is_file($ziel) ? (fileperms($ziel) & 0777) : 0600;
        $tmp = dirname($ziel) . '/.' . basename($ziel) . '.neu.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt) || !chmod($tmp, $modus) || !rename($tmp, $ziel)) {
            @unlink($tmp);
            throw new \RuntimeException('Datei ließ sich nicht schreiben.');
        }
    }

    /** @var array<string, array{0: resource, 1: int}> offene Sperren dieses Aufrufs (verschachtelt erlaubt) */
    private static array $sperren = [];

    /**
     * Lesen – ändern – schreiben unter einer Sperre (flock auf <daten>/<name>.sperre): Zwei gleichzeitige Aufrufe arbeiten nacheinander,
     * sonst überschriebe der zweite die Änderung des ersten. Im selben Aufruf darf die Sperre verschachtelt genommen werden.
     */
    public static function gesperrt(string $name, callable $tun): mixed {
        if (!preg_match('/^[a-z]{1,20}$/D', $name)) throw new \InvalidArgumentException('Unbekannte Sperre.');
        if (!isset(self::$sperren[$name])) {
            $f = @fopen(self::$data . '/' . $name . '.sperre', 'c');
            if ($f === false || !flock($f, LOCK_EX)) throw new \RuntimeException('Die Daten sind gerade gesperrt. Bitte noch einmal versuchen.');
            self::$sperren[$name] = [$f, 0];
        }
        self::$sperren[$name][1]++;
        try {
            return $tun();
        } finally {
            if (--self::$sperren[$name][1] === 0) { flock(self::$sperren[$name][0], LOCK_UN); fclose(self::$sperren[$name][0]); unset(self::$sperren[$name]); }
        }
    }

    /** Passwörter für den Generator entschlüsseln und den Praxisnamen der Basis mitgeben. */
    public static function klartext(array $cfg, \PraxisherzModul $k): array {
        foreach ($cfg['leitungen'] ?? [] as $i => $l) $cfg['leitungen'][$i]['passwort'] = self::offen((string)($l['passwort'] ?? ''), $k, 'leitung');
        foreach ($cfg['nebenstellen'] ?? [] as $i => $n) {
            $cfg['nebenstellen'][$i]['passwort'] = self::offen((string)($n['passwort'] ?? ''), $k, 'nebenstelle');
            $cfg['nebenstellen'][$i]['admin'] = self::offen((string)($n['admin'] ?? ''), $k, 'telefon-admin');
        }
        if (isset($cfg['kienzlefon']['google']['schluessel'])) $cfg['kienzlefon']['google']['schluessel'] = self::offen((string)$cfg['kienzlefon']['google']['schluessel'], $k, 'google');
        $name = preg_replace('/[^\p{L}\p{N} .&\/-]/u', '', $k->praxis()['name']) ?? '';
        $cfg['praxis'] = mb_substr(trim($name), 0, 60);
        return $cfg;
    }

    private static function offen(string $wert, \PraxisherzModul $k, string $zweck): string {
        if ($wert === '') return '';
        return str_starts_with($wert, 'v1:') ? $k->entschluesseln($wert, $zweck) : $wert;
    }

    /** Wählbare Codecs einer Leitung (gleich CODECS in lib/anlage.py). */
    public const CODECS = ['g722', 'alaw', 'ulaw'];
    public const CODEC_NAMEN = ['g722' => 'G.722 (HD-Sprache, nur wenn der Anbieter es kann)', 'alaw' => 'G.711 a-law (alaw)', 'ulaw' => 'G.711 µ-law (ulaw)'];

    // ---- Änderungen aus den Formularen ------------------------------------------------------------------------
    public static function leitungSpeichern(array $cfg, array $p, \PraxisherzModul $k): array {
        $id = (string)($p['id'] ?? '');
        $alt = null;
        foreach ($cfg['leitungen'] as $i => $l) if ($l['id'] === $id) $alt = $i;
        if ($id === '' || $alt === null) {
            if (count($cfg['leitungen']) >= 10) throw new \InvalidArgumentException('Höchstens 10 Leitungen.');
            $id = 'l' . bin2hex(random_bytes(3));
        }
        $anbieter = (string)($p['anbieter'] ?? '');
        if (!isset(self::ANBIETER[$anbieter])) throw new \InvalidArgumentException('Bitte einen Anbieter wählen.');
        $pw = (string)($p['passwort'] ?? '');
        if ($pw === '' && $alt === null) throw new \InvalidArgumentException('Bitte das SIP-Passwort der Leitung eingeben.');
        $neu = ['id' => $id, 'anbieter' => $anbieter];
        foreach (['name', 'benutzer', 'domain', 'nummer', 'proxy', 'identify', 'client_uri', 'from_user'] as $f) $neu[$f] = trim((string)($p[$f] ?? ''));
        $neu['ablauf'] = (int)($p['ablauf'] ?? 0) ?: null;
        // Codecs in der Reihenfolge des Vorrangs (codec1…3); leer = Vorgabe des Anbieters. Geprüft in lib/anlage.py (_codecs).
        $neu['codecs'] = implode(',', array_values(array_unique(array_filter(array_map(static fn($i) => (string)($p['codec' . $i] ?? ''), [1, 2, 3]),
            static fn($c) => in_array($c, self::CODECS, true)))));
        $neu['passwort'] = $pw !== '' ? $k->verschluesseln($pw, 'leitung') : (string)$cfg['leitungen'][$alt]['passwort'];
        if ($alt === null) $cfg['leitungen'][] = $neu; else $cfg['leitungen'][$alt] = $neu;
        return $cfg;
    }

    public static function leitungLoeschen(array $cfg, string $id): array {
        foreach (['fax' => ['leitung'], 'telefon' => ['leitung_ein', 'leitung_aus'], 'ueberlauf' => ['leitung']] as $zweck => $felder) {
            foreach ($felder as $f) if (($cfg[$zweck][$f] ?? '') === $id) throw new \InvalidArgumentException('Die Leitung wird noch verwendet. Erst unter „Anrufe von außen“, „Anrufe nach außen“ bzw. „Fax-Leitung“ eine andere wählen.');
        }
        foreach ((array)($cfg['durchwahlen'] ?? []) as $d) if (($d['leitung'] ?? '') === $id) throw new \InvalidArgumentException('Die Leitung wird noch für eine Direktdurchwahl verwendet. Bitte diese zuerst entfernen.');
        $cfg['leitungen'] = array_values(array_filter($cfg['leitungen'], fn($l) => $l['id'] !== $id));
        return $cfg;
    }

    /** Rufnummern speichern. Das Feld „teil“ (ein | aus | fax) nennt den Bereich des Formulars; die anderen Bereiche bleiben dann, wie sie sind. */
    public static function zweckeSpeichern(array $cfg, array $p): array {
        $alt = $cfg;
        $teil = (string)($p['teil'] ?? '');
        $cfg['fax'] = ['leitung' => (string)($p['fax_leitung'] ?? ''), 'nummer' => trim((string)($p['fax_nummer'] ?? '')),
            'kennung' => trim((string)($p['fax_kennung'] ?? '')), 'name' => trim((string)($p['fax_name'] ?? '')), 't38' => !empty($p['fax_t38'])];
        $cfg['telefon'] = ['leitung_ein' => (string)($p['tel_leitung_ein'] ?? ''), 'nummer_ein' => trim((string)($p['tel_nummer_ein'] ?? '')),
            'leitung_aus' => (string)($p['tel_leitung_aus'] ?? ''), 'kennung_aus' => trim((string)($p['tel_kennung_aus'] ?? '')),
            'aus_zaehlt' => !empty($p['tel_aus_zaehlt']), 'ausland' => !empty($p['tel_ausland']), 'sonderrufnummern' => !empty($p['tel_sonder'])];
        $cfg['ueberlauf'] = ['leitung' => (string)($p['ueb_leitung'] ?? ''), 'nummer' => trim((string)($p['ueb_nummer'] ?? ''))];
        // Direktdurchwahlen (Wunsch des Nutzers 21.12.2026): Zeilen ohne Leitung entfallen; geprüft wird in lib/anlage.py.
        $cfg['durchwahlen'] = [];
        foreach ((array)($p['dw_leitung'] ?? []) as $i => $l) {
            if (!is_string($l) || $l === '') continue;
            $cfg['durchwahlen'][] = ['leitung' => $l, 'nummer' => trim((string)(((array)($p['dw_nummer'] ?? []))[$i] ?? '')), 'ziel' => (string)(((array)($p['dw_ziel'] ?? []))[$i] ?? '')];
        }
        if (count($cfg['durchwahlen']) > self::DURCHWAHL_MAX) throw new \InvalidArgumentException('Höchstens ' . self::DURCHWAHL_MAX . ' Direktdurchwahlen.');
        $eingehend = ['leitung_ein' => 1, 'nummer_ein' => 1];
        if ($teil === 'ein') {
            $cfg['fax'] = $alt['fax'];
            $cfg['telefon'] = array_intersect_key($cfg['telefon'], $eingehend) + $alt['telefon'];
        } elseif ($teil === 'aus' || $teil === 'fax') {
            $cfg['telefon'] = $teil === 'aus' ? array_diff_key($cfg['telefon'], $eingehend) + $alt['telefon'] : $alt['telefon'];
            if ($teil === 'aus') $cfg['fax'] = $alt['fax'];
            $cfg['ueberlauf'] = $alt['ueberlauf'];
            $cfg['durchwahlen'] = $alt['durchwahlen'] ?? [];
        }
        return $cfg;
    }

    /** Gleich DURCHWAHL_MAX in lib/anlage.py. */
    public const DURCHWAHL_MAX = 10;

    /** Direktdurchwahl, die an einem Telefon hängt (Löschen sperren). */
    public static function durchwahlZu(array $cfg, string $nr): bool {
        foreach ((array)($cfg['durchwahlen'] ?? []) as $d) if ((string)($d['ziel'] ?? '') === $nr) return true;
        return false;
    }

    public static function kanaeleSpeichern(array $cfg, array $p): array {
        foreach (['gesamt', 'telefon', 'fax', 'ueberlauf'] as $f) $cfg['kanaele'][$f] = (int)($p['k_' . $f] ?? 0) ?: null;
        $cfg['warteschlange']['max_wartend'] = (int)($p['max_wartend'] ?? 0) ?: null;
        $cfg['warteschlange']['rufversuch'] = (int)($p['rufversuch'] ?? 0) ?: null;
        return $cfg;
    }

    /** Rückruf aus der Warteschlange: Ansagen (gleich mit TEXTE in lib/kzf_rueckruf.py) und Grenzen in Minuten. */
    public const RUECKRUF_TEXTE = [
        'angebot' => ['Angebot', 'Möchten Sie nicht länger warten? Drücken Sie die {taste}, dann rufen wir Sie zurück. Sonst bleiben Sie einfach dran, Ihr Platz bleibt erhalten.'],
        'zusage' => ['Nach dem Tastendruck', 'Wir rufen Sie zurück unter der Nummer, von der Sie anrufen. Auf Wiederhören.'],
    ];
    public const RUECKRUF_MINUTEN = [1, 15];

    /** @return array{an:bool, minuten:int, texte:array<string,string>} Vorgabe aus; texte nur, was von der Vorlage abweicht */
    public static function rueckruf(array $cfg): array {
        $r = (array)($cfg['warteschlange']['rueckruf'] ?? []);
        return ['an' => ($r['an'] ?? false) === true, 'minuten' => (int)($r['minuten'] ?? 0) ?: 2, 'texte' => array_filter((array)($r['texte'] ?? []), 'is_string')];
    }

    public static function rueckrufSpeichern(array $cfg, array $p): array {
        $min = is_string($p['minuten'] ?? null) && preg_match('/^\d{1,2}$/D', trim($p['minuten'])) ? (int)trim($p['minuten']) : 0;
        if ($min < self::RUECKRUF_MINUTEN[0] || $min > self::RUECKRUF_MINUTEN[1]) throw new \InvalidArgumentException('Bitte 1 bis 15 Minuten angeben.');
        $texte = [];
        foreach (self::RUECKRUF_TEXTE as $name => [$titel, $vorlage]) {
            $t = trim((string)preg_replace('/\s+/u', ' ', is_string($p['text'][$name] ?? null) ? $p['text'][$name] : ''));
            if (mb_strlen($t) > 300) throw new \InvalidArgumentException('„' . $titel . '“: höchstens 300 Zeichen.');
            if ($t !== '' && $name === 'angebot' && !str_contains($t, '{taste}')) throw new \InvalidArgumentException('Im Angebot muss {taste} stehen: Dort sagt die Ansage die Ziffer.');
            if ($t !== '' && $t !== $vorlage) $texte[$name] = $t;
        }
        $cfg['warteschlange']['rueckruf'] = ['an' => ($p['an'] ?? '') === '1', 'minuten' => $min, 'texte' => $texte];
        return $cfg;
    }

    /** Sind beide Ansagen des Rückrufs erzeugt? Ohne sie bietet die Anlage nichts an. */
    public static function rueckrufBereit(): bool {
        return is_file(self::$data . '/kienzlefon/rueckruf/de_kienzlefon_rr/angebot.ulaw') && is_file(self::$data . '/kienzlefon/rueckruf/zusage.ulaw');
    }

    public const SPRACHAUSGABE = ['piper' => 'Piper (lokal, Standard)', 'google' => 'Google (nur feste Praxistexte, Schlüssel nötig)', 'kokoro' => 'Kokoro-Thorsten (lokal, großer Download)'];

    /** Sprachmenü (Kienzlefon) ein/aus und Sprachausgabe der Ansagen. */
    public static function sprachmenueSpeichern(array $cfg, array $p, \PraxisherzModul $k): array {
        $tts = (string)($p['tts'] ?? 'piper');
        if (!isset(self::SPRACHAUSGABE[$tts])) throw new \InvalidArgumentException('Bitte eine Sprachausgabe wählen.');
        $alt = (array)($cfg['kienzlefon']['google'] ?? []);
        $schluessel = trim((string)($p['google_schluessel'] ?? ''));
        $google = ['schluessel' => $schluessel !== '' ? $k->verschluesseln($schluessel, 'google') : (string)($alt['schluessel'] ?? ''),
            'stimme' => trim((string)($p['google_stimme'] ?? '')) ?: (string)($alt['stimme'] ?? ''), 'tempo' => trim((string)($p['google_tempo'] ?? '')) ?: ($alt['tempo'] ?? '')];
        if (!empty($p['google_entfernen'])) $google['schluessel'] = '';
        $cfg['kienzlefon'] = ['aktiv' => !empty($p['aktiv']), 'tts' => $tts, 'google' => $google, 'rufgruppen' => !empty($p['aktiv']) && !empty($p['rufgruppen'])] + $cfg['kienzlefon'];
        return $cfg;
    }

    // ---- Seite „Rufgruppen“: wer bei Taste 1 (Normal) bzw. 9 (ROT) klingelt; Steuerungsdienst von Kienzlefon -------
    public static function rufgruppenLesen(): array {
        $r = self::python('rufgruppen-lesen', null);
        if (($r['ok'] ?? false) !== true) throw new \RuntimeException((string)($r['fehler'] ?? 'Die Rufgruppen ließen sich nicht lesen.'));
        return $r;
    }

    /** Ein Telefon jetzt an- oder abmelden; $merken = die Wahl bleibt nach einem Neustart der Anlage (Klick auf der Seite Rufgruppen), sonst bis dahin. */
    public static function rufgruppeSchalten(array $p, bool $merken = false): string {
        $gruppe = (string)($p['gruppe'] ?? '');
        $nummer = (string)($p['nummer'] ?? '');
        if (!in_array($gruppe, ['normal', 'specialist'], true) || !preg_match('/^[0-9]{2,8}$/D', $nummer)) throw new \InvalidArgumentException('Ungültige Angaben.');
        $an = ($p['an'] ?? '') === '1';
        $r = self::python('rufgruppen-schalten', ['gruppe' => $gruppe, 'nummer' => $nummer, 'an' => $an, 'revision' => mb_substr((string)($p['revision'] ?? ''), 0, 120), 'merken' => $merken]);
        if (($r['ok'] ?? false) !== true) throw new \InvalidArgumentException((string)($r['fehler'] ?? 'Die Anlage hat nicht geantwortet.'));
        return 'Telefon ' . $nummer . ($an ? ' klingelt jetzt' : ' klingelt jetzt nicht mehr') . ' in „' . ($gruppe === 'normal' ? 'Normal' : 'ROT') . '“'
            . (($r['gemerkt'] ?? false) === true ? ' – auch nach einem Neustart der Anlage.' : ' (bis zum nächsten Neustart der Anlage).');
    }

    /** Ein Telefon für eine Rufgruppe zulassen (nur Admins, Klick auf das graue Telefon): danach lässt es sich an- und abmelden; Standards bleiben. */
    public static function rufgruppeZulassen(array $p): string {
        $gruppe = (string)($p['gruppe'] ?? '');
        $nummer = (string)($p['nummer'] ?? '');
        if (!in_array($gruppe, ['normal', 'specialist'], true) || !preg_match('/^[0-9]{2,8}$/D', $nummer)) throw new \InvalidArgumentException('Ungültige Angaben.');
        $r = self::python('rufgruppen-speichern', ['stand' => mb_substr((string)($p['stand'] ?? ''), 0, 64), 'telefone' => [$nummer => [$gruppe => ['zugelassen' => true]]]]);
        if (($r['ok'] ?? false) !== true) throw new \InvalidArgumentException((string)($r['fehler'] ?? 'Die Angaben sind ungültig.'));
        return 'Telefon ' . $nummer . ' ist jetzt für „' . ($gruppe === 'normal' ? 'Normal' : 'ROT') . '“ zugelassen. Ein Klick auf das Telefon meldet es an.';
    }

    // ---- Klingeln in „Normal“: gleichzeitig oder nacheinander (Wunsch des Nutzers 14.12.2026; Prüfung und Umsetzung in lib/anlage.py) ----
    public const KLINGELN_SEKUNDEN = [5, 120];    // gleich KLINGELN_SEKUNDEN in lib/anlage.py
    public const KLINGELN_VORGABE = 20;

    /** Einstellung mit vollständiger Reihe: gespeicherte Reihenfolge zuerst, neue Telefone der Warteschlange hinten. art '' = noch nie gespeichert (Rufstufen). */
    public static function klingeln(array $cfg): array {
        $k = (array)($cfg['kienzlefon']['klingeln'] ?? []);
        $telefone = array_map('strval', array_column(array_filter($cfg['nebenstellen'] ?? [], fn($n) => !empty($n['warteschlange'])), 'nummer'));
        $reihe = [];
        foreach ((array)($k['reihe'] ?? []) as $e) {
            $nr = (string)($e['nummer'] ?? '');
            if (in_array($nr, $telefone, true) && !isset($reihe[$nr])) $reihe[$nr] = ['nummer' => $nr, 'sekunden' => (int)($e['sekunden'] ?? self::KLINGELN_VORGABE)];
        }
        foreach ($telefone as $nr) $reihe[$nr] ??= ['nummer' => $nr, 'sekunden' => self::KLINGELN_VORGABE];
        $art = in_array($k['art'] ?? '', ['gleichzeitig', 'nacheinander'], true) ? $k['art'] : '';
        return ['art' => $art, 'reihe' => array_values($reihe), 'weiter' => !empty($k['weiter'])];
    }

    /** Formular der Seite Rufgruppen: art, nummer[] und sekunden[] in der Reihenfolge der Liste, weiter. */
    public static function klingelnSpeichern(array $cfg, array $p): array {
        $art = (string)($p['art'] ?? '');
        if (!in_array($art, ['gleichzeitig', 'nacheinander'], true)) throw new \InvalidArgumentException('Bitte „gleichzeitig“ oder „nacheinander“ wählen.');
        if (!($cfg['kienzlefon']['rufgruppen'] ?? false)) throw new \InvalidArgumentException('Die Rufgruppen sind ausgeschaltet.');
        $nummern = array_values((array)($p['nummer'] ?? []));
        $sekunden = array_values((array)($p['sekunden'] ?? []));
        $reihe = [];
        foreach ($nummern as $i => $nr) {
            if (!is_string($nr) || !preg_match('/^[0-9]{2,8}$/D', $nr)) continue;
            $s = trim((string)($sekunden[$i] ?? ''));
            if (!preg_match('/^[0-9]{1,3}$/D', $s) || (int)$s < self::KLINGELN_SEKUNDEN[0] || (int)$s > self::KLINGELN_SEKUNDEN[1])
                throw new \InvalidArgumentException('Telefon ' . $nr . ': ' . self::KLINGELN_SEKUNDEN[0] . ' bis ' . self::KLINGELN_SEKUNDEN[1] . ' Sekunden.');
            $reihe[] = ['nummer' => $nr, 'sekunden' => (int)$s];
        }
        $cfg['kienzlefon']['klingeln'] = ['art' => $art, 'reihe' => $reihe, 'weiter' => !empty($p['weiter'])];
        return $cfg;
    }

    /** Standards (wer nach einem Neustart klingelt) und Rufstufen für Normal speichern. */
    public static function rufgruppenSpeichern(array $p): string {
        $telefone = [];
        foreach ((array)($p['tel'] ?? []) as $nr => $g) {
            if (!is_string($nr) && !is_int($nr) || !preg_match('/^[0-9]{2,8}$/D', (string)$nr) || !is_array($g)) continue;
            $telefone[(string)$nr] = ['normal' => ['standard' => !empty($g['normal']), 'stufe' => max(0, min(1000, (int)($g['stufe'] ?? 0)))],
                'specialist' => ['standard' => !empty($g['specialist'])]];
        }
        $r = self::python('rufgruppen-speichern', ['stand' => mb_substr((string)($p['stand'] ?? ''), 0, 64), 'telefone' => $telefone]);
        if (($r['ok'] ?? false) !== true) throw new \InvalidArgumentException((string)($r['fehler'] ?? 'Die Angaben sind ungültig.'));
        return 'Standards gespeichert. Sie gelten sofort für die Telefone, deren Standard sich geändert hat, und nach jedem Neustart der Anlage.';
    }

    // ---- Seite „Sprachmenü“: Zeiten, Ansagetexte, Menütasten (in kienzlefon.toml, Prüfung durch Kienzlefon) -------
    public const MODI = ['immer' => 'immer', 'offen' => 'nur wenn geöffnet', 'zu' => 'nur wenn geschlossen', 'deaktiviert' => 'nie'];

    public static function sprachmenueLesen(): array {
        $r = self::python('sprachmenue-lesen', null);
        if (($r['ok'] ?? false) !== true) throw new \RuntimeException((string)($r['fehler'] ?? 'Das Sprachmenü ließ sich nicht lesen.'));
        return $r;
    }

    /** Formular der Seite in Angaben für lib/anlage.py umsetzen (nur Zeichenketten, Längen begrenzt; Inhalt prüft Kienzlefon). */
    public static function sprachmenueAuftrag(array $p): array {
        $kurz = static fn($v, int $max) => mb_substr(trim(is_scalar($v) ? (string)$v : ''), 0, $max);
        $job = ['stand' => $kurz($p['stand'] ?? '', 64)];
        foreach ((array)($p['zeit'] ?? []) as $s => $tage) {
            if (!is_string($s) || !preg_match('/^[a-z]{1,30}$/D', $s) || !is_array($tage)) continue;
            foreach ($tage as $tag => $v) if (is_string($tag) && preg_match('/^[a-z]{1,12}$/D', $tag)) $job['zeiten'][$s][$tag] = $kurz($v, 200);
        }
        foreach (['ansage' => ['ansagen', 5000], 'modus' => ['modi', 20], 'taste' => ['tasten', 1]] as $feld => [$ziel, $max]) {
            foreach ((array)($p[$feld] ?? []) as $name => $v) if (is_string($name) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $name)) $job[$ziel][$name] = $kurz($v, $max);
        }
        return $job;
    }

    /** Speichern; danach Anlage neu anwenden (Tasten stehen auch im Wählplan) und Ansagen erzeugen, wenn eine Sprachausgabe bereitsteht. */
    public static function sprachmenueSchreiben(array $p, \PraxisherzModul $k): string {
        $job = self::sprachmenueAuftrag($p);
        // Öffnungs- und Telefonzeiten kommen aus Praxis → Öffnungszeiten der Basis (lib/zeiten-abgleich); hier nicht überschreiben.
        if ($k->verbindung('zeiten') !== null) unset($job['zeiten']['oeffnungszeiten'], $job['zeiten']['telefonzeiten']);
        $r = self::python('sprachmenue-schreiben', $job);
        if (($r['ok'] ?? false) !== true) throw new \InvalidArgumentException((string)($r['fehler'] ?? 'Die Angaben sind ungültig.'));
        if (!($r['geaendert'] ?? false)) return 'Keine Änderung.';
        self::anwenden($k);
        if (!self::ttsBereit()) return 'Gespeichert. Die Ansagen werden erzeugt, sobald eine Stimme eingerichtet ist.';
        try {
            self::auftrag('erzeugen');
            return 'Gespeichert. Die geänderten Ansagen werden jetzt erzeugt.';
        } catch (\InvalidArgumentException) {
            return 'Gespeichert. Ein anderer Auftrag läuft noch; danach bitte „Geänderte Ansagen erzeugen“ wählen.';
        }
    }

    /** Stand des Abgleichs mit Praxis → Öffnungszeiten (lib/zeiten-abgleich), ohne Inhalte. */
    public static function zeitenStand(): ?array {
        $d = json_decode((string)@file_get_contents(self::$data . '/kienzlefon/zeiten-stand.json'), true);
        return is_array($d) ? $d : null;
    }

    /** Pfad einer erzeugten Ansage zum Anhören (WAV aus ansagen-master), sonst null. */
    public static function ansageDatei(string $name): ?string {
        if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $name)) return null;
        $f = self::$data . '/kienzlefon/ansagen-master/' . $name . '.wav';
        return is_file($f) && !is_link($f) ? $f : null;
    }

    // ---- Wartemusik: Johannes Plachetka (im Modul, MIT) oder eigene Datei; umgewandelt von lib/anlage.py ------------
    /** Höchstgröße einer hochgeladenen Datei (PHP der Module: post_max_size 8M). */
    public const WARTEMUSIK_MAX = 7 * 1024 * 1024;

    /** Eingerichtete Musik: ['bereit' => bool, 'quelle' => plachetka|eigene|'', 'dauer' => Sekunden]. */
    public static function wartemusik(): array {
        $dir = self::$data . '/kienzlefon/wartemusik';
        $info = json_decode((string)@file_get_contents("$dir/quelle.json"), true);
        $bereit = is_file("$dir/wartemusik.wav16") && is_file("$dir/wartemusik.g722");
        return ['bereit' => $bereit, 'quelle' => $bereit ? (string)($info['quelle'] ?? '') : '', 'dauer' => (int)($info['dauer'] ?? 0)];
    }

    /** Wahl auf der Seite: klingelzeichen, plachetka, eigene (bereits hochgeladen) oder entfernen. Liefert die Meldung. */
    public static function wartemusikWaehlen(array $cfg, string $wahl, \PraxisherzModul $k): string {
        $stand = self::wartemusik();
        if ($wahl === 'plachetka' && ($stand['quelle'] !== 'plachetka')) {
            $r = self::python('wartemusik', ['quelle' => 'plachetka']);
            if (($r['ok'] ?? false) !== true) throw new \InvalidArgumentException((string)($r['fehler'] ?? 'Die Musik ließ sich nicht einrichten.'));
        } elseif ($wahl === 'eigene' && $stand['quelle'] !== 'eigene') {
            throw new \InvalidArgumentException('Bitte zuerst eine eigene Musikdatei hochladen.');
        } elseif ($wahl === 'entfernen') {
            self::python('wartemusik-entfernen', null);
        } elseif (!in_array($wahl, ['klingelzeichen', 'plachetka', 'eigene'], true)) {
            throw new \InvalidArgumentException('Bitte Klingelzeichen oder Musik wählen.');
        }
        $cfg['kienzlefon']['wartemusik'] = in_array($wahl, ['plachetka', 'eigene'], true) ? 'musik' : 'klingelzeichen';
        $r = self::speichern($cfg, $k);
        return match ($wahl) { 'klingelzeichen' => 'Anrufer in der Warteschlange hören wieder das Klingelzeichen.', 'entfernen' => 'Wartemusik gelöscht; es klingelt wieder.',
            default => 'Wartemusik eingeschaltet.' } . (!($r['laeuft'] ?? false) ? ' Hinweis: Die Telefonanlage läuft gerade nicht.' : '');
    }

    /** Eigene Musikdatei (roh aus dem Anfragekörper): grob am Dateikopf prüfen, umwandeln lassen und einschalten. */
    public static function wartemusikHochladen(array $cfg, string $bytes, \PraxisherzModul $k): string {
        if ($bytes === '') throw new \InvalidArgumentException('Bitte zuerst eine Musikdatei auswählen.');
        if (strlen($bytes) > self::WARTEMUSIK_MAX) throw new \InvalidArgumentException('Die Datei darf höchstens 7 MB groß sein (als MP3 etwa 3 bis 6 Minuten).');
        $kopf = substr($bytes, 0, 12);
        $musik = str_starts_with($kopf, 'ID3') || (strlen($kopf) > 1 && ord($kopf[0]) === 0xFF && (ord($kopf[1]) & 0xE0) === 0xE0)
            || (str_starts_with($kopf, 'RIFF') && substr($kopf, 8, 4) === 'WAVE') || str_starts_with($kopf, 'OggS') || str_starts_with($kopf, 'fLaC') || substr($kopf, 4, 4) === 'ftyp';
        if (!$musik) throw new \InvalidArgumentException('Bitte eine Musikdatei wählen (MP3, WAV, OGG, FLAC oder M4A).');
        $dir = self::$data . '/kienzlefon';
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $tmp = "$dir/.wartemusik-upload." . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $bytes) !== strlen($bytes)) { @unlink($tmp); throw new \RuntimeException('Die Datei ließ sich nicht speichern.'); }
        chmod($tmp, 0600);
        rename($tmp, "$dir/wartemusik-upload");
        $r = self::python('wartemusik', ['quelle' => 'eigene']);
        if (($r['ok'] ?? false) !== true) throw new \InvalidArgumentException((string)($r['fehler'] ?? 'Die Musik ließ sich nicht umwandeln.'));
        $cfg['kienzlefon']['wartemusik'] = 'musik';
        self::speichern($cfg, $k);
        return 'Eigene Wartemusik eingerichtet und eingeschaltet.';
    }

    /** „Whisper einrichten“: Wahl der Modelle merken (genauer = large-v3 für Namen); der Auftrag lädt danach. */
    public static function whisperWahl(array $cfg, array $p): array {
        if (!($cfg['kienzlefon']['aktiv'] ?? false)) throw new \InvalidArgumentException('Erst das Sprachmenü einschalten.');
        $cfg['kienzlefon']['whisper_genau'] = !empty($p['genau']);
        return $cfg;
    }

    // ---- Ansagen und Piper (optional nachgeladen, lib/ansagen-auftrag über praxisherz-telefon-ansagen.path) ------------
    public const AUFTRAEGE = ['piper-einrichten', 'piper-entfernen', 'kokoro-einrichten', 'kokoro-entfernen', 'erzeugen', 'whisper-einrichten', 'whisper-entfernen', 'firmware-laden', 'firmware-pruefen'];

    /** Auftrag für den Ansagen-Dienst ablegen (einer zur Zeit). */
    public static function auftrag(string $aktion, bool $alle = false, array $extra = []): void {
        if (!in_array($aktion, self::AUFTRAEGE, true)) throw new \InvalidArgumentException('Unbekannter Auftrag.');
        $dir = self::$data . '/kienzlefon';
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $st = self::auftragStatus();
        if (is_file("$dir/auftrag.json") || ($st['stand'] ?? '') === 'laeuft' && (int)($st['zeit'] ?? 0) > time() - 3600) throw new \InvalidArgumentException('Ein Auftrag läuft noch. Bitte warten.');
        if ($aktion === 'erzeugen' && !self::ttsBereit()) throw new \InvalidArgumentException(match (self::laden()['kienzlefon']['tts'] ?? 'piper') {
            'google' => 'Erst den Google-Schlüssel eintragen und speichern.', 'kokoro' => 'Erst Kokoro einrichten.', default => 'Erst Piper einrichten.' });
        $tmp = "$dir/.auftrag." . bin2hex(random_bytes(4));
        file_put_contents($tmp, (string)json_encode(['aktion' => $aktion, 'alle' => $alle] + $extra));
        chmod($tmp, 0600);
        rename($tmp, "$dir/auftrag.json");
    }

    public static function auftragStatus(): array {
        $d = json_decode((string)@file_get_contents(self::$data . '/kienzlefon/auftrag-status.json'), true);
        $d = is_array($d) ? $d : [];
        if (is_file(self::$data . '/kienzlefon/auftrag.json')) $d = ['aktion' => '', 'stand' => 'wartet', 'meldung' => 'Auftrag wartet auf den Dienst …', 'zeit' => time()];
        return $d;
    }

    public static function whisperBereit(): bool { return is_file(self::$data . '/whisper/bereit.json'); }

    /** „Ohne Whisper“ (Marke für den Worker, lib/kzf_anpassung.py): Anliegen nur als Aufnahme, Text bei Bedarf über die KI. */
    public static function ohneWhisper(): bool { return is_file(self::$data . '/whisper/ohne.json'); }

    /** Nimmt die Anlage aufgesprochene Anliegen an (Whisper oder ohne Whisper)? */
    public static function aufnahmeAn(): bool { return self::whisperBereit() || self::ohneWhisper(); }

    public static function ohneWhisperSetzen(bool $an): void {
        $f = self::$data . '/whisper/ohne.json';
        if (!$an) { if (is_file($f)) unlink($f); return; }
        if (!is_dir(dirname($f))) mkdir(dirname($f), 0750, true);
        self::atomar($f, json_encode(['seit' => time()]) . "\n", 0640);
    }

    /** Läuft der Whisper-Worker (Herzschlag von Kienzlefon höchstens 30 s alt)? */
    public static function whisperLaeuft(): bool {
        $f = self::$data . '/kienzlefon/run/whisper-health.json';
        return is_file($f) && (int)@filemtime($f) > time() - 30;
    }

    /** Marke und Umgebung (wie lib/anlage.py piper_bereit); der Ordner statt der Datei „python“, weil die ein Verweis nach außerhalb von open_basedir ist. */
    public static function piperBereit(): bool { return is_file(self::$data . '/piper/bereit.json') && is_dir(self::$data . '/piper/venv/bin'); }

    public static function kokoroBereit(): bool { return is_file(self::$data . '/kienzlefon/kokoro/kienzlefon-kokoro-tts-generate'); }

    public static function googleBereit(): bool { return is_file(self::$data . '/kienzlefon/google-tts.conf'); }

    /** Piper gewählt, aber nicht eingerichtet, und ein Google-Schlüssel gespeichert: Google spricht (lib/anlage.py, sprachausgabe_wirksam). */
    public static function googleErsatz(): bool {
        return (self::laden()['kienzlefon']['tts'] ?? 'piper') === 'piper' && !self::piperBereit() && self::googleBereit();
    }

    /** Ist die gewählte Sprachausgabe einsatzbereit (Piper/Kokoro geladen, Google mit Schlüssel; statt fehlendem Piper auch Google)? */
    public static function ttsBereit(): bool {
        return match (self::laden()['kienzlefon']['tts'] ?? 'piper') { 'google' => self::googleBereit(), 'kokoro' => self::kokoroBereit(), default => self::piperBereit() || self::googleBereit() };
    }

    public static function ansagenAnzahl(): int { return count(glob(self::$data . '/kienzlefon/ansagen/*.g722') ?: []); }

    public static function netzSpeichern(array $cfg, array $p): array {
        $cfg['netz'] = ['lokal' => trim((string)($p['lokal'] ?? '')), 'erlaubt' => trim((string)($p['erlaubt'] ?? '')), 'extern' => trim((string)($p['extern'] ?? ''))];
        return $cfg;
    }

    public static function neuesPasswort(): string {
        $z = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $o = '';
        for ($i = 0; $i < 24; $i++) $o .= $z[random_int(0, strlen($z) - 1)];
        return $o;
    }

    /** Neue Nebenstellen anlegen: die nächsten freien Nummern ab 201 (wie Kienzlefax). */
    public static function nebenstellenAnlegen(array $cfg, int $anzahl, \PraxisherzModul $k): array {
        if ($anzahl < 1 || $anzahl > 20) throw new \InvalidArgumentException('Bitte 1 bis 20 Telefone auf einmal anlegen.');
        if (count($cfg['nebenstellen']) + $anzahl > 100) throw new \InvalidArgumentException('Höchstens 100 Telefone.');
        $belegt = array_column($cfg['nebenstellen'], 'nummer');
        $n = 201;
        for ($i = 0; $i < $anzahl; $i++) {
            while (in_array((string)$n, $belegt, true)) $n++;
            $belegt[] = (string)$n;
            $cfg['nebenstellen'][] = ['nummer' => (string)$n, 'name' => 'Telefon ' . $n, 'passwort' => $k->verschluesseln(self::neuesPasswort(), 'nebenstelle'), 'warteschlange' => true];
        }
        return $cfg;
    }

    public static function nebenstelleSpeichern(array $cfg, array $p): array {
        $nr = (string)($p['nummer'] ?? '');
        foreach ($cfg['nebenstellen'] as $i => $n) {
            if ($n['nummer'] !== $nr) continue;
            $cfg['nebenstellen'][$i]['name'] = trim((string)($p['name'] ?? ''));
            $cfg['nebenstellen'][$i]['warteschlange'] = !empty($p['warteschlange']);
            return $cfg;
        }
        throw new \InvalidArgumentException('Dieses Telefon gibt es nicht.');
    }

    /** Gängige Snom-Modelle für die Auswahl beim Telefon (weitere kommen aus der bereitgestellten Firmware). */
    public const MODELLE = ['D120', 'D140', 'D150', 'D315', 'D335', 'D385', 'D713', 'D717', 'D735', 'D785', 'D812', 'D815', 'D862', 'D865'];

    /** Was die angemeldeten Telefone selbst nennen (Modell, Firmware, eigene Adresse), je Nummer; leer, wenn die Anlage nicht läuft. */
    public static function telefonDetails(): array {
        // Der Generator merkt sich das Ergebnis eine Minute (anlage.py kontakt_details): so lange gleich lesen statt das Programm zu starten.
        $f = self::$data . '/telefon-details.json';
        $alter = time() - (int)@filemtime($f);
        $d = $alter >= 0 && $alter < 60 ? ['telefone' => json_decode((string)@file_get_contents($f), true)] : [];
        if (!is_array($d['telefone'] ?? null)) try { $d = self::python('telefone-details', null); } catch (\Throwable) { return []; }
        $out = [];
        foreach ((array)($d['telefone'] ?? []) as $nr => $x) {
            if (is_array($x)) $out[(string)$nr] = ['modell' => (string)($x['modell'] ?? ''), 'firmware' => (string)($x['firmware'] ?? ''), 'eigene' => filter_var((string)($x['eigene'] ?? ''), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ?: ''];
        }
        return $out;
    }

    /** Modell eines Telefons: das gewählte, sonst das beim Abruf der Einstellungen erkannte (provStand). */
    public static function modellVon(array $n, array $provStand): string {
        $m = (string)($n['modell'] ?? '');
        if ($m === '') $m = (string)($provStand[(string)($n['mac'] ?? '')]['modell'] ?? '');
        if ($m === '') $m = (string)($provStand['#' . (string)($n['nummer'] ?? '')]['modell'] ?? '');   // aus der Anmeldung (EinstAnsicht legt sie unter „#Nummer“ dazu)
        return preg_match('/^[A-Z][A-Z0-9]{1,9}$/D', $m) ? $m : '';
    }

    /** Seite eines Telefons, Abschnitt „Gerät“ (nur Admins): Name, Modell, MAC-Adresse, Port und Warteschlange in einem. */
    public static function nebenstelleGeraet(array $cfg, array $p): array {
        // Formular je Reiter („teil“ = telefon | technik): Felder des anderen Reiters bleiben, wie sie sind
        $teil = (string)($p['teil'] ?? '');
        foreach ($cfg['nebenstellen'] as $n) if ($n['nummer'] === (string)($p['nummer'] ?? '')) {
            if ($teil === 'telefon') $p = ['mac' => (string)($n['mac'] ?? ''), 'port' => (string)($n['port'] ?? 5060), 'modell' => (string)($n['modell'] ?? ''), 'webmenue' => (string)($n['webmenue'] ?? ''), 'geraete' => (string)($n['geraete'] ?? 1)] + $p;
            if ($teil === 'technik') $p = ['name' => (string)$n['name'], 'warteschlange' => $n['warteschlange'] ? '1' : '', 'direkt' => ($n['direkt'] ?? true) !== false ? '1' : ''] + $p;
        }
        $cfg = self::nebenstelleMac(self::nebenstelleSpeichern($cfg, $p), $p);
        foreach ($cfg['nebenstellen'] as $i => $n) if ($n['nummer'] === (string)($p['nummer'] ?? '')) {
            $cfg['nebenstellen'][$i]['modell'] = strtoupper(trim((string)($p['modell'] ?? '')));
            $cfg['nebenstellen'][$i]['webmenue'] = strtolower(trim((string)preg_replace('#^https?://|/+$#i', '', trim((string)($p['webmenue'] ?? '')))));
            $cfg['nebenstellen'][$i]['direkt'] = !empty($p['direkt']);   // beim Wählen vom PC selbst annehmen (Anrufe::DIREKT)
            $cfg['nebenstellen'][$i]['geraete'] = (string)($p['geraete'] ?? '1') === '2' ? 2 : 1;   // zwei Geräte gleichzeitig angemeldet (lib/anlage.py geraete_anwenden)
        }
        return $cfg;
    }

    /** Für alle Telefone: Klingeltöne je Rufgruppe und Zeitserver (die automatische Einrichtung selbst bleibt, wie sie ist). */
    public static function telefoneAlle(array $cfg, array $p): array {
        return self::provisionierungSpeichern($cfg, ['aktiv' => ($cfg['provisionierung']['aktiv'] ?? false) ? '1' : ''] + $p);
    }

    /** MAC-Adresse eines Telefons eintragen (nur Admins: wer sie kennt, bekommt die Zugangsdaten des Telefons). Leer = keine automatische Einrichtung. */
    public static function nebenstelleMac(array $cfg, array $p): array {
        $nr = (string)($p['nummer'] ?? '');
        foreach ($cfg['nebenstellen'] as $i => $n) {
            if ($n['nummer'] !== $nr) continue;
            $mac = trim((string)($p['mac'] ?? ''));
            $roh = strtolower(preg_replace('/[\s:.\-]/', '', $mac) ?? '');
            $cfg['nebenstellen'][$i]['mac'] = preg_match('/^[0-9a-f]{12}$/D', $roh) ? $roh : $mac;
            if (isset($p['port'])) $cfg['nebenstellen'][$i]['port'] = in_array((string)$p['port'], ['5062', '5063'], true) ? (int)$p['port'] : 5060;   // 5063 = verschlüsselt (TLS + SRTP)
            return $cfg;
        }
        throw new \InvalidArgumentException('Dieses Telefon gibt es nicht.');
    }

    /** Einrichtung der Telefone ein- oder ausschalten; beim ersten Einschalten entsteht der Schlüssel für die Adresse. */
    public static function provisionierungSpeichern(array $cfg, array $p): array {
        $aktiv = !empty($p['aktiv']);
        $schluessel = (string)($cfg['provisionierung']['schluessel'] ?? '');
        if ($aktiv && !preg_match('/^[0-9a-f]{32}$/D', $schluessel)) $schluessel = bin2hex(random_bytes(16));
        $zeit = trim((string)($p['zeitserver'] ?? ($cfg['provisionierung']['zeitserver'] ?? '')));
        $cfg['provisionierung'] = ['aktiv' => $aktiv, 'schluessel' => $schluessel, 'zeitserver' => $zeit,
            'firmware_direkt' => isset($p['firmware_direkt_gesetzt']) ? !empty($p['firmware_direkt']) : (bool)($cfg['provisionierung']['firmware_direkt'] ?? false)];
        $weiter = (string)($p['weiterverbinden'] ?? ($cfg['provisionierung']['weiterverbinden'] ?? 'angekuendigt'));
        $cfg['provisionierung']['weiterverbinden'] = array_key_exists($weiter, self::WEITERVERBINDEN) ? $weiter : 'angekuendigt';
        $thema = (string)($p['thema'] ?? ($cfg['provisionierung']['thema'] ?? 'Dark'));
        $cfg['provisionierung']['thema'] = array_key_exists($thema, self::THEMEN) ? $thema : 'Dark';
        $buch = (string)($p['telefonbuch'] ?? ($cfg['provisionierung']['telefonbuch'] ?? 'fest'));
        $cfg['provisionierung']['telefonbuch'] = array_key_exists($buch, self::TELEFONBUCH) ? $buch : 'fest';
        $privat = (string)($p['privat'] ?? ($cfg['provisionierung']['privat'] ?? 'aus'));
        $cfg['provisionierung']['privat'] = array_key_exists($privat, self::PRIVAT) ? $privat : 'aus';
        foreach (['normal', 'rot'] as $g) {
            $ton = (string)($p['klingelton_' . $g] ?? ($cfg['klingelton'][$g] ?? 'standard'));
            $cfg['klingelton'][$g] = array_key_exists($ton, self::KLINGELTOENE) ? $ton : 'standard';
        }
        return $cfg;
    }

    /** Weiterverbinden an den Snom-Telefonen (gleich WEITERVERBINDEN in lib/anlage.py). */
    public const WEITERVERBINDEN = ['angekuendigt' => 'mit Ankündigung (erst mit dem Ziel sprechen, dann auflegen)', 'direkt' => 'direkt (sofort weiter, ohne Rückfrage)'];

    /** Farbschema der Snom-Telefone (gleich THEMEN in lib/anlage.py). */
    public const THEMEN = ['Dark' => 'dunkel', 'Light' => 'hell'];

    /** Telefonbuch am Telefon, abgefragt beim Server (gleich TELEFONBUCH in lib/anlage.py). */
    public const TELEFONBUCH = ['aus' => 'aus', 'fest' => 'Telefone der Praxis und feste Einträge', 'patienten' => 'zusätzlich Patienten (nur per Suche)'];

    /** Privatpatienten am klingelnden Telefon (gleich PRIVAT in lib/anlage.py). */
    public const PRIVAT = ['aus' => 'nicht kennzeichnen', 'name' => '„Privat:“ vor dem Namen', 'bild' => '„Privat:“ vor dem Namen und blaues Bild'];

    /** Klingeltöne der Snom-Telefone je Rufgruppe (gleich KLINGELTOENE in lib/anlage.py). */
    public const KLINGELTOENE = ['standard' => 'wie am Telefon eingestellt', 'Ringer1' => 'Klingelton 1', 'Ringer2' => 'Klingelton 2', 'Ringer3' => 'Klingelton 3',
        'Ringer4' => 'Klingelton 4', 'Ringer5' => 'Klingelton 5', 'Ringer6' => 'Klingelton 6', 'Ringer7' => 'Klingelton 7', 'Ringer8' => 'Klingelton 8',
        'Ringer9' => 'Klingelton 9', 'Ringer10' => 'Klingelton 10', 'silent' => 'lautlos (nur Anzeige und Lampe)'];

    /** Höchstzahl der Tasten je Telefon und Arten (gleich TASTEN_MAX/TASTEN_ARTEN in lib/anlage.py). */
    public const TASTEN_MAX = 24;
    public const TASTEN_ARTEN = ['leer' => '– frei –', 'blf' => 'Lampe eines Telefons (BLF)', 'kurzwahl' => 'Kurzwahl', 'warteschlange' => 'Warteschlange an/ab', 'ruhe' => 'Bitte nicht stören an/aus',
        'umleitung' => 'Rufumleitung an/aus (Ziel angeben)', 'holen' => 'Klingelnden Anruf heranholen', 'parken' => 'Parkplatz 701–704'];
    /** Größte Firmware-Datei und Größe eines Teils beim Hochladen. */
    public const FIRMWARE_MAX = 300 * 1024 * 1024;
    public const FIRMWARE_TEIL = 4 * 1024 * 1024;

    /** Tasten aus dem Formular (Felder art[], ziel[], name[]): leere Zeilen am Ende fallen weg; geprüft wird in lib/anlage.py. */
    public static function tastenAusFormular(array $p): array {
        $out = [];
        $arten = is_array($p['art'] ?? null) ? array_values($p['art']) : [];
        $ziele = is_array($p['ziel'] ?? null) ? array_values($p['ziel']) : [];
        $namen = is_array($p['name'] ?? null) ? array_values($p['name']) : [];
        foreach (array_slice($arten, 0, self::TASTEN_MAX) as $i => $art) {
            $art = isset(self::TASTEN_ARTEN[(string)$art]) ? (string)$art : 'leer';
            $ziel = trim((string)($ziele[$i] ?? ''));
            // Ziel ohne Art: Nebenstelle = Lampe, sonst Kurzwahl (spart einen Klick)
            $out[] = $art === 'leer' ? ['art' => 'leer', 'ziel' => '', 'name' => ''] : ['art' => $art, 'ziel' => $ziel, 'name' => trim((string)($namen[$i] ?? ''))];
        }
        while ($out && end($out)['art'] === 'leer') array_pop($out);
        return $out;
    }

    /** Gemeinsame Tasten für alle Telefone. */
    public static function tastenSpeichern(array $cfg, array $p): array {
        $cfg['tasten'] = self::tastenAusFormular($p);
        return $cfg;
    }

    /** Modell und eigene Tasten eines Telefons (ohne Haken „eigene“ gilt die gemeinsame Liste). */
    public static function nebenstelleTasten(array $cfg, array $p): array {
        $nr = (string)($p['nummer'] ?? '');
        foreach ($cfg['nebenstellen'] as $i => $n) {
            if ($n['nummer'] !== $nr) continue;
            if (isset($p['modell'])) $cfg['nebenstellen'][$i]['modell'] = strtoupper(trim((string)$p['modell']));
            $cfg['nebenstellen'][$i]['tasten'] = empty($p['eigene']) ? null : self::tastenAusFormular($p);
            return $cfg;
        }
        throw new \InvalidArgumentException('Dieses Telefon gibt es nicht.');
    }

    private static function firmwareOrdner(): string { return self::$data . '/firmware'; }

    private static function modell(string $modell): string {
        $m = strtoupper(trim($modell));
        if (!preg_match('/^[A-Z][A-Z0-9]{1,9}$/D', $m)) throw new \InvalidArgumentException('Modell ungültig (z. B. D735).');
        return $m;
    }

    /** Hochgeladene Firmware je Modell: [modell => [groesse, zeit, sha256]]. */
    /** Firmware über einen Link von snom.com laden lassen (Dienst praxisherz-telefon-ansagen); Modell und Version stehen im Dateinamen. */
    public static function firmwareLink(string $url, string $modell = ''): void {
        $url = trim($url);
        if (!preg_match('#^https://([a-z0-9-]+\.)*snom\.com/[A-Za-z0-9._/%+-]{1,300}\.bin$#D', $url)) throw new \InvalidArgumentException('Bitte einen https-Link von snom.com auf eine .bin-Datei eintragen.');
        if (!preg_match('/snom([A-Z]?[0-9]{3,4}[A-Za-z]{0,3})-[0-9.]+-SIP/i', basename($url), $m)) throw new \InvalidArgumentException('Im Link steht kein Snom-Modell mit Version (z. B. snomD735-10.1.215.13-SIP-r.bin).');
        $modell = strtoupper(trim($modell));
        if ($modell !== '' && $modell !== strtoupper($m[1])) throw new \InvalidArgumentException('Der Link gehört zu ' . strtoupper($m[1]) . ', nicht zu ' . $modell . '.');
        self::auftrag('firmware-laden', false, ['url' => $url, 'modell' => strtoupper($m[1])]);
    }

    /** Hinweis auf neuere Firmware (lib/ansagen-auftrag firmware-pruefen, täglich und auf Knopfdruck): ['zeit', 'modelle' => [M => [version, url]], 'fehler']. */
    public static function firmwareNeu(): array {
        $d = json_decode((string)@file_get_contents(self::firmwareOrdner() . '/neu.json'), true);
        return is_array($d) ? $d + ['zeit' => 0, 'modelle' => [], 'fehler' => ''] : ['zeit' => 0, 'modelle' => [], 'fehler' => ''];
    }

    public static function firmwareListe(): array {
        $out = [];
        foreach (glob(self::firmwareOrdner() . '/*.bin') ?: [] as $f) {
            $m = basename($f, '.bin');
            if (!preg_match('/^[A-Z][A-Z0-9]{1,9}$/D', $m) || is_link($f)) continue;
            $info = json_decode((string)@file_get_contents(self::firmwareOrdner() . '/' . $m . '.json'), true);
            $out[$m] = ['groesse' => (int)filesize($f), 'zeit' => (int)filemtime($f), 'sha256' => is_array($info) ? (string)($info['sha256'] ?? '') : '', 'name' => is_array($info) ? (string)($info['name'] ?? '') : '',
                'version' => is_array($info) ? (string)($info['version'] ?? '') : ''];
        }
        ksort($out);
        return $out;
    }

    /**
     * Ein Teil einer Firmware-Datei (roh, der Reihe nach ab Stelle $von). Nach dem letzten Teil liegt sie als <MODELL>.bin bereit und die
     * Einstellungsdateien der Telefone dieses Modells nennen ihre Adresse. Rückgabe: fertig, stand (Bytes), bei fertig sha256.
     */
    public static function firmwareTeil(string $modell, string $bytes, int $von, int $gesamt, string $name, \PraxisherzModul $k): array {
        $m = self::modell($modell);
        if ($gesamt < 1024 || $gesamt > self::FIRMWARE_MAX) throw new \InvalidArgumentException('Die Datei ist leer oder zu groß (höchstens ' . intdiv(self::FIRMWARE_MAX, 1024 * 1024) . ' MB).');
        if ($bytes === '' || strlen($bytes) > self::FIRMWARE_TEIL) throw new \InvalidArgumentException('Teil der Datei ungültig.');
        $ordner = self::firmwareOrdner();
        if (!is_dir($ordner) && !mkdir($ordner, 0750, true) && !is_dir($ordner)) throw new \RuntimeException('Ordner für die Firmware ließ sich nicht anlegen.');
        $teil = $ordner . '/.' . $m . '.teil';
        if ($von === 0) @unlink($teil);
        $da = is_file($teil) ? (int)filesize($teil) : 0;
        if ($von !== $da || $von + strlen($bytes) > $gesamt) throw new \InvalidArgumentException('Die Übertragung ist durcheinandergeraten. Bitte noch einmal von vorn hochladen.');
        if (file_put_contents($teil, $bytes, FILE_APPEND | LOCK_EX) !== strlen($bytes)) throw new \RuntimeException('Die Datei ließ sich nicht speichern (Speicherplatz?).');
        $stand = $von + strlen($bytes);
        if ($stand < $gesamt) return ['fertig' => false, 'stand' => $stand];
        $sha = (string)hash_file('sha256', $teil);
        chmod($teil, 0640);
        if (!rename($teil, $ordner . '/' . $m . '.bin')) throw new \RuntimeException('Die Datei ließ sich nicht ablegen.');
        $sauber = mb_substr(preg_replace('/[^\p{L}\p{N} ._-]/u', '', $name) ?? '', 0, 80);
        self::atomar($ordner . '/' . $m . '.json', json_encode(['sha256' => $sha, 'name' => $sauber], JSON_UNESCAPED_UNICODE) . "\n", 0640);
        self::anwenden($k);
        return ['fertig' => true, 'stand' => $stand, 'sha256' => $sha];
    }

    public static function firmwareLoeschen(string $modell, \PraxisherzModul $k): void {
        $m = self::modell($modell);
        foreach (['.bin', '.json'] as $e) @unlink(self::firmwareOrdner() . '/' . $m . $e);
        @unlink(self::firmwareOrdner() . '/.' . $m . '.teil');
        self::anwenden($k);
    }

    /** Neuer Schlüssel: die bisherige Adresse gilt nicht mehr, die Telefone müssen die neue Adresse bekommen. */
    public static function provisionierungSchluesselNeu(array $cfg): array {
        $cfg['provisionierung'] = ['schluessel' => bin2hex(random_bytes(16))] + $cfg['provisionierung'] + ['aktiv' => false];
        return $cfg;
    }

    public static function nebenstelleLoeschen(array $cfg, string $nr): array {
        if (self::durchwahlZu($cfg, $nr)) throw new \InvalidArgumentException('An Telefon ' . $nr . ' hängt eine Direktdurchwahl. Bitte erst ein anderes Telefon dafür wählen.');
        $cfg['nebenstellen'] = array_values(array_filter($cfg['nebenstellen'], fn($n) => $n['nummer'] !== $nr));
        return $cfg;
    }

    public static function nebenstellePasswortNeu(array $cfg, string $nr, \PraxisherzModul $k): array {
        foreach ($cfg['nebenstellen'] as $i => $n) {
            if ($n['nummer'] === $nr) { $cfg['nebenstellen'][$i]['passwort'] = $k->verschluesseln(self::neuesPasswort(), 'nebenstelle'); return $cfg; }
        }
        throw new \InvalidArgumentException('Dieses Telefon gibt es nicht.');
    }

    public static function nebenstellePasswort(array $cfg, string $nr, \PraxisherzModul $k): string {
        foreach ($cfg['nebenstellen'] as $n) if ($n['nummer'] === $nr) return self::offen((string)$n['passwort'], $k, 'nebenstelle');
        throw new \InvalidArgumentException('Dieses Telefon gibt es nicht.');
    }

    /** Einrichtungs-Überblick für die Basis. */
    public static function ueberblick(?array $status = null): array {
        $cfg = self::laden();
        $base = '/telefon/einstellungen';
        $items = [];
        $items[] = ['title' => 'Leitung des Telefonanbieters eingetragen', 'state' => $cfg['leitungen'] ? 'done' : 'open', 'hint' => $cfg['leitungen'] ? '' : 'Legen Sie zuerst Ihre Telefonleitung an.', 'link' => $base . '?b=leitungen'];
        $zweck = $cfg['telefon']['leitung_ein'] !== '' || $cfg['fax']['leitung'] !== '';
        $items[] = ['title' => 'Rufnummern für Telefon oder Fax zugeordnet', 'state' => $zweck ? 'done' : 'open', 'hint' => $zweck ? '' : 'Wählen Sie, über welche Leitung Anrufe ankommen.', 'link' => $base . '?b=rufnummern'];
        $items[] = ['title' => 'Telefone angelegt', 'state' => $cfg['nebenstellen'] ? 'done' : 'open', 'hint' => $cfg['nebenstellen'] ? '' : 'Legen Sie mindestens ein Telefon an.', 'link' => $base . '?b=telefone'];
        if ($status !== null && $cfg['leitungen']) {
            $nicht = array_filter($cfg['leitungen'], fn($l) => ($status['leitungen'][$l['id']] ?? '') !== 'Registered' && $l['anbieter'] !== 'andere');
            $items[] = ['title' => 'Leitungen beim Anbieter angemeldet', 'state' => !($status['laeuft'] ?? false) || $nicht ? 'error' : 'done',
                'hint' => !($status['laeuft'] ?? false) ? 'Die Telefonanlage läuft nicht.' : ($nicht ? 'Nicht angemeldet: ' . implode(', ', array_map(fn($l) => $l['name'] ?: $l['id'], $nicht)) : ''), 'link' => ($status['laeuft'] ?? false) ? $base . '?b=leitungen' : '/telefon/anlage'];
        }
        return $items;
    }

    // ---- Aufruf des Generators -----------------------------------------------------------------------------------
    /** Aufrufe, die an der Anlage nichts ändern (alle anderen verwerfen den gemerkten Zustand). */
    private const NUR_LESEN = ['status', 'pruefen', 'kanaele', 'telefone-details', 'sprachmenue-lesen', 'rufgruppen-lesen'];

    public static function python(string $aktion, ?array $eingabe): array {
        if (!in_array($aktion, self::NUR_LESEN, true)) self::statusVergessen();
        try {
            return self::pythonAufruf($aktion, $eingabe);
        } finally {
            if (!in_array($aktion, self::NUR_LESEN, true)) self::statusVergessen();
        }
    }

    private static function pythonAufruf(string $aktion, ?array $eingabe): array {
        if (self::$runner) return (self::$runner)($aktion, $eingabe);
        $script = dirname(__DIR__) . '/lib/anlage.py';
        $env = ['PRAXISHERZ_DATEN' => self::$data, 'PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8'];
        foreach (['PRAXISHERZ_ASTERISK', 'PRAXISHERZ_PROGRAMM', 'PRAXISHERZ_AUSTAUSCH', 'PRAXISHERZ_PATIENTEN_ORDNER'] as $v) if (getenv($v) !== false) $env[$v] = (string)getenv($v);   // nur Tests und Haken
        $p = proc_open(['/usr/bin/python3', '-B', $script, $aktion], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, self::$data, $env);
        if (!is_resource($p)) throw new \RuntimeException('Die Telefonanlage ist nicht erreichbar.');
        fwrite($pipes[0], $eingabe === null ? '' : (string)json_encode($eingabe, JSON_UNESCAPED_UNICODE));
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 60);
        $out = (string)stream_get_contents($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($p);
        $d = json_decode($out, true);
        if (!is_array($d)) {
            error_log('telefon anlage.py ' . $aktion . ': Rückgabe ' . $code . ' ' . mb_substr($err, 0, 300));
            throw new \RuntimeException('Die Telefonanlage hat nicht geantwortet.');
        }
        return $d;
    }
}
