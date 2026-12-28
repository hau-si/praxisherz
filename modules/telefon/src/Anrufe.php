<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Seite „Anrufe“: Live-Übersicht (wer wartet, wer telefoniert, welche Telefone sind frei) und Wählen per Klick.
 * Daten kommen bei jedem Abruf frisch aus Asterisk (AMI: CoreShowChannels, DeviceStateList, QueueStatus); gespeichert wird
 * nichts außer der Zuordnung Benutzer → eigenes Telefon (<daten>/plaetze.json). Wählen: Asterisk ruft zuerst das eigene Telefon an
 * und wählt nach dem Abheben im Kontext der Telefone (kfx-phone-local) – es gelten dieselben Regeln wie beim Wählen am Telefon.
 */
final class Anrufe {
    /** @var callable|null Nur Tests: statt AMI; bekommt den Aktionsnamen und die Felder, liefert die Nachrichten. */
    public static $ami = null;
    /** Für Tests: Ersatz für die Rufgruppen der Anlage – fn('lesen') liefert wie Anlage::rufgruppenLesen, fn('schalten', [...]) schaltet. */
    public static $gruppen = null;

    public static function aktion(?Ami &$ami, string $name, array $felder = []): array {
        if (self::$ami) return (self::$ami)($name, $felder);
        $ami ??= Ami::verbinden();
        return $ami->aktion($name, $felder);
    }

    /** Aktueller Stand für die Seite. */
    public static function stand(array $cfg): array {
        $ami = null;
        try {
            $kanaele = self::aktion($ami, 'CoreShowChannels');
            $geraete = self::aktion($ami, 'DeviceStateList');
            $schlange = self::aktion($ami, 'QueueStatus');
        } catch (\RuntimeException $e) {
            return ['laeuft' => false, 'fehler' => $e->getMessage(), 'telefone' => [], 'warteschlange' => [], 'sprachmenue' => 0];
        }
        return ['laeuft' => true] + self::auswerten($cfg['nebenstellen'] ?? [], $kanaele, $geraete, $schlange);
    }

    /** Höchstalter des gemeinsamen Zwischenstands für die Abfrage alle 3 s (Sekunden). */
    public const STAND_FRIST = 2;
    private static function standDatei(): string { return Anlage::fluechtig() . '/anrufe-zwischen'; }

    /** Zwischenstand verwerfen (nach Wählen, An- und Abmelden). */
    public static function standVergessen(): void { @unlink(self::standDatei()); }

    /**
     * Stand für die Abfrage alle paar Sekunden: alle Browser teilen sich eine Auskunft (höchstens STAND_FRIST alt), sonst fragte jeder die Anlage
     * einzeln. Auch „antwortet nicht“ wird so lange gemerkt, damit sich die Aufrufe bei hängender Anlage nicht stauen. Die Datei enthält Rufnummern
     * laufender Gespräche und liegt deshalb verschlüsselt im Arbeitsspeicher. Was danach schaltet, fragt weiter frisch (stand()).
     */
    public static function standGemerkt(\PraxisherzModul $k, array $cfg): array {
        $lesen = static function () use ($k): ?array {
            clearstatcache(true, self::standDatei());
            $z = (float)@filemtime(self::standDatei());
            if ($z <= 0 || time() - $z > self::STAND_FRIST) return null;
            try { $d = json_decode($k->entschluesseln(trim((string)@file_get_contents(self::standDatei())), 'anrufe-stand'), true); } catch (\Throwable) { return null; }
            return is_array($d) && is_bool($d['laeuft'] ?? null) ? $d : null;
        };
        if (($s = $lesen()) !== null) return $s;
        $sperre = @fopen(self::standDatei() . '.sperre', 'c');
        try {
            if ($sperre !== false && !flock($sperre, LOCK_EX | LOCK_NB)) { flock($sperre, LOCK_EX); if (($s = $lesen()) !== null) return $s; }
            $s = self::stand($cfg);
            try { Anlage::atomar(self::standDatei(), $k->verschluesseln((string)json_encode($s, JSON_UNESCAPED_UNICODE), 'anrufe-stand'), 0600); } catch (\Throwable) {}
            return $s;
        } finally {
            if ($sperre !== false) fclose($sperre);
        }
    }

    /**
     * Für die Leiste: läuft die Anlage, und wie viele warten in der Warteschlange „praxis“ (gleiche Zahl wie Anlage::status). Kommt aus der gemeinsamen
     * Live-Auskunft; nur wenn die nicht antwortet (Anlage steht, startet oder der Web-Zugang fehlt), entscheidet die genaue Auskunft der Anlage.
     */
    public static function leiste(\PraxisherzModul $k, array $cfg): array {
        $s = self::standGemerkt($k, $cfg);
        // Eine gemerkte Auskunft „läuft“ von vor dem Ausfall gilt hier nicht; „läuft nicht“ darf die übliche Frist alt sein.
        if (!$s['laeuft']) return Anlage::status()['laeuft'] ? Anlage::status(Anlage::STATUS_GENAU) : ['laeuft' => false];
        return ['laeuft' => true, 'wartend' => count(array_filter((array)($s['warteschlange'] ?? []), static fn(array $w): bool => ($w['schlange'] ?? '') === 'praxis'))];
    }

