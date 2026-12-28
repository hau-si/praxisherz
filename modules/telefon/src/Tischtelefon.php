<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Festes IP-Telefon am Platz: annehmen, ablehnen und auflegen per Klick am PC; gesprochen wird am Tischtelefon.
 *
 * Welcher Anruf gemeint ist, bestimmt immer der Server: Arbeitsplatz → Telefon dieses Arbeitsplatzes → dessen laufender Kanal, bei jedem Klick frisch
 * aus der Anlage. Der PC kennt nur eine Kennung (Prüfsumme) und kann damit höchstens den Anruf treffen, den er gerade anzeigt.
 *
 * Annehmen: Die Anlage schickt dem Telefon den Auftrag „talk“ (SIP NOTIFY). Ob ein Telefon ihn kennt, hängt von Gerät und Firmware ab; deshalb gibt es
 * „Annehmen“ nur an Telefonen, bei denen die Probe geklappt hat (Feld `annehmen` der Nebenstelle = der Weg, der funktioniert hat; Vorgabe aus).
 */
final class Tischtelefon {
    /** Wege zum Annehmen in der Reihenfolge der Probe (gleich ANNEHMEN in lib/anlage.py). */
    public const WEGE = ['dialog', 'endpunkt', 'webmenue'];
    /** So lange (Sekunden) darf das Telefon brauchen, bis es nach dem Auftrag abnimmt. */
    public const FRIST = 2.0;
    /** Rechner als Telefon: Das Telefonfenster holt sich vor dem Annehmen erst das Mikrofon. */
    public const FRIST_PC = 5.0;
    /** @var callable|null Nur Tests: statt des Webmenüs des Telefons; bekommt Adresse und Passwort, liefert bool. */
    public static $webmenue = null;
    /** Nur Tests: Pause zwischen zwei Abfragen in Mikrosekunden. */
    public static int $takt = 150000;

    /** Gehört diese Nummer zu einem Tischtelefon (kein Rechner, keine Reserve)? Liefert die Nebenstelle oder null. */
    public static function nebenstelle(array $cfg, string $nr): ?array {
        foreach ($cfg['nebenstellen'] ?? [] as $n) if ((string)$n['nummer'] === $nr && $nr !== '') return ($n['pc'] ?? '') === '' ? $n : null;
        return null;
    }

    /** Tischtelefon des Arbeitsplatzes, an dem dieser Browser sitzt, oder null. */
    public static function hier(\PraxisherzModul $k, array $cfg): ?array { return self::nebenstelle($cfg, Anrufe::platzTelefon($k, $cfg)); }

    public static function annehmbar(array $n): bool { return in_array($n['annehmen'] ?? '', self::WEGE, true); }

    /** Kennung eines Anrufs für den PC (gleich anruf_id in lib/telefon-ereignisse). */
    public static function kennung(string $uniqueid): string { return substr(hash('sha256', 'tisch|' . $uniqueid), 0, 16); }

    /**
     * Laufende Anrufe je Telefon aus CoreShowChannels: lage klingelt | waehlt | gespraech, richtung ein | aus, nummer und Name der Gegenseite, Sekunden seit Beginn.
     * Der Kanalname bleibt weg (er geht nie an einen Browser). @return array<string, list<array>>
     */
    public static function anrufe(array $kanaele): array {
        $out = $schon = [];
        foreach ($kanaele as $c) {
            if (strtolower($c['event'] ?? '') !== 'coreshowchannel' || !preg_match('#^PJSIP/(\d{2,8})-#', (string)($c['channel'] ?? ''), $m)) continue;
            $zustand = strtolower((string)($c['channelstatedesc'] ?? ''));
            if (!in_array($zustand, ['up', 'ring', 'ringing', 'dialing', 'offhook', 'busy'], true)) continue;
            // Der erste Kanal einer Verbindung ist der, der sie begonnen hat: Dann hat dieses Telefon gewählt (auch beim Wählen vom PC)
            $aus = ($c['linkedid'] ?? '') !== '' && ($c['linkedid'] ?? '') === ($c['uniqueid'] ?? '');
            $gegen = (string)($c['connectedlinenum'] ?? '');
            $name = (string)($c['connectedlinename'] ?? '');
            if ($aus && (!preg_match('/^\+?\d{3,}$/D', $gegen) || $gegen === $m[1])) { $gegen = (string)($c['exten'] ?? ''); $name = ''; }
            $nummer = preg_match('/^\+?\d{2,30}$/D', $gegen) && $gegen !== $m[1] ? $gegen : '';
            $name = trim((string)preg_replace('/[\x00-\x1f\x7f]/', '', $name));
            if (in_array(strtolower($name), ['<unknown>', 'anonymous', 'unknown', strtolower($nummer)], true)) $name = '';
            $d = explode(':', (string)($c['duration'] ?? ''));
            $lage = in_array($zustand, ['up', 'busy'], true) ? ($aus && ($c['bridgeid'] ?? '') === '' ? 'waehlt' : 'gespraech') : ($zustand === 'ringing' ? 'klingelt' : 'waehlt');
            // Zwei Geräte unter einer Nummer klingeln beide: für den PC ist das ein Anruf
            if ($lage === 'klingelt' && ($c['linkedid'] ?? '') !== '' && isset($schon[$m[1] . '|' . $c['linkedid']])) continue;
            if ($lage === 'klingelt') $schon[$m[1] . '|' . ($c['linkedid'] ?? '')] = true;
            $out[$m[1]][] = ['kennung' => self::kennung((string)($c['uniqueid'] ?? '')), 'lage' => $lage, 'richtung' => $aus ? 'aus' : 'ein', 'nummer' => $nummer, 'name' => mb_substr($name, 0, 60),
                'sekunden' => count($d) === 3 ? (int)$d[0] * 3600 + (int)$d[1] * 60 + (int)$d[2] : 0];
        }
        return $out;
    }

