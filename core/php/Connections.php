<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Zentrale Verbindungen im Webinterface (T2med, E-Mail, Netzwerkspeicher). Gespeichert, geprüft und an die Module
 * verteilt wird vom root-Dienst praxisherz-verbindungen (core/lib/praxisherz/verbindungen.py); das Webinterface hat kein Netz
 * und sieht nur eine Fassung ohne Geheimnisse. Ein leeres Passwortfeld heißt „unverändert“.
 */
final class Connections {
    public static string $state = '/var/lib/praxisherz/verbindungen';
    public static string $unit = '/etc/systemd/system/praxisherz-verbindungen.path';
    /** Stand des Nachrichten-Ausgangs der Module (core/lib/praxisherz/nachrichten.py): je Art ok, Meldung, seit wann es scheitert. */
    public static string $nachrichtenStand = '/var/lib/praxisherz/nachrichten/stand.json';
    public static string $smsDienst = '/var/lib/praxisherz/sms-dienst/liste.json';
    /** Stand des KI-Dienstes (core/lib/praxisherz/ki.py): je Anbieter ok, Meldung, seit wann es scheitert – nie Inhalte. */
    public static string $kiStand = '/var/lib/praxisherz/ki/stand.json';
    /** Stand der KI-Rechner vom KI-Dienst (ki_rechner.py): an/aus, wartende Aufträge, Zeiten, öffentlicher SSH-Schlüssel – keine Inhalte. */
    public static string $kiRechner = '/var/lib/praxisherz/ki/rechner.json';

    /** Zeichen eines Client-Zertifikats in base64 (64 KB, wie P12_MAX in kim_suche.py). */
    public const P12_MAX = 87384;

    public function __construct(private Database $db) {}

    public static string $ablageStand = '/var/lib/praxisherz/ablage/status.json';

    public function status(): array {
        $s = json_decode((string)@file_get_contents(self::$state . '/status.json'), true);
        $s = is_array($s) ? $s : [];
        return ['t2med' => is_array($s['t2med'] ?? null) ? $s['t2med'] : null, 'mail' => is_array($s['mail'] ?? null) ? $s['mail'] : null, 'sms' => is_array($s['sms'] ?? null) ? $s['sms'] : null,
            'sms_geraet' => self::geraet($s['sms_geraet'] ?? null), 'sms_bereit' => (bool)($s['sms_bereit'] ?? is_array($s['sms'] ?? null)), 'sms_stick' => is_array($s['sms_stick'] ?? null) ? $s['sms_stick'] : [],
            // weitere Absenderadressen (ohne Passwort) und die Wahl, welche Adresse was verschickt ('' = die erste E-Mail-Verbindung)
            'mail_weitere' => array_values(array_filter((array)($s['mail_weitere'] ?? []), fn($k) => is_array($k) && is_string($k['id'] ?? null) && is_string($k['absender'] ?? null))),
            // Postfächer zum Empfangen (E-Mail und KIM), ohne Passwort
            'postfaecher' => array_values(array_filter((array)($s['postfaecher'] ?? []), fn($f) => is_array($f) && is_string($f['id'] ?? null) && in_array($f['art'] ?? '', ['email', 'kim'], true))),
            'mail_wahl' => ['system' => is_string($s['mail_wahl']['system'] ?? null) ? $s['mail_wahl']['system'] : '',
                'module' => array_filter((array)($s['mail_wahl']['module'] ?? []), 'is_string')],
            'letterxpress' => is_array($s['letterxpress'] ?? null) ? $s['letterxpress'] : null, 'uebersetzung' => is_array($s['uebersetzung'] ?? null) ? $s['uebersetzung'] : null,
            'zeiten' => is_array($s['zeiten'] ?? null) ? $s['zeiten'] : null, 'zeiten_fehler' => is_array($s['zeiten_fehler'] ?? null) ? $s['zeiten_fehler'] : null, 'briefkopf' => is_array($s['briefkopf'] ?? null) ? $s['briefkopf'] : null,
            'texte' => is_array($s['texte'] ?? null) ? $s['texte'] : null,
            // Löschfristen: null = der root-Dienst ist noch zu alt; stand '' = noch nie etwas verteilt
            'fristen' => is_string($s['fristen']['stand'] ?? null) ? ['stand' => $s['fristen']['stand'], 'ruht' => ($s['fristen']['ruht'] ?? true) !== false] : null,
            'fristen_fehler' => is_array($s['fristen_fehler'] ?? null) ? $s['fristen_fehler'] : null,
            'virenschutz' => is_array($s['virenschutz'] ?? null) ? $s['virenschutz'] + ['zustand' => 'aus', 'meldung' => '', 'zeit' => 0, 'signaturen' => 0] : ['zustand' => 'aus', 'meldung' => '', 'zeit' => 0, 'signaturen' => 0],
            'uebersetzung_lokal' => is_array($s['uebersetzung_lokal'] ?? null) ? $s['uebersetzung_lokal'] : ['zustand' => 'aus', 'meldung' => '', 'sprachen' => [], 'sprachen_neu' => [], 'auswahl' => []],
            'google' => is_array($s['google'] ?? null) ? $s['google'] : null,
            'ki' => is_array($s['ki'] ?? null) ? $s['ki'] : ['anbieter' => [], 'vorrang' => []],
            'grenzen' => (is_array($s['grenzen'] ?? null) ? $s['grenzen'] : []) + ['sms' => 0, 'briefe' => 0, 'ki' => 0, 'warnung' => 80, 'mail' => '', 'guthaben_sms' => 0, 'guthaben_briefe' => 0],
            't2med_geraet' => is_array($s['t2med_geraet'] ?? null) ? $s['t2med_geraet'] : null,
            't2med_speicher' => ['verschlossen' => array_values(array_filter((array)($s['t2med_speicher']['verschlossen'] ?? []), 'is_string')),
                'klartext' => array_values(array_filter((array)($s['t2med_speicher']['klartext'] ?? []), 'is_string'))],
            // Solange die T2med-API gesperrt ist (t2med_api.py), gilt überall nur GDT; der root-Dienst rechnet genauso
            't2med_api' => $api = ($s['t2med_api']['frei'] ?? false) === true, 't2med_api_wann' => $api ? (int)($s['t2med_api']['wann'] ?? 0) : 0,
            't2med_zugang' => self::zugangGesperrt($api, is_array($s['t2med_zugang'] ?? null) ? $s['t2med_zugang'] : []),
            't2med_akte' => $api && is_array($s['t2med_akte'] ?? null) ? $s['t2med_akte'] : [],
            't2med_kontakt' => is_array($s['t2med_kontakt'] ?? null) ? $s['t2med_kontakt'] : [],
            'ablage' => array_values(array_filter((array)($s['ablage'] ?? []), 'is_array')), 'tests' => (array)($s['tests'] ?? []), 'guthaben' => (array)($s['guthaben'] ?? []),
            'hostkeys' => (array)($s['hostkeys'] ?? []), 'zertifikate' => (array)($s['zertifikate'] ?? []), 'nutzung' => array_values(array_filter((array)($s['nutzung'] ?? []), 'is_array')),
            'postfach_offen' => array_values(array_filter((array)($s['postfach_offen'] ?? []), fn($o) => is_array($o) && is_string($o['id'] ?? null) && is_string($o['text'] ?? null))),
            // Konnektor für die Suche im KIM-Verzeichnis (ohne Schlüssel); kim_suche = eingerichtet, KimSuche::an()
            'kim_konnektor' => is_array($s['kim_konnektor'] ?? null) ? $s['kim_konnektor'] : null, 'kim_suche' => ($s['kim_suche'] ?? false) === true,
            'hinweise' => array_values(array_filter((array)($s['hinweise'] ?? []), 'is_string')), 'letzte' => is_array($s['letzte'] ?? null) ? View::frisch($s['letzte']) : null,
            'sftp_schluessel' => (string)($s['sftp_schluessel'] ?? ''), 'pending' => $this->wartend() !== [] || $this->arbeitet(), 'service' => is_file(self::$unit)];
    }