    /** Antworten von Asterisk zu Telefonen, Wartenden und Anrufern im Sprachmenü zusammenführen. */
    public static function auswerten(array $nebenstellen, array $kanaele, array $geraete, array $schlange): array {
        $zustand = [];
        foreach ($geraete as $g) {
            if (strtolower($g['event'] ?? '') === 'devicestatechange' && preg_match('#^PJSIP/(\d{2,8})$#D', (string)($g['device'] ?? ''), $m)) $zustand[$m[1]] = strtoupper((string)($g['state'] ?? ''));
        }
        $gespraech = [];
        $anrufe = Tischtelefon::anrufe($kanaele);
        $menue = 0;
        foreach ($kanaele as $c) {
            if (strtolower($c['event'] ?? '') !== 'coreshowchannel') continue;
            if (preg_match('#^PJSIP/(\d{2,8})-#', (string)($c['channel'] ?? ''), $m)) {
                $partner = (string)($c['connectedlinenum'] ?? '');
                if (in_array(strtolower($partner), ['', '<unknown>', 's'], true) || $partner === $m[1]) $partner = (string)($c['exten'] ?? '');
                $gespraech[$m[1]] = ['partner' => self::nummerZeigen($partner), 'dauer' => (string)($c['duration'] ?? ''), 'zustand' => (string)($c['channelstatedesc'] ?? '')];
            } elseif (str_starts_with((string)($c['context'] ?? ''), 'kienzlefon') && !str_starts_with((string)($c['channel'] ?? ''), 'Local/')) {
                $menue++;
            }
        }
        // Warteschlange: wer ist Mitglied, wer hat sich abgemeldet (pausiert)? Ihr Gerätezustand (Status = Nummer des Asterisk-Zustands)
        // gilt, wenn DeviceStateList nichts liefert (älteres Modul ohne res_manager_devicestate: alle Telefone standen auf „nicht angemeldet“).
        $mitglied = [];
        $status = [1 => 'NOT_INUSE', 2 => 'INUSE', 3 => 'BUSY', 5 => 'UNAVAILABLE', 6 => 'RINGING', 7 => 'RINGINUSE', 8 => 'ONHOLD'];
        foreach ($schlange as $q) {
            if (strtolower($q['event'] ?? '') !== 'queuemember') continue;
            if (!preg_match('#^PJSIP/(\d{2,8})$#D', (string)($q['stateinterface'] ?? $q['location'] ?? ''), $m)) continue;
            if (!isset($zustand[$m[1]]) && isset($status[(int)($q['status'] ?? 0)])) $zustand[$m[1]] = $status[(int)$q['status']];
            if (($q['queue'] ?? '') === 'praxis') $mitglied[$m[1]] = (string)($q['paused'] ?? '0') === '1' ? 'ab' : 'an';
        }
        $telefone = [];
        foreach ($nebenstellen as $n) {
            $nr = (string)($n['nummer'] ?? '');
            $s = $zustand[$nr] ?? 'UNKNOWN';
            $g = $gespraech[$nr] ?? null;
            // Rechner neben einem Tischtelefon: nur in der Liste, solange er das gewählte Telefon ist
            if (($n['tisch'] ?? '') !== '' && $g === null && in_array($s, ['UNKNOWN', 'UNAVAILABLE', 'INVALID'], true)) continue;
            $art = match (true) {
                in_array($s, ['RINGING', 'RINGINUSE'], true) || ($g && in_array($g['zustand'], ['Ring', 'Ringing'], true)) => 'klingelt',
                in_array($s, ['INUSE', 'BUSY', 'ONHOLD'], true) || $g !== null => 'belegt',
                $s === 'NOT_INUSE' => 'frei',
                default => 'aus',
            };
            $telefone[] = ['nummer' => $nr, 'name' => (string)($n['name'] ?? ''), 'art' => $art, 'partner' => $g['partner'] ?? '', 'dauer' => $art === 'belegt' ? self::dauer($g['dauer'] ?? '') : '', 'schlange' => $mitglied[$nr] ?? 'aus', 'anrufe' => $anrufe[$nr] ?? []]
                + ($g && $g['zustand'] === 'Ring' ? ['waehlt' => true] : []);      // „Ring“ = dieses Telefon ruft selbst an, „Ringing“ = es klingelt
        }
        $warten = [];
        foreach ($schlange as $q) {
            if (strtolower($q['event'] ?? '') !== 'queueentry') continue;
            $warten[] = ['schlange' => (string)($q['queue'] ?? ''), 'position' => (int)($q['position'] ?? 0), 'nummer' => self::nummerZeigen((string)($q['calleridnum'] ?? '')),
                'wahl' => self::nummerNormal((string)($q['calleridnum'] ?? '')) ?? '', 'warten' => self::dauer((int)($q['wait'] ?? 0))];
        }
        usort($warten, fn($a, $b) => [$a['schlange'] !== 'praxis', $a['position']] <=> [$b['schlange'] !== 'praxis', $b['position']]);
        return ['telefone' => $telefone, 'warteschlange' => $warten, 'sprachmenue' => $menue];
    }

    private static function dauer(string|int $wert): string {
        if (is_string($wert) && preg_match('/^(\d+):(\d\d):(\d\d)$/D', $wert, $m)) $wert = (int)$m[1] * 3600 + (int)$m[2] * 60 + (int)$m[3];
        $s = max(0, (int)$wert);
        return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
    }

    public static function nummerZeigen(string $nr): string {
        $nr = trim($nr);
        return in_array(strtolower($nr), ['', 'unknown', '<unknown>', 'anonymous', 'unbekannt'], true) ? 'unbekannt' : $nr;
    }

    /** Nummer zum Wählen: Ziffern; +49… → 0…, +… → 00…; sonst null. */
    public static function nummerNormal(string $nr): ?string {
        $nr = preg_replace('/[\s\/().-]/', '', $nr) ?? '';
        if (str_starts_with($nr, '+49')) $nr = '0' . substr($nr, 3);
        elseif (str_starts_with($nr, '+')) $nr = '00' . substr($nr, 1);
        return preg_match('/^[0-9]{3,20}$/D', $nr) ? $nr : null;
    }

    // ---- Eigenes Telefon je Benutzer ---------------------------------------------------------------------------------
    /** Eigene Zuordnungen (<daten>/plaetze.json): Anmeldename → Telefon, früher auch „@<PC>“ → Telefon. */
    private static function plaetzeEigen(): array {
        $d = json_decode((string)@file_get_contents(Anlage::$data . '/plaetze.json'), true);
        return is_array($d) ? $d : [];
    }

    /** Ordner der Verbindung „arbeitsplatz“ (dort legt die Basis pc-telefon.json ab); null = noch nicht ermittelt. Tests setzen ihn. */
    public static ?string $basisOrdner = null;

    public static function basisOrdner(): string {
        if (self::$basisOrdner === null) self::$basisOrdner = function_exists('tf_modul') ? (string)(tf_modul()->verbindung('arbeitsplatz')['ordner'] ?? '') : '';
        return self::$basisOrdner;
    }