    /** Stand für das Telefonfenster (gemeinsame Auskunft aller Browser, höchstens zwei Sekunden alt): Anrufe dieses Telefons, Gespräch zuerst. */
    public static function stand(\PraxisherzModul $k, array $cfg, array $n): array {
        $s = Anrufe::standGemerkt($k, $cfg);
        $a = [];
        $da = false;
        foreach ((array)($s['telefone'] ?? []) as $t) if ((string)$t['nummer'] === (string)$n['nummer']) { $a = (array)($t['anrufe'] ?? []); $da = $t['art'] !== 'aus'; }
        usort($a, static fn(array $x, array $y): int => ($x['lage'] === 'klingelt') <=> ($y['lage'] === 'klingelt'));
        return ['laeuft' => $s['laeuft'] === true, 'da' => $da, 'annehmen' => self::annehmbar($n), 'anrufe' => array_slice($a, 0, 3)];
    }

    /** Kanal des Telefons zu einer Kennung, jetzt frisch aus der Anlage; null = dieser Anruf ist vorbei oder nicht an diesem Telefon. @return array{kanal:string, zustand:string}|null */
    private static function kanal(?Ami &$ami, string $nr, string $kennung): ?array {
        foreach (Anrufe::aktion($ami, 'CoreShowChannels') as $c) {
            $name = (string)($c['channel'] ?? '');
            if (strtolower($c['event'] ?? '') !== 'coreshowchannel' || !preg_match('#^PJSIP/' . preg_quote($nr, '#') . '-[0-9a-f]+$#D', $name)) continue;
            if (hash_equals(self::kennung((string)($c['uniqueid'] ?? '')), $kennung)) return ['kanal' => $name, 'zustand' => strtolower((string)($c['channelstatedesc'] ?? ''))];
        }
        return null;
    }