    /** Zugang je Modul bei gesperrter T2med-API: nur GDT, auch für Module, die bisher nur FHIR hatten (wie zugang_von in verbindungen.py). */
    private static function zugangGesperrt(bool $api, array $stand): array {
        if ($api) return $stand;
        foreach (array_keys($stand) as $mid) {
            $z = T2medZugang::von($stand, (string)$mid);
            $gdt = $z['gdt'] || $z['aufruf'] || $z['ohne'];
            $stand[$mid] = ['weg' => $gdt ? 'gdt' : 'fhir', 'gdt' => $gdt, 'aufruf' => false, 'ohne' => false, 'freigabe' => $z['freigabe']];
        }
        return $stand;
    }

    /** Stimmt etwas mit den verschlüsselten Zugangsdaten für T2med nicht (t2med_geheim.py)? Liefert, was zu tun ist, sonst ''. */
    public static function t2medGeheimText(array $st): string {
        if (($st['t2med_api'] ?? false) !== true) return '';           // gesperrt: Eintragen und Anmelden gehen erst nach dem Freischalten
        $zu = $st['t2med_speicher']['verschlossen'] ?? [];
        if ($zu) {
            $was = array_filter(['den API-Schlüssel' => in_array('t2med.api_key', $zu, true), 'das Client-Secret' => in_array('t2med_geraet.client_secret', $zu, true)]);
            $neu = $was ? 'Bitte ' . implode(' und ', array_keys($was)) . ' neu eintragen' . (count($zu) > 1 || !isset($was['den API-Schlüssel']) ? ' und danach „Anmelden“ klicken.' : '.') : 'Bitte neu anmelden.';
            return 'Gespeicherte Zugangsdaten für T2med lassen sich auf diesem Server nicht entschlüsseln, zum Beispiel nach dem Umzug auf einen anderen Server. Gelöscht ist nichts. ' . $neu;
        }
        return ($st['t2med_speicher']['klartext'] ?? []) ? 'Die Zugangsdaten für T2med sind noch nicht verschlüsselt. Praxisherz versucht es jede Minute von selbst. '
            . 'Bleibt der Hinweis stehen, bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).' : '';
    }

    /**
     * Scheitert der Versand von E-Mail oder SMS für die Module gerade? Liefert je Art (mail, sms; geraet = eigenes SMS-Gerät) nur die Fehlschläge:
     * ['meldung' => …, 'seit' => Zeit des ersten Fehlschlags]. Ein späterer Erfolg oder eine spätere gelungene Prüfung löscht den Eintrag.
     */
    public function versandFehler(): array {
        $out = array_intersect_key($this->fehlschlaege(self::$nachrichtenStand, ''), ['mail' => 1, 'sms' => 1]);
        // Eigenes Gerät: erst nach zehn Minuten (ein kurzer Aussetzer im WLAN ist keine Störung), auch wenn seven.io so lange einspringt
        $g = $this->smsGeraetStand();
        if (($g['ok'] ?? null) === false && time() - $g['seit'] >= 600) $out['geraet'] = ['meldung' => $g['meldung'], 'seit' => $g['seit']];
        elseif (($g['ok'] ?? null) === true && is_int($g['akku'] ?? null) && $g['akku'] <= 15 && empty($g['laedt'])) $out['geraet'] = ['meldung' => 'Der Akku des SMS-Handys ist fast leer (' . $g['akku'] . ' %). Bitte ans Ladegerät anschließen.', 'seit' => 0];
        return $out;
    }

    private static function geraet(mixed $g): ?array {
        if (!is_array($g) || !in_array($g['art'] ?? '', ['handy', 'stick'], true)) return null;
        return $g + ['an' => false, 'ersatz' => false, 'empfang' => 'aus', 'antwort' => '', 'je_stunde' => 20, 'je_tag' => 100];
    }

    /** Stand des eigenen SMS-Geräts (sms_geraet.py): ok, meldung, seit, akku, laedt, netz, signal, dienst = SMS des Mobilfunkanbieters; [] ohne Gerät. */
    public function smsGeraetStand(): array {
        $dir = dirname(self::$nachrichtenStand);
        $g = json_decode((string)@file_get_contents($dir . '/geraet.json'), true);
        if (!is_array($g) || $this->status()['sms_geraet'] === null) return [];
        $d = json_decode((string)@file_get_contents(self::$smsDienst), true);
        return ['ok' => ($g['ok'] ?? false) === true, 'meldung' => mb_substr((string)($g['meldung'] ?? ''), 0, 300), 'seit' => (int)($g['seit'] ?? 0),
            'dienst' => array_values(array_filter((array)($d['liste'] ?? []), fn($x) => is_array($x) && is_string($x['von'] ?? null) && is_string($x['text'] ?? null)))]
            + array_intersect_key($g, ['akku' => 1, 'laedt' => 1, 'netz' => 1, 'signal' => 1]);
    }

    /** Scheitern Anfragen der Module an einen KI-Anbieter gerade? [Anbieter-Kennung => ['meldung', 'seit']], nur Fehlschläge. */
    public function kiFehler(): array { return $this->fehlschlaege(self::$kiStand, 'ki:'); }

    /** Es zählt das neueste Ergebnis: Wurde nach dem Fehlschlag erfolgreich geprüft, ist er erledigt (Meldung des Nutzers 24.12.2026). */
    private function fehlschlaege(string $datei, string $vor): array {
        $d = json_decode((string)@file_get_contents($datei), true);
        $schlecht = array_filter(is_array($d) ? $d : [], static fn($x) => is_array($x) && ($x['ok'] ?? true) === false);
        if (!$schlecht) return [];
        $tests = $this->status()['tests'];
        $out = [];
        foreach ($schlecht as $id => $x) {
            foreach ($tests as $key => $t) {
                $passt = $key === $vor . $id || ($id === 'mail' && str_starts_with((string)$key, 'mail:'));
                if ($passt && is_array($t) && ($t['ok'] ?? false) && (int)($t['zeit'] ?? 0) > (int)($x['zeit'] ?? 0)) continue 2;
            }
            $out[(string)$id] = ['meldung' => mb_substr((string)($x['meldung'] ?? ''), 0, 300), 'seit' => (int)($x['seit'] ?? 0)];
        }
        return $out;
    }