    /**
     * Telefon je PC laut Basis (Einrichtung → Arbeitsplätze → PCs; Wunsch des Nutzers 21.12.2026): PC-Kennung → Nebenstelle; null, solange die Basis
     * keine Zuordnung schickt (dann gilt die frühere eigene „@<PC>“ aus plaetze.json).
     * @return ?array<string,string>
     */
    public static function basisTelefone(): ?array {
        $d = self::basisPc();
        if ($d === null) return null;
        $out = [];
        foreach ($d['telefone'] as $pc => $nr) if (is_string($pc) && preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $pc) && is_string($nr) && preg_match('/^[0-9]{2,8}$/D', $nr)) $out[$pc] = $nr;
        // „Dieser Rechner ist das Telefon“: die Nebenstelle dazu hat dieses Modul selbst angelegt
        $selbst = AgentTelefon::wunsch() + array_fill_keys(array_keys((array)($d['pc_telefone'] ?? [])), '');      // auch am Rechner selbst eingeschaltete (AgentTelefon)
        // Steht daneben ein Tischtelefon, zählt die eigene Nebenstelle nur, solange der Rechner das gewählte Telefon ist
        if ($selbst) foreach (PcTelefon::nebenstellen($cfg = Anlage::laden()) as $pc => $n) if (isset($selbst[$pc]) && (!isset($out[$pc]) || PcTelefon::aktivNebenTisch($cfg, (string)$pc) !== '')) $out[$pc] = (string)$n['nummer'];
        return $out;
    }

    /** Tischtelefon je PC, wie es die Basis zuordnet (ohne die Rechner, die selbst das Telefon sind). @return array<string,string> */
    public static function basisTische(): array {
        return array_filter((array)(self::basisPc()['telefone'] ?? []), static fn($nr): bool => is_string($nr) && $nr !== '');
    }

    /** Inhalt von pc-telefon.json der Basis: telefone, dazu ohne_anrufer (PCs, an denen das Fenster des Agenten keine Anrufer zeigt); null ohne Datei. */
    public static function basisPc(): ?array {
        $o = self::basisOrdner();
        $datei = $o . '/pc-telefon.json';
        if ($o === '' || !@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 65536) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 && is_array($d['telefone'] ?? null) ? $d : null;
    }

    /** Telefon, das zu diesem PC gehört ('' = keines). */
    public static function telefonVonPc(string $pc): string { return preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $pc) ? (string)(self::plaetze()['@' . $pc] ?? '') : ''; }

    /** an | ab | aus ('' = Anlage antwortet nicht) – Stand dieses Telefons an der Warteschlange aus der gemeinsamen Auskunft. */
    public static function schlangeGemerkt(\PraxisherzModul $k, string $nummer): string {
        try { $s = self::standGemerkt($k, Anlage::laden()); } catch (\Throwable) { return ''; }
        foreach ((array)($s['telefone'] ?? []) as $t) if ((string)$t['nummer'] === $nummer) return $t['art'] === 'aus' ? 'getrennt' : (string)($t['schlange'] ?? '');
        return '';
    }

    /** Alle Zuordnungen: Anmeldename → Telefon und „@<PC>“ → Telefon (PCs aus der Basis, wenn sie welche schickt). */
    private static function plaetze(): array {
        $p = self::plaetzeEigen();
        $b = self::basisTelefone();
        if ($b === null) return $p;
        foreach (array_keys($p) as $schl) if (is_string($schl) && str_starts_with($schl, '@')) unset($p[$schl]);
        foreach ($b as $pc => $nr) $p['@' . $pc] = $nr;
        return $p;
    }

    /**
     * Für die Basis (Ordner der Verbindung „arbeitsplatz“, telefone.json): die Telefone zur Auswahl unter Einrichtung → Arbeitsplätze und einmal
     * die bisherige eigene Zuordnung PC → Telefon (die Basis übernimmt sie). Keine Patientendaten. Schreibt nur bei geändertem Inhalt.
     */
    public static function telefoneMelden(array $cfg): void {
        $o = self::basisOrdner();
        if ($o === '' || !@is_dir($o) || is_link($o)) return;
        $plaetze = [];
        foreach (self::plaetzeEigen() as $schl => $nr) if (is_string($schl) && preg_match('/^@([A-Za-z0-9_.-]{1,64})$/D', $schl, $m) && is_string($nr) && $nr !== '') $plaetze[$m[1]] = $nr;
        $neu = (string)json_encode(['format' => 1, 'telefone' => array_map(fn($n) => ['nummer' => (string)$n['nummer'], 'name' => (string)$n['name']] + (($n['pc'] ?? '') !== '' ? ['pc' => (string)$n['pc']] : []), $cfg['nebenstellen'] ?? []),
            'plaetze' => (object)$plaetze, 'pc_moeglich' => Anlage::eingerichtet()] + (($f = PcTelefon::fehler()) !== '' ? ['pc_fehler' => $f] : []), JSON_UNESCAPED_UNICODE);
        $datei = $o . '/telefone.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        if (@file_put_contents($datei . '.neu', $neu) === false) return;
        @chmod($datei . '.neu', 0640);
        @rename($datei . '.neu', $datei);
    }

    /** Schlüssel des Arbeitsplatzes in plaetze.json („@<id>“; Anmeldenamen beginnen nie mit @) oder '' ohne gewählten Arbeitsplatz. */
    private static function platzSchluessel(\PraxisherzModul $k): string {
        $p = $k->arbeitsplatz();
        return $p !== null && preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $p['id']) ? '@' . $p['id'] : '';
    }

    /**
     * Hot Desking (Wunsch des Nutzers, 02.12.2026): Steht am Arbeitsplatz der Person ein Telefon (Zuordnung Arbeitsplatz → Telefon),
     * gilt dieses von selbst – wer sich an einen anderen Platz setzt, wählt mit dem Telefon dort. Sonst das selbst gewählte Telefon.
     */
    public static function meinTelefon(\PraxisherzModul $k, array $cfg): string {
        $alle = array_column($cfg['nebenstellen'] ?? [], 'nummer'); $p = self::plaetze();
        $platz = self::platzSchluessel($k);
        $nr = $platz !== '' ? (string)($p[$platz] ?? '') : '';
        if ($nr !== '' && in_array($nr, $alle, true)) return $nr;
        $nr = (string)($p[$k->benutzer()] ?? '');
        return in_array($nr, $alle, true) ? $nr : '';
    }

    /** Telefon, das fest zum Arbeitsplatz der Person gehört ('' = keines oder kein Arbeitsplatz gewählt). */
    public static function platzTelefon(\PraxisherzModul $k, array $cfg): string {
        $platz = self::platzSchluessel($k);
        $nr = $platz !== '' ? (string)(self::plaetze()[$platz] ?? '') : '';
        return in_array($nr, array_column($cfg['nebenstellen'] ?? [], 'nummer'), true) ? $nr : '';
    }

    public static function meinTelefonSetzen(\PraxisherzModul $k, array $cfg, string $nr, bool $fuerPlatz = false): void {
        if ($nr !== '' && !in_array($nr, array_column($cfg['nebenstellen'] ?? [], 'nummer'), true)) throw new \InvalidArgumentException('Unbekanntes Telefon.');
        $wer = $k->benutzer();
        if ($fuerPlatz) {
            if (self::basisTelefone() !== null) throw new \InvalidArgumentException('Welches Telefon zu diesem PC gehört, legt ein Admin bei den Arbeitsplätzen fest.');
            $wer = self::platzSchluessel($k);
            if ($wer === '') throw new \InvalidArgumentException('Bitte zuerst unter „Mein Konto“ den Arbeitsplatz wählen.');
        }
        // Unter Sperre lesen, ändern, schreiben: Zwei Personen, die gleichzeitig ihr Telefon wählen, überschrieben sich sonst.
        Anlage::gesperrt('plaetze', static function () use ($wer, $nr): void {
            $p = self::plaetzeEigen();
            if ($nr === '') unset($p[$wer]); else $p[$wer] = $nr;
            Anlage::atomar(Anlage::$data . '/plaetze.json', (string)json_encode($p), 0600);
        });
    }

    /** Grund der Abmeldung von der Warteschlange (gleich WS_GRUND in lib/anlage.py und lib/telefon-ereignisse: so wird die Abmeldung gemerkt). */
    public const WS_GRUND = 'Praxisherz';

    /**
     * Schnittstelle, mit der ein Telefon Mitglied der Warteschlange „praxis“ ist, oder null. Ohne Sprachmenü ist das PJSIP/<n>, mit Sprachmenü
     * trägt Kienzlefon Local/<n>@kienzlefon-queue-member ein (Gerät PJSIP/<n>) – an- und abmelden geht nur mit der eingetragenen Schnittstelle.
     */
    public static function mitglied(?Ami &$ami, string $nr): ?string {
        foreach (self::aktion($ami, 'QueueStatus', ['Queue' => 'praxis']) as $q) {
            if (strtolower($q['event'] ?? '') !== 'queuemember' || ($q['queue'] ?? '') !== 'praxis') continue;
            $ort = (string)($q['location'] ?? $q['interface'] ?? '');
            if (($q['stateinterface'] ?? $ort) !== 'PJSIP/' . $nr && $ort !== 'PJSIP/' . $nr) continue;
            if (preg_match('#^(PJSIP/\d{2,8}|Local/\d{2,8}@[a-z0-9-]{1,40})$#D', $ort)) return $ort;
        }
        return null;
    }

    /** Pause in allen Warteschlangen setzen bzw. aufheben; die Schnittstelle kommt aus mitglied(). */
    private static function pause(?Ami &$ami, string $nr, bool $pausiert, ?string $ort = null): bool {
        $ort ??= self::mitglied($ami, $nr);
        if ($ort === null) return false;
        $r = self::aktion($ami, 'QueuePause', ['Interface' => $ort, 'Paused' => $pausiert ? 'true' : 'false', 'Reason' => self::WS_GRUND]);
        self::standVergessen();
        return strtolower($r[0]['response'] ?? '') === 'success';
    }

    /**
     * Eigenes Telefon (das des Arbeitsplatzes geht vor) an der Warteschlange an- oder abmelden – wie die Taste am Telefon. Steht es gar nicht
     * in der Warteschlange, nimmt „Anmelden“ es auf: mit Rufgruppen über die Gruppe „Normal“ (nur wenn dort zugelassen), sonst direkt bis
     * zum nächsten Neustart der Anlage.
     */
    public static function warteschlange(\PraxisherzModul $k, array $cfg, bool $an): string { return self::schlangeSchalten(self::meinTelefon($k, $cfg), $an); }

    /** Schalter im Fenster des Agenten (Wunsch des Nutzers 22.12.2026): das Telefon dieses PCs, wie die Taste am Telefon. */
    public static function schlangeAmPc(string $pc, mixed $an): array {
        if (!is_bool($an)) throw new \InvalidArgumentException('Ungültige Anfrage.');
        $nr = self::telefonVonPc($pc);
        if ($nr === '') throw new \InvalidArgumentException('Diesem PC ist kein Telefon zugeordnet.');
        self::schlangeSchalten($nr, $an);
        return ['ok' => true];      // den neuen Stand holt das Fenster gleich danach (Anrufer::fuerPc)
    }

    private static function schlangeSchalten(string $eigen, bool $an): string {
        if ($eigen === '') throw new \InvalidArgumentException(self::OHNE_TELEFON);
        $ami = null;
        $ort = self::mitglied($ami, $eigen);
        if ($ort === null) {
            if (!$an) return 'Telefon ' . $eigen . ' steht nicht in der Warteschlange.';
            $d = null;
            try { $d = self::gruppen('lesen'); } catch (\RuntimeException) { $d = null; }
            if (is_array($d) && ($d['bereit'] ?? false)) {
                $t = null;
                foreach ($d['telefone'] ?? [] as $x) if ((string)($x['nummer'] ?? '') === $eigen) $t = $x;
                if (!($t['normal']['zugelassen'] ?? false)) throw new \InvalidArgumentException('Telefon ' . $eigen . ' ist für „Normal“ noch nicht zugelassen.');
                self::gruppen('schalten', ['gruppe' => 'normal', 'nummer' => $eigen, 'an' => '1', 'revision' => (string)($d['revision'] ?? '')]);
            } else {
                $r = self::aktion($ami, 'QueueAdd', ['Queue' => 'praxis', 'Interface' => 'PJSIP/' . $eigen, 'StateInterface' => 'PJSIP/' . $eigen, 'MemberName' => 'Telefon ' . $eigen, 'Paused' => 'false']);
                if (strtolower($r[0]['response'] ?? '') !== 'success') throw new \RuntimeException('Die Telefonanlage hat Telefon ' . $eigen . ' nicht in die Warteschlange aufgenommen.');
            }
        } elseif (!self::pause($ami, $eigen, !$an, $ort)) {
            throw new \RuntimeException('Telefon ' . $eigen . ' gehört nicht zur Warteschlange oder die Telefonanlage hat abgelehnt.');
        }
        self::standVergessen();
        // Von Hand geschaltet: Die nächste Anmeldung am PC meldet das Telefon dann nicht mehr von selbst an.
        if (is_file(Anlage::$data . '/ws-von-selbst.json') && isset(self::vonSelbstAb()[$eigen])) {
            Anlage::gesperrt('plaetze', static function () use ($eigen): void {
                $a = self::vonSelbstAb(); unset($a[$eigen]);
                Anlage::atomar(Anlage::$data . '/ws-von-selbst.json', (string)json_encode((object)$a), 0600);
            });
        }
        return $an ? 'Telefon ' . $eigen . ' ist an der Warteschlange angemeldet.' : 'Telefon ' . $eigen . ' ist von der Warteschlange abgemeldet. Es klingelt bei Anrufen von außen nicht mehr.';
    }

    // ---- Rufgruppen folgen der Person (Auftrag des Nutzers 11.12.2026) -------------------------------------------
    // Je Person: in welchen Rufgruppen ihr Telefon klingeln soll. Meldet sie sich an einem Arbeitsplatz an, klingelt dessen Telefon
    // in diesen Gruppen; wechselt sie den Platz oder meldet sich ab, wird das vorige Telefon dort wieder abgemeldet.
    public const GRUPPEN = ['normal' => 'Normal', 'specialist' => 'ROT'];

    private static function folgenAlle(): array {
        $a = json_decode((string)@file_get_contents(Anlage::$data . '/rufgruppen-person.json'), true);
        return is_array($a) ? array_filter($a, 'is_array') : [];
    }

    /** Wunsch der Person: ['normal' => bool, 'specialist' => bool, 'telefon' => zuletzt geschaltetes Telefon]. */
    public static function folgenWunsch(string $login): array {
        $e = self::folgenAlle()[$login] ?? [];
        return ['normal' => !empty($e['normal']), 'specialist' => !empty($e['specialist']), 'telefon' => is_string($e['telefon'] ?? null) ? $e['telefon'] : ''];
    }

    private static function folgenMerken(string $login, ?array $e): void {
        Anlage::gesperrt('plaetze', static function () use ($login, $e): void {
            $a = self::folgenAlle();
            if ($e === null) unset($a[$login]); else $a[$login] = $e;
            Anlage::atomar(Anlage::$data . '/rufgruppen-person.json', (string)json_encode((object)$a), 0600);
        });
    }

    private static function gruppen(string $was, array $p = []): array|string {
        if (self::$gruppen) return (self::$gruppen)($was, $p);
        return $was === 'lesen' ? Anlage::rufgruppenLesen() : Anlage::rufgruppeSchalten($p);
    }

    /** Telefon in den gewünschten Gruppen an- oder abmelden; nur wo zugelassen und nötig. Abmelden nie, wenn dort eine andere Person mit demselben Wunsch sitzt. */
    private static function folgenSchalten(string $login, string $nr, array $wunsch, bool $an): void {
        $d = self::gruppen('lesen');
        if (!is_array($d) || !($d['bereit'] ?? false)) return;
        $t = null;
        foreach ($d['telefone'] ?? [] as $x) if (($x['nummer'] ?? '') === $nr) $t = $x;
        if ($t === null) return;
        foreach (array_keys(self::GRUPPEN) as $g) {
            if (!$wunsch[$g] || !($t[$g]['zugelassen'] ?? false) || (bool)($t[$g]['jetzt'] ?? false) === $an) continue;
            if (!$an) {
                // Standard-Telefone der Gruppe bleiben; ebenso, wenn noch jemand mit diesem Wunsch an dem Telefon sitzt.
                if ($t[$g]['standard'] ?? false) continue;
                foreach (self::folgenAlle() as $wer => $e) if ($wer !== $login && ($e['telefon'] ?? '') === $nr && !empty($e[$g])) continue 2;
            }
            self::gruppen('schalten', ['gruppe' => $g, 'nummer' => $nr, 'an' => $an ? '1' : '0', 'revision' => (string)($d['revision'] ?? '')]);
            $d = self::gruppen('lesen');      // neue Revision für den nächsten Schritt
            if (!is_array($d) || !($d['bereit'] ?? false)) return;
        }
    }

    /** Wunsch speichern und gleich anwenden. */
    public static function folgenSetzen(\PraxisherzModul $k, array $cfg, bool $normal, bool $rot): string {
        $login = $k->benutzer();
        $alt = self::folgenWunsch($login);
        if ($alt['telefon'] !== '') self::folgenSchalten($login, $alt['telefon'], $alt, false);
        if (!$normal && !$rot) { self::folgenMerken($login, null); return 'Gespeichert. Ihre Rufgruppen folgen Ihnen nicht mehr.'; }
        self::folgenMerken($login, ['normal' => $normal, 'specialist' => $rot, 'telefon' => '']);
        $nr = self::folgen($k, $cfg);
        return 'Gespeichert.' . ($nr !== '' ? ' Telefon ' . $nr . ' klingelt jetzt in Ihren Rufgruppen.' : ' Sobald Sie an einem Arbeitsplatz mit Telefon angemeldet sind, klingelt dessen Telefon in Ihren Rufgruppen.');
    }

    /** Nach der Anmeldung oder einem Platzwechsel: voriges Telefon abmelden, jetziges anmelden. Liefert das jetzige Telefon oder ''. */
    public static function folgen(\PraxisherzModul $k, array $cfg): string {
        if (!is_file(Anlage::$data . '/rufgruppen-person.json')) return '';
        $login = $k->benutzer();
        $w = self::folgenWunsch($login);
        if (!$w['normal'] && !$w['specialist']) return '';
        $mein = self::meinTelefon($k, $cfg);
        if ($mein === $w['telefon']) return $mein;
        try {
            if ($w['telefon'] !== '') self::folgenSchalten($login, $w['telefon'], $w, false);
            if ($mein !== '') self::folgenSchalten($login, $mein, $w, true);
        } catch (\RuntimeException | \InvalidArgumentException) { return ''; }
        self::folgenMerken($login, ['normal' => $w['normal'], 'specialist' => $w['specialist'], 'telefon' => $mein]);
        return $mein;
    }

    /** Beim Abmelden am PC: das Telefon der Person in ihren Rufgruppen wieder abmelden. */
    public static function folgenEnde(\PraxisherzModul $k): string {
        if (!is_file(Anlage::$data . '/rufgruppen-person.json')) return '';
        $login = $k->benutzer();
        $w = self::folgenWunsch($login);
        if ($w['telefon'] === '') return '';
        try { self::folgenSchalten($login, $w['telefon'], $w, false); } catch (\RuntimeException | \InvalidArgumentException) { return ''; }
        self::folgenMerken($login, ['normal' => $w['normal'], 'specialist' => $w['specialist'], 'telefon' => '']);
        return $w['telefon'];
    }

    public const PC_FAVORITEN_MAX = 15;

    /**
     * „Wählen am PC“ (Wunsch des Nutzers 20.12.2026): Favoriten für das Menü am Symbol des Agenten und die Einstellung, ob Strg+Alt+W die
     * markierte Nummer wählt (Vorgabe an). Nur Nummern von Einrichtungen (Klinik, Apotheke, Labor) – nie Patienten: Die Liste bekommt
     * jeder PC mit dem Starter-Schlüssel. @return array{kurztaste: bool, favoriten: list<array{name: string, nummer: string}>}
     */
    public static function pcFavoriten(): array {
        $d = json_decode((string)@file_get_contents(Anlage::$data . '/pc-favoriten.json'), true);
        $aus = ['kurztaste' => !is_array($d) || ($d['kurztaste'] ?? true) !== false, 'favoriten' => []];
        foreach (is_array($d) ? (array)($d['favoriten'] ?? []) : [] as $f) {
            if (is_array($f) && is_string($f['name'] ?? null) && is_string($f['nummer'] ?? null) && preg_match('/^\+?[0-9]{3,20}$/D', $f['nummer']) && count($aus['favoriten']) < self::PC_FAVORITEN_MAX) {
                $aus['favoriten'][] = ['name' => $f['name'], 'nummer' => $f['nummer']];
            }
        }
        return $aus;
    }

    /** Suchfeld am Symbol des Agenten: höchstens so viele Treffer (Nummern) und Suchen je Arbeitsplatz und Minute. */
    public const PC_SUCHE_MAX = 12;
    public const PC_SUCHE_JE_MINUTE = 30;

    /**
     * Suchfeld am Symbol des Agenten (Wunsch des Nutzers 21.12.2026): Namensteile (mindestens zwei Buchstaben) oder Ziffern (mindestens drei) in
     * den Anrufern der Tagesliste und den festen Einträgen (Klinik, Apotheke …; ohne Faxnummern). Andere Patienten findet das Feld bewusst nicht:
     * Der PC hat nur den Starter-Schlüssel, niemand ist angemeldet – dafür gibt es dort „In Praxisherz suchen“. Nur für einen PC, dem ein Telefon
     * zugeordnet ist (plaetze.json „@<Arbeitsplatz>“), gebremst je Arbeitsplatz; nichts ins Protokoll. Den Starter-Schlüssel prüft die Basis.
     * @return array{treffer: list<array{name:string,nummer:string,art:string}>}
     */
    public static function pcSuche(array $eingabe, ?int $jetzt = null, ?\PraxisherzModul $k = null): array {
        $q = trim(mb_substr(is_string($eingabe['q'] ?? null) ? $eingabe['q'] : '', 0, 60));
        $platz = is_string($eingabe['arbeitsplatz'] ?? null) && preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $eingabe['arbeitsplatz']) ? $eingabe['arbeitsplatz'] : '';
        if ($platz === '' || (string)(self::plaetze()['@' . $platz] ?? '') === '') throw new \InvalidArgumentException('Zu diesem PC gehört noch kein Telefon.');
        $buchstaben = (int)preg_match_all('/\pL/u', $q);
        $ziffern = (int)preg_match_all('/\d/', $q);
        if ($buchstaben < 2 && $ziffern < 3) return ['treffer' => []];
        // Bremse je Arbeitsplatz (Datei im eigenen Datenordner, unter Sperre)
        $jetzt ??= time();
        $zu = Anlage::gesperrt('pcsuche', function () use ($platz, $jetzt): bool {
            $datei = Anlage::$data . '/pc-suche.json';
            $d = json_decode((string)@file_get_contents($datei), true);
            $d = is_array($d) ? $d : [];
            foreach ($d as $p => $zeiten) $d[$p] = array_values(array_filter(is_array($zeiten) ? $zeiten : [], fn($z) => is_int($z) && $z > $jetzt - 60));
            $d = array_filter($d);
            if (count($d[$platz] ?? []) >= self::PC_SUCHE_JE_MINUTE) return true;
            $d[$platz][] = $jetzt;
            Anlage::atomar($datei, (string)json_encode($d), 0600);
            return false;
        });
        if ($zu) throw new \RuntimeException('Zu viele Suchen in kurzer Zeit. Bitte einen Moment warten.');
        $aus = $da = [];
        $woerter = array_filter(preg_split('/[\s,]+/u', Verzeichnis::suchname($q, '')) ?: []);
        $zahl = preg_replace('/\D/', '', $q) ?? '';
        foreach ($k !== null && !Anrufer::pcAus($platz) ? Anrufer::liste($k) : [] as $e) {
            $nr = self::nummerNormal((string)$e['nummer']);
            if ($nr === null || isset($da[$nr]) || count($aus) >= self::PC_SUCHE_MAX) continue;
            $da[$nr] = true;
            $name = trim(mb_substr((string)preg_replace('/[\x00-\x1f\x7f]/u', '', Anrufer::wer((string)$e['nummer'])['name']), 0, 60));
            $such = Verzeichnis::suchname($name, '');
            $passt = $buchstaben >= 2 ? $name !== '' && array_filter($woerter, fn($w) => !str_contains($such, $w)) === [] : str_contains($nr, $zahl);
            if ($passt) $aus[] = ['name' => $name !== '' ? $name : $nr, 'nummer' => $nr, 'art' => 'hat angerufen ' . date('H:i', (int)$e['zeit'])];
        }
        foreach (Verzeichnis::suchen($q, 8, 'fest') as $p) {
            $name = trim(mb_substr((string)preg_replace('/[\x00-\x1f\x7f]/u', '', Verzeichnis::name($p)), 0, 60));
            $arten = (array)($p['telefon_arten'] ?? []);
            foreach ((array)($p['telefone'] ?? []) as $i => $roh) {
                $art = trim((string)($arten[$i] ?? ''));
                if (str_starts_with(mb_strtolower($art), 'fax')) continue;
                $nr = self::nummerNormal((string)$roh);
                if ($nr === null || in_array($nr, array_column($aus, 'nummer'), true) || count($aus) >= self::PC_SUCHE_MAX) continue;
                $aus[] = ['name' => $name, 'nummer' => $nr, 'art' => mb_substr((string)preg_replace('/[\x00-\x1f\x7f]/u', '', $art), 0, 30)];
            }
        }
        return ['treffer' => $aus];
    }

    /** $zeilen: Liste aus [name, nummer]; leere Zeilen fallen weg, ein Name ohne gültige Nummer (oder umgekehrt) ist ein Fehler. */
    public static function pcFavoritenSpeichern(array $zeilen, bool $kurztaste): void {
        $liste = [];
        foreach ($zeilen as $z) {
            $name = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_string($z[0] ?? null) ? $z[0] : '')), 0, 40);
            $roh = trim(is_string($z[1] ?? null) ? $z[1] : '');
            if ($name === '' && $roh === '') continue;
            $nr = preg_replace('/[\s\/().-]/', '', $roh) ?? '';
            if ($name === '' || !preg_match('/^\+?[0-9]{3,20}$/D', $nr)) throw new \InvalidArgumentException('Favorit „' . ($name !== '' ? $name : $roh) . '“: Bitte Name und eine gültige Rufnummer eintragen.');
            if (count($liste) >= self::PC_FAVORITEN_MAX) throw new \InvalidArgumentException('Höchstens ' . self::PC_FAVORITEN_MAX . ' Favoriten.');
            $liste[] = ['name' => $name, 'nummer' => $nr];
        }
        Anlage::atomar(Anlage::$data . '/pc-favoriten.json', (string)json_encode(['kurztaste' => $kurztaste, 'favoriten' => $liste], JSON_UNESCAPED_UNICODE), 0600);
    }

    /** Einstellung: beim Abmelden am PC das Telefon des Arbeitsplatzes von der Warteschlange abmelden (Vorgabe aus). */
    public static function abmeldenAn(): bool { return is_file(Anlage::$data . '/ws-abmelden.an'); }

    public static function abmeldenSetzen(bool $an): void {
        $f = Anlage::$data . '/ws-abmelden.an';
        if ($an) Anlage::atomar($f, "1\n", 0600); elseif (is_file($f)) unlink($f);
    }

    /** Marke für den Aufruf beim Abmelden (gilt nur in dieser Sitzung). */
    public static function abmeldenMarke(string $csrf): string { return hash_hmac('sha256', 'praxisherz-telefon-abmelden', $csrf); }

    /** Von der Warteschlange abgemeldete Telefone (lib/telefon-ereignisse merkt sie). @return list<string> */
    private static function abgemeldet(): array {
        $a = json_decode((string)@file_get_contents(Anlage::$data . '/warteschlange-ab.json'), true);
        return is_array($a) ? array_values(array_map('strval', array_filter($a, 'is_scalar'))) : [];
    }

    /** Telefone, die das Abmelden am PC von der Warteschlange genommen hat (Nummer → Zeit). Die nächste Anmeldung an dem Telefon meldet es wieder an. */
    private static function vonSelbstAb(): array {
        $a = json_decode((string)@file_get_contents(Anlage::$data . '/ws-von-selbst.json'), true);
        return is_array($a) ? array_filter($a, 'is_int') : [];
    }

    /** Beim Abmelden am PC: eigenes Telefon abmelden, wenn es angemeldet ist. Liefert die Nummer oder ''. */
    /** Telefonfenster geschlossen bzw. geöffnet (PcTelefon): von der Warteschlange ab- und wieder anmelden; von Hand Abgemeldetes bleibt es. */
    public static function fensterSchlange(string $nr, bool $offen, string $tisch = ''): void {
        // Neben einem Tischtelefon, das von Hand abgemeldet ist: Der Rechner bleibt es dann auch
        if ($offen && $tisch !== '' && in_array($tisch, self::abgemeldet(), true) && !isset(self::vonSelbstAb()[$tisch])) {
            $ami = null;
            self::pause($ami, $nr, true);
            Anlage::gesperrt('plaetze', static function () use ($nr): void {
                $a = self::vonSelbstAb(); unset($a[$nr]);
                Anlage::atomar(Anlage::$data . '/ws-von-selbst.json', (string)json_encode((object)$a), 0600);
            });
            return;
        }
        if ($offen ? !isset(self::vonSelbstAb()[$nr]) : !self::anSchlange($nr)) return;
        $ami = null;
        if (!self::pause($ami, $nr, !$offen) && !$offen) return;
        Anlage::gesperrt('plaetze', static function () use ($nr, $offen): void {
            $a = self::vonSelbstAb();
            if ($offen) unset($a[$nr]); else $a[$nr] = time();
            Anlage::atomar(Anlage::$data . '/ws-von-selbst.json', (string)json_encode((object)$a), 0600);
        });
    }

    /**
     * Zustand aller Telefone zum Weiterverbinden, jetzt frisch: frei | belegt | aus (nicht angemeldet) | ruhe (Bitte nicht stören) | um (umgeleitet).
     * Nur „frei“ nimmt einen direkt weiterverbundenen Anruf sicher an; sonst trennt die Anlage den Anrufer. @return array<string, string>
     */
    public static function erreichbar(array $cfg): array {
        $ami = null;
        $z = [];
        foreach (self::aktion($ami, 'DeviceStateList') as $d) if (is_string($d['device'] ?? null)) $z[$d['device']] = strtoupper((string)($d['state'] ?? ''));
        $out = [];
        foreach ($cfg['nebenstellen'] ?? [] as $n) {
            $nr = (string)$n['nummer'];
            $s = $z['PJSIP/' . $nr] ?? '';
            $out[$nr] = match (true) {
                ($z['Custom:kfxcf' . $nr] ?? '') === 'INUSE' => 'um',
                ($z['Custom:kfxdnd' . $nr] ?? '') === 'INUSE' => 'ruhe',
                $s === 'NOT_INUSE' => 'frei',
                in_array($s, ['', 'UNKNOWN', 'INVALID', 'UNAVAILABLE'], true) => 'aus',
                default => 'belegt',
            };
        }
        // Ist der Rechner am Platz gerade das Telefon, gehen Anrufe an das Tischtelefon dorthin (lib/anlage.py): sein Zustand zählt
        foreach ($cfg['nebenstellen'] ?? [] as $n) if (($n['tisch'] ?? '') !== '' && ($out[(string)$n['nummer']] ?? 'aus') !== 'aus') $out[(string)$n['tisch']] = $out[(string)$n['nummer']];
        return $out;
    }

    /** Klingelt dieses Telefon gerade in der Warteschlange mit (eingetragen und nicht abgemeldet)? */
    public static function anSchlange(string $nr): bool {
        $ami = null;
        foreach (self::aktion($ami, 'QueueStatus', ['Queue' => 'praxis']) as $q) {
            if (strtolower($q['event'] ?? '') === 'queuemember' && ($q['stateinterface'] ?? $q['location'] ?? '') === 'PJSIP/' . $nr) return ($q['paused'] ?? '0') !== '1';
        }
        return false;
    }

    public static function beimAbmelden(\PraxisherzModul $k, array $cfg): string {
        $eigen = self::abmeldenAn() ? self::meinTelefon($k, $cfg) : '';
        if ($eigen === '') return '';
        $ami = null;
        if (!self::pause($ami, $eigen, true)) return '';
        Anlage::gesperrt('plaetze', static function () use ($eigen): void {
            $a = self::vonSelbstAb(); $a[$eigen] = time();
            Anlage::atomar(Anlage::$data . '/ws-von-selbst.json', (string)json_encode($a), 0600);
        });
        return $eigen;
    }

    /** Nach der Anmeldung: hat das Abmelden am PC das eigene Telefon von der Warteschlange genommen, meldet es sich wieder an. */
    public static function nachAnmeldung(\PraxisherzModul $k, array $cfg): string {
        if (!is_file(Anlage::$data . '/ws-von-selbst.json')) return '';
        $eigen = self::meinTelefon($k, $cfg);
        if ($eigen === '' || !isset(self::vonSelbstAb()[$eigen])) return '';
        if (PcTelefon::zu($cfg, $eigen)) return '';     // PC als Telefon: erst das geöffnete Telefonfenster meldet es wieder an
        try {
            $ami = null;
            self::pause($ami, $eigen, false);
        } catch (\RuntimeException) { return ''; }
        Anlage::gesperrt('plaetze', static function () use ($eigen): void {
            $a = self::vonSelbstAb(); unset($a[$eigen]);
            Anlage::atomar(Anlage::$data . '/ws-von-selbst.json', (string)json_encode((object)$a), 0600);
        });
        return $eigen;
    }

    /** Ohne eigenes Telefon; die Seite bietet die Auswahl gleich an der Meldung an (Ansicht::meldungen). */
    public const OHNE_TELEFON = 'Bitte zuerst Ihr Telefon auswählen.';
    /** Teil der Meldung, wenn das eigene Telefon nicht erreichbar ist (daran erkennt die Seite sie und bietet ein anderes an). */
    public const NICHT_DA = 'ist gerade nicht erreichbar';

    /** Wählen: erst klingelt das eigene Telefon, nach dem Abheben wählt die Anlage die Nummer. */
    public static function waehlen(\PraxisherzModul $k, array $cfg, string $nummer, string $ruf = ''): string {
        $eigen = self::meinTelefon($k, $cfg);
        if ($eigen === '') throw new \InvalidArgumentException(self::OHNE_TELEFON);
        return self::waehlenVon($cfg, $eigen, $nummer, $ruf);
    }

    /**
     * Vermerk „selbst annehmen“ für das eigene Telefon beim Wählen vom PC (Wunsch des Nutzers 20.12.2026: wie bei einer TAPI-Lösung
     * wählt das Telefon direkt, ohne vorher zu klingeln). Zwei übliche Schreibweisen, damit möglichst viele Telefone ihn verstehen
     * (Snom: Alert-Info mit info=alert-autoanswer; andere: Call-Info mit answer-after=0). Je Vermerk eine eigene Zeile „Variable“ (Ami::aktion);
     * mit Asterisk 20 geprüft: beide Kopfzeilen stehen so im Anruf an das Telefon. Kein Komma in die Werte setzen.
     */
    public const DIREKT = ['PJSIP_HEADER(add,Alert-Info)=<http://127.0.0.1>;info=alert-autoanswer;delay=0', 'PJSIP_HEADER(add,Call-Info)=<sip:127.0.0.1>;answer-after=0'];

    /** Nimmt dieses Telefon beim Wählen vom PC selbst an (Einstellung je Telefon, Vorgabe an)? */
    public static function direkt(array $cfg, string $nebenstelle): bool {
        foreach ($cfg['nebenstellen'] ?? [] as $n) if ((string)$n['nummer'] === $nebenstelle) return ($n['direkt'] ?? true) !== false;
        return false;
    }

    /** Name zur gewählten Nummer aus dem Patientenverzeichnis (genau ein Eintrag), für die Anzeige am Telefon beim Wählen vom PC; sonst null. */
    public static function zielName(string $nummer): ?string {
        try {
            if (!Verzeichnis::einstellungen()['anrufername']) return null;     // gleicher Schalter wie bei Anrufen von außen
            $p = Verzeichnis::nachNummer($nummer);
        } catch (\Throwable) { return null; }
        if (!$p) return null;
        $name = Verzeichnis::name($p);
        if ($name === 'Patient') return null;
        $name = trim(mb_substr((string)preg_replace('/[\x00-\x1f\x7f"<>\\\\]/u', '', $name), 0, 40));
        return $name !== '' ? $name : null;
    }

    /** Vom Telefon $eigen aus wählen: Die Anlage ruft es an (mit „selbst annehmen“ geht es sofort an) und verbindet dann mit der Nummer. */
    public static function waehlenVon(array $cfg, string $eigen, string $nummer, string $ruf = ''): string {
        if (!in_array($eigen, array_map('strval', array_column($cfg['nebenstellen'] ?? [], 'nummer')), true)) throw new \InvalidArgumentException('Unbekanntes Telefon.');
        $nr = self::nummerNormal($nummer);
        if ($nr === null) throw new \InvalidArgumentException('Bitte eine Telefonnummer eingeben (nur Ziffern, + am Anfang erlaubt).');
        $direkt = self::direkt($cfg, $eigen);
        $ami = null;
        if (PcTelefon::istPc($cfg, $eigen)) foreach (self::aktion($ami, 'DeviceStateList') as $d) {
            if (($d['device'] ?? '') === 'PJSIP/' . $eigen && in_array(strtoupper((string)($d['state'] ?? '')), ['UNAVAILABLE', 'INVALID'], true)) {
                throw new \InvalidArgumentException('Das Telefonfenster dieses Rechners ist nicht offen. Bitte öffnen (Symbol neben der Uhr → „Telefon öffnen“) und noch einmal wählen.');
            }
        }
        // Im Gespräch nicht dazwischenfunken (das Telefon nimmt den Anruf zum Wählen auch an, wenn gerade etwas klingelt – Snom „always“).
        // Ein klingelnder Anruf aus der Warteschlange hindert nicht: er klingelt als zweiter Anruf weiter.
        foreach (self::aktion($ami, 'CoreShowChannels') as $c) {
            if (strtolower($c['event'] ?? '') === 'coreshowchannel' && str_starts_with((string)($c['channel'] ?? ''), 'PJSIP/' . $eigen . '-')
                && in_array(strtolower((string)($c['channelstatedesc'] ?? '')), ['up', 'busy'], true)) {
                throw new \InvalidArgumentException('Ihr Telefon ' . $eigen . ' ist gerade im Gespräch. Bitte zuerst auflegen oder das Gespräch halten und am Telefon wählen.');
            }
        }
        $r = self::aktion($ami, 'Originate', ['Channel' => 'PJSIP/' . $eigen, 'Context' => 'kfx-phone-local', 'Exten' => $nr, 'Priority' => 1,
            'CallerID' => (self::zielName($nr) ?? 'Wählen') . ' <' . $nr . '>', 'Timeout' => 30000, 'Async' => 'true'] + ($ruf !== '' ? ['ChannelId' => 'phruf-' . $ruf] : []) + ($direkt ? ['Variable' => self::DIREKT] : []));
        self::standVergessen();
        if (strtolower($r[0]['response'] ?? '') !== 'success') throw new \RuntimeException('Ihr Telefon ' . $eigen . ' ' . self::NICHT_DA . '. Ist es eingeschaltet und verbunden?');
        return $direkt ? 'Ihr Telefon ' . $eigen . ' wählt ' . $nr . '. Klingelt es stattdessen, bitte abheben.'
            : 'Ihr Telefon ' . $eigen . ' klingelt gleich. Nach dem Abheben wird ' . $nr . ' gewählt.';
    }

    /**
     * Link tel:… von einem PC (Agent, Starter-Schlüssel von der Basis geprüft): Das Telefon, das fest zu diesem Arbeitsplatz gehört,
     * wählt sofort. Ohne Telefon am Arbeitsplatz wird nichts gewählt; die Antwort nennt dann die Seite des Telefons mit der Nummer im
     * Wählfeld (dort gilt „Mein Telefon“ der angemeldeten Person). @return array{ok?:bool,url?:string}
     */
    public static function telLink(array $cfg, array $eingabe, string $host): array {
        $nr = self::nummerNormal(is_string($eingabe['nummer'] ?? null) ? $eingabe['nummer'] : '');
        if ($nr === null) throw new \InvalidArgumentException('Keine gültige Telefonnummer.');
        $platz = is_string($eingabe['arbeitsplatz'] ?? null) && preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $eingabe['arbeitsplatz']) ? '@' . $eingabe['arbeitsplatz'] : '';
        $eigen = $platz !== '' ? (string)(self::plaetze()[$platz] ?? '') : '';
        if ($eigen === '' || !in_array($eigen, array_map('strval', array_column($cfg['nebenstellen'] ?? [], 'nummer')), true)) {
            if (!preg_match('/^[A-Za-z0-9.-]{1,253}(?::\d{1,5})?$/D', $host)) throw new \RuntimeException('Diesem PC ist kein Telefon zugeordnet.');
            return ['url' => 'https://' . $host . tf_basis() . '/?waehlen=' . rawurlencode($nr)];
        }
        // Der Agent telefoniert hier selbst und wählt dann auch selbst; über den Starter-Schlüssel (kennt jeder PC) lässt sich an ihm nie ein Gespräch öffnen
        if (PcTelefon::amAgent($eigen)) throw new \InvalidArgumentException('Bitte am Symbol von Praxisherz an diesem Rechner wählen.');
        self::waehlenVon($cfg, $eigen, $nr);
        return ['ok' => true];
    }
}