    /** Klick am PC: $was = annehmen | ablehnen | auflegen, $n = Telefon dieses Arbeitsplatzes (Rechner als Telefon: PcTelefon::fuerAnruf). */
    public static function tun(\PraxisherzModul $k, array $cfg, array $n, string $was, string $kennung): void {
        if (!in_array($was, ['annehmen', 'ablehnen', 'auflegen'], true) || !preg_match('/^[0-9a-f]{16}$/D', $kennung)) throw new \InvalidArgumentException('Ungültige Anfrage.');
        $nr = (string)$n['nummer'];
        $ami = null;
        $c = self::kanal($ami, $nr, $kennung);
        if ($c === null) throw new \InvalidArgumentException('Dieser Anruf ist schon vorbei.');
        $klingelt = $c['zustand'] === 'ringing';
        try {
            if ($was === 'annehmen') {
                if (!$klingelt) return;                          // schon am Telefon abgehoben
                if (!self::annehmbar($n)) throw new \InvalidArgumentException('Für dieses Telefon ist „Annehmen am PC“ nicht eingeschaltet. Bitte am Telefon abheben.');
                if (!self::abheben($k, $cfg, $n, $ami, $c['kanal'], $kennung, (string)$n['annehmen'])) throw new \RuntimeException(($n['pc'] ?? '') !== '' ? 'Das Telefonfenster hat nicht angenommen. Bitte dort annehmen (Mikrofon erlaubt?).' : 'Das Telefon hat nicht abgenommen. Bitte am Telefon abheben.');
                return;
            }
            // Ablehnen gilt nur einem klingelnden Anruf: Wer inzwischen abgehoben hat, soll nicht mitten im Gespräch getrennt werden
            if ($was === 'ablehnen' && !$klingelt) throw new \InvalidArgumentException('Der Anruf ist schon angenommen.');
            // Aufgelegt wird nur dieser eine Kanal. In der Warteschlange klingelt es damit nur hier nicht mehr; der Anrufer wartet weiter.
            $r = Anrufe::aktion($ami, 'Hangup', ['Channel' => $c['kanal'], 'Cause' => $was === 'ablehnen' ? 17 : 16]);
            if (strtolower($r[0]['response'] ?? '') !== 'success') throw new \RuntimeException('Die Telefonanlage hat nicht reagiert. Bitte am Telefon auflegen.');
        } finally { Anrufe::standVergessen(); }
    }

    /** Auftrag auf einem Weg schicken und warten, bis das Telefon wirklich abgenommen hat. */
    private static function abheben(\PraxisherzModul $k, array $cfg, array $n, ?Ami &$ami, string $kanal, string $kennung, string $weg): bool {
        if ($weg === 'webmenue') { if (!self::webmenueTaste($k, $cfg, $n)) return false; }
        else {
            $felder = [$weg === 'dialog' ? 'Channel' : 'Endpoint' => $weg === 'dialog' ? $kanal : (string)$n['nummer'], 'Variable' => 'Event=talk'];
            if (($n['pc'] ?? '') !== '') {      // Rechner als Telefon: Klingeln dort zwei Anrufe, muss das Telefonfenster wissen, welcher gemeint ist
                $ruf = (string)(Anrufe::aktion($ami, 'Getvar', ['Channel' => $kanal, 'Variable' => 'CHANNEL(pjsip,call-id)'])[0]['value'] ?? '');
                if (preg_match('/^[A-Za-z0-9@._-]{1,200}$/D', $ruf)) $felder['Variable'] = ['Event=talk', 'X-Praxisherz-Ruf=' . $ruf];
            }
            $r = Anrufe::$ami ? (Anrufe::$ami)('PJSIPNotify', $felder) : Ami::verbinden(2.0, 'ami-abheben.json')->aktion('PJSIPNotify', $felder);
            if (strtolower($r[0]['response'] ?? '') !== 'success') return false;
        }
        for ($bis = microtime(true) + (($n['pc'] ?? '') !== '' ? self::FRIST_PC : self::FRIST); microtime(true) < $bis;) {
            usleep(self::$takt);
            $c = self::kanal($ami, (string)$n['nummer'], $kennung);
            if ($c === null) return false;
            if ($c['zustand'] === 'up') return true;
        }
        return false;
    }

    /** Ersatzweg für Snom-Telefone, die „talk“ nicht kennen: Taste „OK“ über das Webmenü drücken. Nur Adressen im eigenen Netz, nur mit dem eigenen Zugang des Telefons. */
    private static function webmenueTaste(\PraxisherzModul $k, array $cfg, array $n): bool {
        try { $pw = Anlage::nebenstelleAdmin($cfg, (string)$n['nummer'], $k)['passwort']; } catch (\Throwable) { return false; }
        $adr = (string)($n['webmenue'] ?? '');
        if ($adr === '') $adr = (string)preg_replace('/:[0-9]+$/', '', (string)(Anlage::status()['adressen'][(string)$n['nummer']] ?? ''));
        $ip = (string)preg_replace('/:[0-9]+$/', '', $adr);
        if ($pw === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) !== false) return false;
        if (self::$webmenue) return (self::$webmenue)($adr, $pw);
        $c = curl_init('http://' . $adr . '/command.htm?key=ENTER');
        curl_setopt_array($c, [CURLOPT_USERPWD => 'admin:' . $pw, CURLOPT_HTTPAUTH => CURLAUTH_ANY, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 4, CURLOPT_PROTOCOLS => CURLPROTO_HTTP]);
        curl_exec($c);
        return (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200;
    }