    /** Umgekehrt: gescheiterte Prüfungen, nach denen die Aufträge der Module wieder gelungen sind, tragen „wieder“ = Zeit des Erfolgs. */
    public function tests(array $tests): array {
        foreach ([[self::$kiStand, 'ki:'], [self::$nachrichtenStand, '']] as [$datei, $vor]) {
            $d = json_decode((string)@file_get_contents($datei), true);
            foreach (is_array($d) ? $d : [] as $id => $x) {
                // Mit eigenem Gerät sagt eine gelungene SMS nichts über den Schlüssel von seven.io
                if ($vor === '' && $id === 'sms' && !empty($this->status()['sms_geraet']['an'])) continue;
                $t = $tests[$vor . $id] ?? null;
                if (is_array($x) && is_array($t) && ($x['ok'] ?? false) === true && !($t['ok'] ?? false) && (int)($x['zeit'] ?? 0) > (int)($t['zeit'] ?? 0)) $tests[$vor . $id]['wieder'] = (int)$x['zeit'];
            }
        }
        return $tests;
    }

    /** KI-Anbieter anlegen (ohne id) oder ändern; geprüft und gespeichert wird im root-Dienst (ki.py). $wer = wer die Datenschutz-Hinweise bestätigt. */
    public function saveKi(array $in, array $wer): void {
        $d = ['id' => (string)($in['id'] ?? ''), 'name' => trim((string)($in['name'] ?? '')), 'art' => (string)($in['art'] ?? ''), 'url' => trim((string)($in['url'] ?? '')),
            'modell' => trim((string)($in['modell'] ?? '')), 'modell_ton' => trim((string)($in['modell_ton'] ?? '')), 'schluessel' => trim((string)($in['schluessel'] ?? '')),
            'schluessel_entfernen' => ($in['schluessel_entfernen'] ?? false) === true, 'datenschutz' => ($in['datenschutz'] ?? false) === true];
        if (($in['denken'] ?? false) === true) $d['denken'] = true;
        // Eigener Server nur zu den Praxiszeiten (Wunsch des Nutzers 17.12.2026); geprüft wird in ki.py.
        if (($in['zeiten'] ?? '') === 'praxis') $d += ['zeiten' => 'praxis', 'vorlauf' => trim((string)($in['vorlauf'] ?? ''))];
        // MAC zum Wecken gilt auch bei „Immer“ (Knopf „Einschalten“)
        if (trim((string)($in['wol'] ?? '')) !== '') $d['wol'] = trim((string)$in['wol']);
        $plaetze = trim((string)($in['plaetze'] ?? ''));
        if ($plaetze !== '') {
            if (!preg_match('/^[1-8]$/D', $plaetze)) throw new Problem('Gleichzeitige Anfragen: eine Zahl von 1 bis 8.', 422);
            $d['plaetze'] = (int)$plaetze;
        }
        if ($d['id'] !== '' && !preg_match('/^[a-f0-9]{8}$/D', $d['id'])) throw new Problem('Unbekannter KI-Anbieter.', 422);
        // Ersatz bei Ausfall (Wunsch des Nutzers 22.12.2026)
        if (($e = trim((string)($in['ersatz'] ?? ''))) !== '') {
            if (!preg_match('/^[a-f0-9]{8}$/D', $e)) throw new Problem('Unbekannter Ersatz.', 422);
            if ($e === $d['id']) throw new Problem('Ein KI-Anbieter kann nicht sein eigener Ersatz sein.', 422);
            $nach = trim((string)($in['ersatz_nach'] ?? ''));
            if ($nach !== '' && !isset(KiSeite::ERSATZ_NACH[$nach])) throw new Problem('Ersatz nehmen nach: bitte eine der angebotenen Zeiten wählen.', 422);
            $d += ['ersatz' => $e, 'ersatz_nach' => $nach];
        }
        if (!isset(KiSeite::ARTEN[$d['art']])) throw new Problem('Bitte die Art des Anbieters wählen.', 422);
        $d = KiSeite::vorgaben($d);
        if ($d['modell'] === '') throw new Problem('Modell für Texte fehlt.', 422);
        $this->write(['action' => 'ki', 'daten' => $d, 'wer' => ['login' => (string)($wer['login'] ?? ''), 'name' => (string)($wer['name'] ?? '')]]);
    }

    private static function rechnerHost(string $host): string {
        if (!preg_match('/^[a-z0-9][a-z0-9.\-:\[\]]{0,252}$/D', $host)) throw new Problem('Unbekannter KI-Rechner.', 422);
        return $host;
    }

    /** KI-Rechner nach Praxisende automatisch herunterfahren (geprüft in ki.py). */
    public function kiRechner(string $host, bool $aus): void {
        $this->write(['action' => 'ki-rechner', 'host' => self::rechnerHost($host), 'aus' => $aus]);
    }

    /** Von Hand ein- oder ausschalten; der KI-Dienst führt aus (Wake-on-LAN bzw. SSH). */
    public function kiRechnerBefehl(string $host, string $tun): void {
        if (!in_array($tun, ['ein', 'aus'], true)) throw new Problem('Unbekannter Befehl.', 422);
        $this->write(['action' => 'ki-rechner-befehl', 'host' => self::rechnerHost($host), 'tun' => $tun]);
    }

    /** ['schluessel' => öffentlicher Schlüssel, 'nutzer' => …, 'rechner' => [Adresse => Stand]] oder leer. */
    public function kiRechnerStand(): array {
        $d = json_decode((string)@file_get_contents(self::$kiRechner), true);
        return is_array($d) ? $d : [];
    }

    /**
     * Aufträge, die auf die KI warten (Stand des KI-Dienstes, ohne Inhalte; älter als zehn Minuten = Dienst läuft nicht, dann nichts):
     * [Anbieter-Kennung => ['n', 'seit', 'grund' => aus|schlaeft|grenze|stunde|fehler|beschaeftigt, 'ab']].
     */
    public function kiSchlange(): array {
        $d = json_decode((string)@file_get_contents(dirname(self::$kiStand) . '/schlange.json'), true);
        if (!is_array($d) || (int)($d['zeit'] ?? 0) < time() - 600) return [];
        $out = [];
        foreach ((array)($d['anbieter'] ?? []) as $id => $x) {
            if (is_array($x) && (int)($x['n'] ?? 0) > 0) $out[(string)$id] = ['n' => (int)$x['n'], 'seit' => (int)($x['seit'] ?? 0), 'grund' => (string)($x['grund'] ?? ''), 'ab' => (int)($x['ab'] ?? 0)];
        }
        return $out;
    }

    /** Welcher Ersatz gerade einspringt (Stand des KI-Dienstes): [Kennung des ausgefallenen Anbieters => ['id' => Kennung des Ersatzes, 'seit']]. */
    public function kiErsatz(): array {
        $d = json_decode((string)@file_get_contents(dirname(self::$kiStand) . '/schlange.json'), true);
        if (!is_array($d) || (int)($d['zeit'] ?? 0) < time() - 600) return [];
        $out = [];
        foreach ((array)($d['ersatz'] ?? []) as $id => $x) if (is_array($x) && is_string($x['id'] ?? null)) $out[(string)$id] = ['id' => $x['id'], 'seit' => (int)($x['seit'] ?? 0)];
        return $out;
    }

    public function removeKi(string $id): void {
        if (!preg_match('/^[a-f0-9]{8}$/D', $id)) throw new Problem('Unbekannter KI-Anbieter.', 422);
        $this->write(['action' => 'ki-entfernen', 'id' => $id]);
    }

    /** Ein Modul an die erste Stelle der Reihenfolge setzen (wer bei der KI zuerst bedient wird). */
    public function kiVorrang(string $modul): void {
        if (!preg_match('/^[a-z][a-z0-9-]{1,30}$/D', $modul)) throw new Problem('Unbekanntes Modul.', 422);
        $st = $this->status();
        $module = [];
        foreach ($st['nutzung'] as $u) if (($u['verbindung'] ?? '') === 'ki') $module[] = (string)$u['modul'];
        if (!in_array($modul, $module, true)) throw new Problem('Dieses Modul nutzt die KI-Verbindung nicht.', 422);
        $folge = KiSeite::folge(array_values(array_filter((array)($st['ki']['vorrang'] ?? []), 'is_string')), $module);
        $this->write(['action' => 'ki-vorrang', 'module' => [$modul, ...array_values(array_diff($folge, [$modul]))]]);
    }