    // ---- Schalter „Annehmen am PC“ mit Probe -------------------------------------------------------------------------------
    /** Einschalten: Das Telefon klingelt einmal, Praxisherz nimmt per Auftrag an. Klappt es, gilt dieser Weg; sonst bleibt der Schalter aus. */
    public static function einschalten(\PraxisherzModul $k, array $cfg, string $nr): array {
        $n = self::nebenstelle($cfg, $nr) ?? throw new \InvalidArgumentException('Dieses Telefon gibt es nicht.');
        $weg = self::probe($k, $cfg, $n);
        if ($weg === '' && self::annehmbar($n)) Anlage::speichern(self::setzen(Anlage::laden(), $nr, ''), $k);     // ging früher, jetzt nicht mehr
        if ($weg === '') throw new \RuntimeException('Telefon ' . $nr . ' hat geklingelt, aber nicht von selbst abgenommen. „Annehmen“ gibt es am PC deshalb nicht; Ablehnen und Auflegen gehen trotzdem. Neuere Firmware kann helfen.');
        return self::setzen(Anlage::laden(), $nr, $weg);     // frisch: die Probe dauert ein paar Sekunden
    }

    public static function setzen(array $cfg, string $nr, string $weg): array {
        foreach ($cfg['nebenstellen'] as $i => $n) if ((string)$n['nummer'] === $nr) $cfg['nebenstellen'][$i]['annehmen'] = in_array($weg, self::WEGE, true) ? $weg : '';
        return $cfg;
    }

    /** Probeanruf an dieses Telefon: der erste Weg, auf dem es abnimmt ('' = keiner). */
    private static function probe(\PraxisherzModul $k, array $cfg, array $n): string {
        $nr = (string)$n['nummer'];
        $ami = null;
        foreach (Anrufe::aktion($ami, 'DeviceStateList') as $d) if (($d['device'] ?? '') === 'PJSIP/' . $nr) {
            $z = strtoupper((string)($d['state'] ?? ''));
            if (in_array($z, ['UNAVAILABLE', 'INVALID'], true)) throw new \InvalidArgumentException('Telefon ' . $nr . ' ist nicht angemeldet. Bitte einschalten und noch einmal versuchen.');
            if ($z !== 'NOT_INUSE' && $z !== 'UNKNOWN') throw new \InvalidArgumentException('Telefon ' . $nr . ' ist gerade belegt. Bitte in einem ruhigen Moment noch einmal versuchen.');
        }
        $r = Anrufe::aktion($ami, 'Originate', ['Channel' => 'PJSIP/' . $nr, 'Application' => 'Wait', 'Data' => '5', 'CallerID' => 'Praxisherz Probe <' . $nr . '>', 'Timeout' => 20000, 'Async' => 'true']);
        if (strtolower($r[0]['response'] ?? '') !== 'success') throw new \RuntimeException('Die Telefonanlage konnte Telefon ' . $nr . ' nicht anrufen.');
        $kennung = '';
        try {
            for ($bis = microtime(true) + 5; $kennung === '' && microtime(true) < $bis;) {
                usleep(self::$takt);
                foreach (Anrufe::aktion($ami, 'CoreShowChannels') as $c) {
                    if (preg_match('#^PJSIP/' . preg_quote($nr, '#') . '-[0-9a-f]+$#D', (string)($c['channel'] ?? '')) && strtolower((string)($c['channelstatedesc'] ?? '')) === 'ringing') $kennung = self::kennung((string)$c['uniqueid']);
                }
            }
            if ($kennung === '') throw new \RuntimeException('Telefon ' . $nr . ' hat nicht geklingelt. Ist „Bitte nicht stören“ an?');
            foreach (self::WEGE as $weg) {
                $c = self::kanal($ami, $nr, $kennung);
                if ($c === null) throw new \RuntimeException('Der Probeanruf wurde beendet. Bitte noch einmal versuchen und das Telefon dabei liegen lassen.');
                if ($c['zustand'] !== 'ringing') throw new \RuntimeException('Bitte beim Probeanruf nicht selbst abheben. Noch einmal versuchen.');
                if (self::abheben($k, $cfg, $n, $ami, $c['kanal'], $kennung, $weg)) return $weg;
            }
            return '';
        } finally {
            if ($kennung !== '' && ($c = self::kanal($ami, $nr, $kennung)) !== null) Anrufe::aktion($ami, 'Hangup', ['Channel' => $c['kanal'], 'Cause' => 16]);
            Anrufe::standVergessen();
        }
    }
}