    public function saveT2med(array $in): void {
        $launch = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($in['launch_urls'] ?? ''))), fn($u) => $u !== ''));
        $d = ['base_url' => trim((string)($in['base_url'] ?? '')), 'launch_urls' => $launch, 'api_key' => (string)($in['api_key'] ?? ''), 'pin' => ($in['pin'] ?? false) === true];
        if (($in['api_key_entfernen'] ?? false) === true) $d['api_key_entfernen'] = true;
        if (trim((string)($in['ca_pem'] ?? '')) !== '' || ($in['ca_entfernen'] ?? false) === true) $d['ca_pem'] = trim((string)($in['ca_pem'] ?? ''));
        if (!preg_match('#^https://#', $d['base_url'])) throw new Problem('Adresse des FHIR-Servers: bitte mit https:// angeben.', 422);
        $this->write(['action' => 't2med', 'daten' => $d]);
    }

    /**
     * Anmeldung ohne Aufruf aus der Akte (OAuth Device Flow, vorbereitet): Client-ID und Client-Secret aus T2med, Adresse des
     * Anmeldeservers freiwillig. Leeres Secret = unverändert. Gespeichert und geprüft wird im root-Dienst (t2med_geraet.py).
     */
    public function saveT2medGeraet(array $in): void {
        $cid = trim((string)($in['client_id'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9._-]{1,200}$/D', $cid)) throw new Problem('Client-ID: nur Buchstaben, Ziffern, Punkt, Binde- und Unterstrich.', 422);
        $url = trim((string)($in['auth_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https://#', $url)) throw new Problem('Adresse des Anmeldeservers: bitte mit https:// angeben oder leer lassen.', 422);
        foreach (['lanr' => 'LANR', 'bsnr' => 'BSNR'] as $feld => $name) {
            $in[$feld] = trim((string)($in[$feld] ?? ''));
            if ($in[$feld] !== '' && !preg_match('/^\d{9}$/D', $in[$feld])) throw new Problem($name . ': neun Ziffern.', 422);
        }
        $d = ['client_id' => $cid, 'client_secret' => (string)($in['client_secret'] ?? ''), 'auth_url' => $url, 'lanr' => $in['lanr'], 'bsnr' => $in['bsnr']];
        if (($in['client_secret_entfernen'] ?? false) === true) $d['client_secret_entfernen'] = true;
        $this->write(['action' => 't2med-geraet', 'daten' => $d]);
    }

    /** Device Flow: Zertifikat des Anmeldeservers abrufen bzw. nach Prüfung des Fingerabdrucks fest hinterlegen. */
    public function t2medGeraetZertifikat(string $fingerabdruck = ''): void {
        if ($fingerabdruck === '') { $this->write(['action' => 't2med-geraet-zertifikat-holen']); return; }
        if (!preg_match('/^[0-9a-f]{64}$/D', $fingerabdruck)) throw new Problem('Fingerabdruck ungültig.', 422);
        $this->write(['action' => 't2med-geraet-zertifikat-uebernehmen', 'fingerprint' => $fingerabdruck]);
    }

    /** Device Flow: 'starten' (Code anfordern), 'pruefen' (Bestätigung abfragen), 'trennen' (Anmeldung beenden), 'entfernen'. */
    public function t2medGeraet(string $was): void {
        match ($was) {
            'starten', 'pruefen', 'trennen' => $this->write(['action' => 't2med-geraet-' . $was]),
            'entfernen' => $this->write(['action' => 't2med-geraet', 'loeschen' => true]),
            default => throw new Problem('Unbekannte Aktion.', 422),
        };
    }

    public function saveLetterxpress(array $in): void {
        $this->write(['action' => 'letterxpress', 'daten' => ['username' => trim((string)($in['username'] ?? '')), 'api_key' => trim((string)($in['api_key'] ?? '')),
            'modus' => ($in['modus'] ?? '') === 'live' ? 'live' : 'test']]);
    }

    /** Monatsgrenzen für SMS, Briefe und KI (0 = ohne), Warnung ab Prozent, Empfänger der Warn-E-Mail; prüft der root-Dienst (grenzen.py). */
    public function saveGrenzen(array $in): void {
        $d = [];
        foreach (['sms', 'briefe', 'ki', 'warnung'] as $k) {
            $v = trim((string)($in[$k] ?? ''));
            if ($v !== '' && !preg_match('/^\d{1,7}$/D', $v)) throw new Problem('Bitte ganze Zahlen eintragen (0 = ohne Grenze).', 422);
            $d[$k] = $v;
        }
        $w = $d['warnung'] === '' ? 80 : (int)$d['warnung'];
        if ($w < 50 || $w > 99) throw new Problem('Warnung: eine Zahl von 50 bis 99 (Prozent).', 422);
        $mail = trim((string)($in['mail'] ?? ''));
        if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) throw new Problem('E-Mail-Adresse für die Warnung ist ungültig.', 422);
        $gut = [];
        foreach (['guthaben_sms', 'guthaben_briefe'] as $k) {
            $v = trim((string)($in[$k] ?? ''));
            if ($v !== '' && (!preg_match('/^\d{1,5}$/D', $v) || (int)$v > 10000)) throw new Problem('Guthaben: bitte einen Betrag in ganzen Euro von 0 bis 10000 eintragen (0 = nie warnen).', 422);
            $gut[$k] = $v;
        }
        $this->write(['action' => 'grenzen', 'daten' => ['sms' => $d['sms'], 'briefe' => $d['briefe'], 'ki' => $d['ki'], 'warnung' => (string)$w, 'mail' => $mail] + $gut]);
    }

    /** Guthaben unter der eingestellten Schwelle (Wunsch des Nutzers 19.12.2026): Verbindung → [name, wert, schwelle, zeit]; geprüft einmal am Tag vom root-Dienst.
     *  @return array<string,array{name:string,wert:float,schwelle:int,zeit:int}> */
    public function guthabenNiedrig(?array $st = null): array {
        $st ??= $this->status();
        $out = [];
        foreach (['sms' => ['guthaben_sms', 'seven.io'], 'letterxpress' => ['guthaben_briefe', 'Letterxpress']] as $key => [$feld, $name]) {
            $schwelle = (int)($st['grenzen'][$feld] ?? 0);
            $g = $st['guthaben'][$key] ?? null;
            if ($schwelle <= 0 || empty($st[$key]) || !is_array($g) || !isset($g['wert']) || !is_numeric($g['wert']) || (float)$g['wert'] >= $schwelle) continue;
            $out[$key] = ['name' => $name, 'wert' => (float)$g['wert'], 'schwelle' => $schwelle, 'zeit' => (int)($g['zeit'] ?? 0)];
        }
        return $out;
    }

    /** Verbrauch in diesem Monat: ['sms' => n, 'ki' => n] aus den Ständen der Dienste (nur Zahlen; Briefe zählt die Kasse). */
    public function verbrauch(): array {
        $m = date('Y-m');
        $n = json_decode((string)@file_get_contents(dirname(self::$nachrichtenStand) . '/monat.json'), true);
        $k = json_decode((string)@file_get_contents(dirname(self::$kiStand) . '/monat.json'), true);
        return ['sms' => is_array($n) && ($n['monat'] ?? '') === $m ? (int)($n['sms'] ?? 0) : 0, 'ki' => is_array($k) && ($k['monat'] ?? '') === $m ? (int)($k['anzahl'] ?? 0) : 0];
    }

    public function saveUebersetzung(array $in): void {
        $this->write(['action' => 'uebersetzung', 'daten' => ['api_key' => trim((string)($in['api_key'] ?? ''))]]);
    }

    /** Lokale Übersetzung (LibreTranslate) einrichten bzw. Sprachen ändern; der root-Dienst lädt Programme und Modelle (einige Minuten). */
    public function saveUebersetzungLokal(array $sprachen): void {
        $sprachen = array_values(array_unique(array_filter(array_map('strval', $sprachen), static fn($s) => preg_match('/^[a-z]{2}$/D', $s) === 1)));
        $this->write(['action' => 'uebersetzung_lokal', 'daten' => ['sprachen' => $sprachen]]);
    }

    /** Virenschutz (ClamAV) einrichten oder entfernen; der root-Dienst lädt Programm und Signaturen (einige Minuten). */
    public function virenschutz(bool $entfernen): void {
        $this->write(['action' => 'virenschutz', 'daten' => ['entfernen' => $entfernen]]);
    }

    public function removeUebersetzungLokal(): void {
        $this->write(['action' => 'uebersetzung_lokal', 'daten' => ['entfernen' => true]]);
    }

    private const GMAIL_KEY = 'gmail_offen';

    /** Schritt 1 der Gmail-Anmeldung: Client-ID und Absender merken, Zustandswert für die Rückleitung erzeugen. */
    public function gmailStart(string $clientId, string $sender): void {
        $clientId = trim($clientId); $sender = trim($sender);
        if (!preg_match('/^[A-Za-z0-9._-]{10,200}$/D', $clientId)) throw new Problem('Client-ID ungültig (sie endet meist auf .apps.googleusercontent.com).', 422);
        if (!filter_var($sender, FILTER_VALIDATE_EMAIL) || strlen($sender) > 254) throw new Problem('Absender: bitte die Gmail-Adresse eingeben, mit der Sie sich anmelden.', 422);
        $this->db->store(self::GMAIL_KEY, json_encode(['client_id' => $clientId, 'absender' => $sender, 'state' => bin2hex(random_bytes(16)), 'bis' => time() + 1800], JSON_THROW_ON_ERROR));
    }

    /** Laufende Anmeldung (30 Minuten gültig) oder null. */
    public function gmailPending(): ?array {
        $d = json_decode((string)$this->db->setting(self::GMAIL_KEY), true);
        return is_array($d) && ($d['bis'] ?? 0) > time() && is_string($d['state'] ?? null) ? $d : null;
    }

    public function gmailUrl(array $pending): string {
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(['client_id' => $pending['client_id'], 'redirect_uri' => 'http://localhost', 'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/gmail.send', 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $pending['state'], 'login_hint' => $pending['absender']], '', '&', PHP_QUERY_RFC3986);
    }

    /** Schritt 2: Adresse aus der Browserleiste (http://localhost/?code=…&state=…) prüfen und den Code an den root-Dienst geben. */
    public function saveGmail(string $secret, string $pasted): void {
        $p = $this->gmailPending();
        if (!$p) throw new Problem('Die Anmeldung ist abgelaufen oder nicht gestartet. Bitte bei Schritt 1 neu beginnen.', 409);
        $query = [];
        parse_str((string)parse_url(trim($pasted), PHP_URL_QUERY), $query);
        if (isset($query['error'])) throw new Problem('Google meldet: ' . preg_replace('/[^A-Za-z0-9_ .-]/', '', (string)$query['error']) . '. Bitte Schritt 1 wiederholen.', 422);
        $code = (string)($query['code'] ?? '');
        if ($code === '' || !hash_equals($p['state'], (string)($query['state'] ?? ''))) throw new Problem('In der Adresse fehlt der Code, oder sie gehört zu einer anderen Anmeldung. Bitte die ganze Adresse aus der Browserleiste einfügen (beginnt mit http://localhost/?state=…).', 422);
        $this->write(['action' => 'gmail', 'daten' => ['client_id' => $p['client_id'], 'client_secret' => trim($secret), 'absender' => $p['absender'], 'code' => $code]]);
        $this->db->store(self::GMAIL_KEY, '');
    }

    /** Praxislogo für den Briefkopf (PNG/JPEG als Base64) an die Module verteilen lassen; leer = entfernen. */
    public function saveBriefkopf(string $typ, string $base64): void {
        $this->write(['action' => 'briefkopf', 'daten' => $base64 === '' ? ['entfernen' => true] : ['typ' => $typ, 'daten' => $base64]]);
    }

    /** Zugang je Modul zu T2med (FHIR mit/ohne Aufruf oder GDT); geprüft und verteilt im root-Dienst. */
    public function saveT2medZugang(array $zugang, bool $grau = false): void { $this->write(['action' => 't2med-zugang', 'daten' => $zugang] + ($grau ? ['grau' => true] : [])); }

    /** Medikationsplan und Impfungen aus der Akte (AkteLesen): Schalter, Datum der Freigabe, Testpatienten; geprüft im root-Dienst. */
    /** T2med-API mit dem Code des Herausgebers freischalten. Geprüft wird im root-Dienst; der Code steht nur in der Auftragsdatei, die er sofort löscht. */
    public function t2medApiFrei(string $code): void {
        if (trim($code) === '' || strlen($code) > 100) throw new Problem('Bitte den Code eingeben.', 422);
        $this->write(['action' => 't2med-api', 'code' => trim($code)]);
    }

    public function t2medApiSperren(): void { $this->write(['action' => 't2med-api', 'sperren' => true]); }

    public function saveT2medAkte(array $d): void { $this->write(['action' => 't2med-akte', 'daten' => $d]); }

    /** Rückfrage vor dem Ändern von Kontaktdaten in T2med (gilt für alle Module); vermerkt wird, wer sie wann aus- oder eingeschaltet hat. */
    public function saveT2medKontakt(bool $rueckfrage, string $wer): void { $this->write(['action' => 't2med-kontakt', 'daten' => ['rueckfrage' => $rueckfrage, 'wer' => mb_substr($wer, 0, 80)]]); }

    /** Öffnungszeiten (fertig ausgerechnetes Paket aus Zeiten::paket) an die Module verteilen lassen. */
    public function saveZeiten(array $paket): void { $this->write(['action' => 'zeiten', 'daten' => $paket]); }

    /** Löschfristen (Paket aus Fristen::paket) an alle Module verteilen lassen. */
    public function saveFristen(array $paket): void { $this->write(['action' => 'fristen', 'daten' => $paket]); }

    /** Texte und Signatur (Paket aus Texte::paket) an die Module verteilen lassen. */
    public function saveTexte(array $paket): void { $this->write(['action' => 'texte', 'daten' => $paket]); }

    // ---- Google-Unternehmensprofil (wie Gmail: eigener Client der Praxis, Code aus der Adresszeile) ------------------------
    private const GOOGLE_KEY = 'google_profil_offen';

    public function googleStart(string $clientId): void {
        $clientId = trim($clientId);
        if (!preg_match('/^[A-Za-z0-9._-]{10,200}$/D', $clientId)) throw new Problem('Client-ID ungültig (sie endet meist auf .apps.googleusercontent.com).', 422);
        $this->db->store(self::GOOGLE_KEY, json_encode(['client_id' => $clientId, 'state' => bin2hex(random_bytes(16)), 'bis' => time() + 1800], JSON_THROW_ON_ERROR));
    }

    public function googlePending(): ?array {
        $d = json_decode((string)$this->db->setting(self::GOOGLE_KEY), true);
        return is_array($d) && ($d['bis'] ?? 0) > time() && is_string($d['state'] ?? null) ? $d : null;
    }

    public function googleUrl(array $pending): string {
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(['client_id' => $pending['client_id'], 'redirect_uri' => 'http://localhost', 'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/business.manage', 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $pending['state']], '', '&', PHP_QUERY_RFC3986);
    }

    public function saveGoogle(string $secret, string $pasted): void {
        $p = $this->googlePending();
        if (!$p) throw new Problem('Die Anmeldung ist abgelaufen oder nicht gestartet. Bitte bei Schritt 1 neu beginnen.', 409);
        $query = [];
        parse_str((string)parse_url(trim($pasted), PHP_URL_QUERY), $query);
        if (isset($query['error'])) throw new Problem('Google meldet: ' . preg_replace('/[^A-Za-z0-9_ .-]/', '', (string)$query['error']) . '. Bitte Schritt 1 wiederholen.', 422);
        $code = (string)($query['code'] ?? '');
        if ($code === '' || !hash_equals($p['state'], (string)($query['state'] ?? ''))) throw new Problem('In der Adresse fehlt der Code, oder sie gehört zu einer anderen Anmeldung. Bitte die ganze Adresse aus der Browserleiste einfügen (beginnt mit http://localhost/?state=…).', 422);
        $this->write(['action' => 'google', 'daten' => ['client_id' => $p['client_id'], 'client_secret' => trim($secret), 'code' => $code]]);
        $this->db->store(self::GOOGLE_KEY, '');
    }

    public function googleOrt(string $ort, bool $regular, bool $special): void {
        if (!preg_match('#^locations/[0-9]{1,30}$#D', $ort)) throw new Problem('Bitte einen Standort wählen.', 422);
        $this->write(['action' => 'google-ort', 'daten' => ['ort' => $ort, 'regular' => $regular, 'special' => $special]]);
    }

    /** Jetzt übertragen bzw. ($orte) die Standorte neu laden. */
    public function googleSync(bool $orte = false): void { $this->write(['action' => 'google-sync', 'orte' => $orte]); }

    /** Eigenes Gerät mit SIM-Karte (Handy oder USB-Stick); geprüft wird im root-Dienst (sms_geraet.py). */
    public function saveSmsGeraet(array $in): void { $this->write(['action' => 'sms-geraet', 'daten' => $in]); }

    /** Programme für den USB-Stick laden (sms_stick.py). */
    public function smsStick(): void { $this->write(['action' => 'sms-stick', 'daten' => []]); }

    public function saveSms(array $in): void {
        $this->write(['action' => 'sms', 'daten' => ['api_key' => trim((string)($in['api_key'] ?? '')), 'absender' => trim((string)($in['absender'] ?? ''))]]);
    }

    /** Handynummer im internationalen Format (+491701234567); aus 0170… wird +49170…. */
    public static function phone(string $raw): string {
        $n = preg_replace('/[\s\/()-]+/', '', trim($raw)) ?? '';
        if (str_starts_with($n, '00')) $n = '+' . substr($n, 2);
        elseif (str_starts_with($n, '0')) $n = '+49' . substr($n, 1);
        if (!self::mobil($n)) throw new Problem('Bitte eine gültige Handynummer eingeben: +491701234567 oder 01701234567.', 422);
        return $n;
    }

    /** Internationale Nummer, die der Form nach ein Handy sein kann: deutsche nur mit Mobilvorwahl 015x/016x/017x, ausländische werden nicht beurteilt. */
    public static function mobil(string $n): bool {
        return preg_match('/^\+[1-9][0-9]{7,14}$/D', $n) === 1 && (!str_starts_with($n, '+49') || preg_match('/^\+491[567][0-9]{7,10}$/D', $n) === 1);
    }

    public function testSms(string $to): void { $this->write(['action' => 'pruefen', 'art' => 'testsms', 'an' => self::phone($to)]); }

    /** Eine SMS über die zentrale Verbindung verschicken (der root-Dienst sendet; der Text darf einen Code enthalten, die Anfrage ist nur für ph-core und root lesbar). */
    public function sendSms(string $to, string $text): void { $this->write(['action' => 'sms-senden', 'an' => self::phone($to), 'text' => $text]); }

    /** Eine E-Mail über die zentrale Verbindung verschicken (Bestätigungs- und Zurücksetzen-Links; der root-Dienst sendet). */
    public function sendMail(string $to, string $subject, string $text): void {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || strlen($to) > 254) throw new Problem('Bitte eine gültige E-Mail-Adresse eingeben.', 422);
        $this->write(['action' => 'mail-senden', 'an' => $to, 'betreff' => $subject, 'text' => $text]);
    }

    /** Kennung eines Zugangs: '' (neu), „haupt“ (erste E-Mail-Verbindung) oder 8 Hex-Zeichen. */
    private static function kennung(string $id): string {
        if ($id !== '' && $id !== 'haupt' && !preg_match('/^[0-9a-f]{8}$/D', $id)) throw new Problem('Die E-Mail-Adresse gibt es nicht mehr. Bitte die Seite neu laden.', 422);
        return $id;
    }

    /** Eine E-Mail-Adresse mit einer Anmeldung zum Senden und/oder Empfangen speichern; der Dienst prüft danach gleich die Verbindung. */
    public function saveMailAdresse(array $in): void {
        $t = fn(string $k): string => trim((string)($in[$k] ?? ''));
        $senden = ($in['senden'] ?? false) === true;
        $empfangen = ($in['empfangen'] ?? false) === true;
        if ($senden && $t('port') !== '' && !ctype_digit($t('port'))) throw new Problem('Senden: Port bitte als Zahl angeben (meist 587 oder 465).', 422);
        if ($empfangen && !ctype_digit($t('e_port'))) throw new Problem('Empfangen: Port bitte als Zahl angeben (meist 993).', 422);
        $this->write(['action' => 'mail-adresse', 'daten' => ['konto' => self::kennung($t('konto')), 'fach' => self::kennung($t('fach')), 'adresse' => $t('adresse'), 'benutzer' => $t('benutzer'),
            'passwort' => (string)($in['passwort'] ?? ''), 'senden' => $senden, 'host' => $t('host'), 'port' => (int)$t('port'), 'sicherheit' => $t('sicherheit'), 'empfangen' => $empfangen,
            'empfang' => ['protokoll' => $t('e_protokoll'), 'host' => $t('e_host'), 'port' => (int)$t('e_port'), 'sicher' => $t('e_sicher'), 'ordner' => $t('e_ordner'),
                'eigen' => ($in['eigen'] ?? false) === true, 'nutzer' => $t('e_nutzer'), 'passwort' => (string)($in['e_passwort'] ?? ''), 'alles' => ($in['alles'] ?? false) === true]]]);
    }

    public function removeMailAdresse(string $konto, string $fach): void { $this->write(['action' => 'mail-adresse-entfernen', 'konto' => self::kennung($konto), 'fach' => self::kennung($fach)]); }

    public function testMailAdresse(string $konto, string $fach): void { $this->write(['action' => 'mail-pruefen', 'konto' => self::kennung($konto), 'fach' => self::kennung($fach)]); }

    /** KIM-Konto (Clientmodul im Praxisnetz) anlegen oder ändern; $in['id'] leer = neu. */
    public function saveKim(array $in): void {
        $d = [];
        foreach (['id', 'adresse', 'host', 'port', 'sicher', 'fachdienst', 'mandant', 'client', 'platz', 'smtp_port', 'smtp_fachdienst'] as $k) $d[$k] = trim((string)($in[$k] ?? ''));
        self::kennung($d['id']);
        foreach (['an', 'ohne_passwort', 'alles'] as $k) $d[$k] = ($in[$k] ?? false) === true;
        $this->write(['action' => 'kim', 'daten' => $d + ['passwort' => (string)($in['passwort'] ?? '')]]);
    }

    /** Konnektor für die Suche im KIM-Verzeichnis speichern; $in['p12'] = Client-Zertifikat als base64 (leer = unverändert). */
    public function saveKimKonnektor(array $in): void {
        $d = [];
        foreach (['host', 'port', 'sicher'] as $k) $d[$k] = trim((string)($in[$k] ?? ''));
        $p12 = (string)($in['p12'] ?? '');
        if (strlen($p12) > self::P12_MAX || !preg_match('#^[A-Za-z0-9+/]*={0,2}$#D', $p12)) throw new Problem('Das Client-Zertifikat ist zu groß oder unlesbar. Bitte die .p12-Datei aus dem Konnektor wählen (höchstens 64 KB).', 422);
        if ($p12 === '' && (string)($in['kennwort'] ?? '') !== '') throw new Problem('Zum Kennwort fehlt die .p12-Datei des Client-Zertifikats.', 422);
        $this->write(['action' => 'kim-konnektor', 'daten' => $d + ['p12' => $p12, 'kennwort' => $p12 === '' ? '' : (string)($in['kennwort'] ?? ''), 'client_entfernen' => ($in['client_entfernen'] ?? false) === true]]);
    }

    /** Konnektor prüfen, entfernen oder sein Zertifikat bestätigen ('' = vergessen). */
    public function kimKonnektor(string $was, string $abdruck = ''): void {
        if (!in_array($was, ['kim-konnektor-pruefen', 'kim-konnektor-zertifikat', 'kim-konnektor-entfernen'], true)) throw new Problem('Unbekannte Aktion.', 422);
        if ($abdruck !== '' && !preg_match('/^[0-9a-f]{64}$/D', $abdruck)) throw new Problem('Abdruck des Zertifikats ungültig.', 422);
        $this->write(['action' => $was] + ($was === 'kim-konnektor-zertifikat' ? ['abdruck' => $abdruck] : []));
    }

    /** Postfach entfernen, prüfen oder sein Zertifikat bestätigen ('' = vergessen). */
    public function postfach(string $was, string $id, string $abdruck = ''): void {
        if (!in_array($was, ['postfach-entfernen', 'postfach-offen-erledigt', 'postfach-pruefen', 'postfach-zertifikat', 'kim-testnachricht'], true) || !preg_match('/^[0-9a-f]{8}$/D', $id)) throw new Problem('Das Postfach gibt es nicht mehr. Bitte die Seite neu laden.', 422);
        if ($abdruck !== '' && !preg_match('/^[0-9a-f]{64}$/D', $abdruck)) throw new Problem('Abdruck des Zertifikats ungültig.', 422);
        $this->write(['action' => $was, 'id' => $id] + ($was === 'postfach-zertifikat' ? ['abdruck' => $abdruck] : []));
    }

    /** Welche Adresse verschickt was: $system und je Modul-ID eine Kennung ('' = die erste E-Mail-Verbindung). */
    public function saveMailWahl(string $system, array $module): void {
        $ok = fn(mixed $k) => is_string($k) && preg_match('/^[0-9a-f]{8}$/D', $k);
        $m = [];
        foreach ($module as $mid => $k) if (is_string($mid) && preg_match('/^[a-z][a-z0-9_-]{0,30}$/D', $mid) && $ok($k)) $m[$mid] = $k;
        $this->write(['action' => 'mail-wahl', 'daten' => ['system' => $ok($system) ? $system : '', 'module' => (object)$m]]);
    }

    public function saveTarget(array $in): void {
        $art = (string)($in['art'] ?? '');
        $d = ['id' => trim((string)($in['id'] ?? '')), 'name' => trim((string)($in['name'] ?? '')), 'art' => $art, 'host' => trim((string)($in['host'] ?? '')),
            'ordner' => trim((string)($in['ordner'] ?? '')), 'benutzer' => trim((string)($in['benutzer'] ?? ''))];
        if ($art === 'smb') $d += ['freigabe' => trim((string)($in['freigabe'] ?? '')), 'passwort' => (string)($in['passwort'] ?? ''),
            'domaene' => trim((string)($in['domaene'] ?? '')), 'gast' => ($in['gast'] ?? false) === true];
        elseif ($art === 'sftp') {
            $port = (string)($in['port'] ?? '22');
            if (!ctype_digit($port)) throw new Problem('Port: bitte eine Zahl angeben.', 422);
            $d['port'] = (int)$port;
        } else throw new Problem('Art: SMB oder SFTP.', 422);
        $this->write(['action' => 'ziel', 'daten' => $d]);
    }

    /** Liegengebliebenes eines Moduls: Aufgegebenes (erneut, loeschen) bzw. Wartendes (jetzt = ohne Pause versuchen, verwerfen = löschen, was über einen Tag wartet). */
    public function ablageAufgegeben(string $tun, string $modul): void {
        if (!in_array($tun, ['erneut', 'loeschen', 'jetzt', 'verwerfen'], true) || !preg_match('/^[a-z][a-z0-9-]{1,28}$/', $modul)) throw new Problem('Unbekannte Auswahl.', 422);
        $this->write(['action' => 'ablage-aufgegeben', 'tun' => $tun, 'modul' => $modul]);
    }

    /** Was noch auf dem Server liegt: ['wartend' => [Modul => ['zahl', 'bytes', 'seit', 'meldung']], 'aufgegeben' => …] (Stand des Dienstes ph-ablage). */
    public function ablageLiegt(): array {
        $d = json_decode((string)@file_get_contents(self::$ablageStand), true);
        $out = ['wartend' => [], 'aufgegeben' => []];
        foreach ($out as $art => $_) foreach (is_array($d) && is_array($d[$art] ?? null) ? $d[$art] : [] as $modul => $x) {
            if (is_array($x) && preg_match('/^[a-z][a-z0-9-]{1,28}$/', (string)$modul)) {
                $out[$art][(string)$modul] = ['zahl' => (int)($x['zahl'] ?? 0), 'bytes' => (float)($x['bytes'] ?? 0), 'seit' => (int)($x['seit'] ?? 0),
                    'meldung' => is_string($x['meldung'] ?? null) ? mb_substr($x['meldung'], 0, 200) : ''];
            }
        }
        return $out;
    }

    public function removeTarget(string $id): void { $this->write(['action' => 'ziel-loeschen', 'id' => $id]); }

    public function remove(string $what): void {
        if (!in_array($what, ['t2med', 'mail', 'sms', 'sms-geraet', 'letterxpress', 'uebersetzung', 'google'], true)) throw new Problem('Unbekannte Verbindung.', 422);
        $this->write(['action' => $what, 'loeschen' => true]);
    }

    public function testMail(string $to, string $konto = ''): void {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || strlen($to) > 254) throw new Problem('Bitte eine gültige Empfängeradresse eingeben.', 422);
        $this->write(['action' => 'pruefen', 'art' => 'testmail', 'an' => $to] + (self::kennung($konto) !== '' ? ['id' => $konto] : []));
    }

    public function test(string $art, string $id = ''): void {
        if (!in_array($art, ['t2med', 'mail', 'sms', 'sms-geraet', 'letterxpress', 'uebersetzung', 'guthaben', 'ziel', 'ki'], true)) throw new Problem('Unbekannte Prüfung.', 422);
        $this->write(['action' => 'pruefen', 'art' => $art, 'id' => $id]);
    }

    public function fetchCertificate(): void { $this->write(['action' => 'zertifikat-holen']); }

    public function acceptCertificate(string $fingerprint): void { $this->write(['action' => 'zertifikat-uebernehmen', 'fingerprint' => $fingerprint]); }

    public function fetchHostkey(string $id): void { $this->write(['action' => 'hostkey-holen', 'id' => $id]); }

    public function acceptHostkey(string $id, string $fingerprint): void { $this->write(['action' => 'hostkey-uebernehmen', 'id' => $id, 'fingerprint' => $fingerprint]); }

    /** Höchstzahl wartender Aufträge; darüber nimmt die Weboberfläche nichts mehr an (der Dienst läuft dann offenbar nicht). */
    public const MAX_WARTEND = 40;

    /** Führt der root-Dienst gerade einen Auftrag aus (Marke „arbeitet.json“, höchstens 3 Minuten alt – danach gilt sie als liegengeblieben)? */
    public function arbeitet(): bool {
        $d = json_decode((string)@file_get_contents(self::$state . '/arbeitet.json'), true);
        return is_array($d) && is_int($d['seit'] ?? null) && $d['seit'] > time() - 180;
    }

    /**
     * Wartende Aufträge an den root-Dienst (älteste zuerst). Je Auftrag eine eigene Datei „verbindungen-<Zeit>-<Zufall>.json“:
     * Mail, SMS-Code und Einstellungen überschreiben sich so nicht.
     * @return list<string>
     */
    public function wartend(): array {
        $dir = $this->db->directory . '/anfragen';
        $out = [];
        foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $n) {
            if (preg_match('/^verbindungen-\d{1,20}-[0-9a-f]{8,32}\.json$/D', $n)) $out[] = $dir . '/' . $n;
        }
        sort($out);          // die Zeit steht im Namen
        return $out;
    }

    private function write(array $request): void {
        if (!is_file(self::$unit)) throw new Problem('Der Dienst für Verbindungen ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).', 503);
        $dir = $this->db->directory . '/anfragen';
        if (!is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        if (count($this->wartend()) >= self::MAX_WARTEND) throw new Problem('Es warten noch zu viele Aufträge. Bitte kurz warten und erneut versuchen.', 503);
        $tmp = $dir . '/.verbindungen.' . bin2hex(random_bytes(8));
        $fh = fopen($tmp, 'x');
        if (!$fh) throw new Problem('Anfrage konnte nicht gespeichert werden.', 500);
        chmod($tmp, 0600);   // enthält ggf. Passwörter: nur ph-core und root
        $ok = fwrite($fh, json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) !== false;
        $ok = fclose($fh) && $ok;
        // Eindeutiger Name (Zeit in Mikrosekunden für die Reihenfolge, dazu Zufall): rename ersetzt nie einen fremden Auftrag.
        $ziel = sprintf('%s/verbindungen-%016d-%s.json', $dir, (int)(microtime(true) * 1000000), bin2hex(random_bytes(8)));
        if (!$ok || file_exists($ziel) || !rename($tmp, $ziel)) { @unlink($tmp); throw new Problem('Anfrage konnte nicht gespeichert werden.', 500); }
    }
}
