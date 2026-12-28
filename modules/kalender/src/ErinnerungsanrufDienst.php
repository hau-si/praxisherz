<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Der Austausch zum automatischen Anruf vor dem Termin (Ordner kalender_telefon/ansage; docs/MODUL-SCHNITTSTELLE.md, „Erinnerungsanruf“) und der Dienst praxisherz-kalender-anrufe. Offen liegt dort nur,
 * dass jetzt ein Anruf fällig ist, und welche Uhrzeiten das Telefon sprechen können muss. Wen es anruft, fragt es kurz vor dem Wählen; Uhrzeit und Terminart bekommt es erst, wenn das Geburtsdatum
 * stimmt. Fragen sind für den Kalender versiegelt, Antworten mit einem Schlüssel verschlüsselt, der nur in der Frage steht.
 */
final class ErinnerungsanrufDienst {
    /** So lange darf ein Anruf auf das Telefon warten (Sekunden), es sieht jede Minute nach. */
    public const ABHOLEN = 180;
    /** Länger dauert keiner: warten, klingeln und Gespräch zusammen */
    public const LAENGE = 720;
    public const ANSAGEN_MAX = 200;
    /** Falsche Geburtsdaten je Anruf */
    private const FALSCH = 3;
    private const NAME = '/^([0-9a-f]{32})\.json$/D';
    /** So lange gilt eine Frage (Sekunden) */
    private const FRIST = ['wen' => 10, 'geburt' => 10, 'wahl' => 10, 'ende' => 300];
    /** telefon.json wird mindestens alle zehn Minuten erneuert. */
    private const TELEFON_ALT = 1800;
    /** So lange wartet ein Probeanruf auf fertige Ansagen (Sekunden) */
    private const WARTEN = 600;
    private const REST = 900;
    /** Was das Telefon melden darf */
    private const STAENDE = ['ok', 'ablauf', 'stimme', 'ansagen', 'leitung'];
    /** Ende des Anrufs, wie das Telefon es meldet; alles andere zählt als „fehler“ */
    private const ENDE = ['nicht_da', 'still', 'falsch', 'belegt', 'fehler'];
    private const WAHL = [1 => 'bestaetigt', 2 => 'verlegen', 3 => 'abgesagt', 9 => 'keine'];

    public static function ordner(string $unter = ''): string { return Anliegen::$austausch . '/ansage' . ($unter !== '' ? '/' . $unter : ''); }

    // ---- Was das Telefon wissen muss --------------------------------------------------------------------------------

    /** Ordner, Schlüssel und bereit.json; geschrieben wird nur, was sich ändert. Wirft nie. */
    public static function bereitstellen(\PraxisherzModul $k): void {
        try {
            $an = Erinnerungsanruf::an() || Erinnerungsanruf::probe() !== '';
            if (!Anliegen::ordnerDa() || (!$an && !Erinnerung::an() && !is_file(self::ordner('bereit.json')))) return;     // schon mit der Erinnerung: Das Telefon nennt dann seine Geräte für den Probeanruf
            foreach (['', 'auftraege', 'antworten'] as $u) {
                $o = self::ordner($u);
                if (is_link($o) || (!is_dir($o) && !@mkdir($o, 0770) && !is_dir($o))) return;
                @chmod($o, 0770);
            }
            $arten = [];
            if ($an && $k->darfNennen('termin')) foreach (Terminarten::liste() as $a) if (Erinnerungsanruf::passt($a)) $arten[(string)$a['kennung']] = (string)$a['name'];
            foreach (['schluessel.json' => ['format' => 1, 'pk' => Menue::b64(Menue::schluessel($k)['pk'])],
                'bereit.json' => ['format' => 1, 'an' => $an, 'ansagen' => $an ? Erinnerungsanruf::ansagen(Oeffnung::paket($k)) : [], 'arten' => (object)$arten]] as $n => $d) {
                $neu = (string)json_encode($d, JSON_UNESCAPED_UNICODE);
                if (@file_get_contents($f = self::ordner($n)) !== $neu) Menue::schreiben($f, $neu);
            }
        } catch (\Throwable $e) { self::protokoll($e); }
    }

    /** Was das Telefon zuletzt gemeldet hat @return array{stand:string, neu:bool, fehlt:list<string>, telefone:list<array{nummer:string, name:string}>} stand '' = es meldet sich nicht, neu = es kennt die heutige bereit.json noch nicht */
    private static function meldung(): array {
        $f = self::ordner('telefon.json');
        clearstatcache(true, $f);
        $d = !is_link($f) ? json_decode((string)@file_get_contents($f, false, null, 0, 65536), true) : null;
        $o = ['stand' => '', 'neu' => true, 'fehlt' => [], 'telefone' => []];
        if (!is_array($d) || ($d['format'] ?? null) !== 1) return $o;
        if (in_array($d['stand'] ?? null, self::STAENDE, true) && abs(time() - (int)@filemtime($f)) <= self::TELEFON_ALT) $o['stand'] = $d['stand'];
        $o['neu'] = ($d['bereit'] ?? null) !== hash('sha256', (string)@file_get_contents(self::ordner('bereit.json')));
        foreach (array_slice(is_array($d['fehlt'] ?? null) ? $d['fehlt'] : [], 0, self::ANSAGEN_MAX) as $x) if (is_string($x) && preg_match('/^(morgen|[1-5])-\d{4}$/D', $x)) $o['fehlt'][] = $x;
        foreach (array_slice(is_array($d['telefone'] ?? null) ? $d['telefone'] : [], 0, 100) as $x)
            if (is_array($x) && is_string($x['nummer'] ?? null) && preg_match('/^\d{2,6}$/D', $x['nummer'])) $o['telefone'][] = ['nummer' => $x['nummer'], 'name' => mb_substr((string)preg_replace('/[\x00-\x1F]/', ' ', is_string($x['name'] ?? null) ? $x['name'] : ''), 0, 60)];
        return $o;
    }
    public static function telefon(): string { return self::meldung()['stand']; }
    /** Eigene Telefone, auch wenn die Meldung schon älter ist @return list<array{nummer:string, name:string}> */
    public static function telefone(): array { return self::meldung()['telefone']; }

    /** Zustand in einem Satz @return array{art:string, text:string} art: aus | gelb | rot | an */
    public static function zustand(): array {
        if (!Erinnerungsanruf::eingeschaltet()) return ['art' => 'aus', 'text' => 'Es wird niemand angerufen.'];
        if (!Erinnerung::an()) return ['art' => 'rot', 'text' => 'Die Terminerinnerung ist aus, deshalb wird niemand angerufen.'];
        if (Sicherungshalt::an()) return ['art' => 'rot', 'text' => 'Angehalten, bis ein Admin bestätigt. ' . Sicherungshalt::TEXT];
        return match (self::telefon()) {
            'ok' => ['art' => 'an', 'text' => 'Läuft.'],
            'ansagen' => ['art' => 'gelb', 'text' => 'Die Ansagen entstehen gerade. Das dauert ein paar Minuten.'],
            'ablauf' => ['art' => 'rot', 'text' => 'Das Telefon nutzt das ausführliche Menü. Bitte im Telefon auf „Einfach“ stellen.'],
            'stimme' => ['art' => 'rot', 'text' => 'Im Telefon ist noch keine Stimme eingerichtet.'],
            'leitung' => ['art' => 'rot', 'text' => 'Im Telefon ist keine Leitung für Anrufe nach draußen eingerichtet.'],
            default => ['art' => 'gelb', 'text' => 'Das Telefon hat sich noch nicht gemeldet. Das dauert etwa eine Minute.'],
        };
    }

    // ---- Dienst -----------------------------------------------------------------------------------------------------

    /**
     * Alle fünf Minuten und beim Probeanruf: Anrufe beginnen, einen nach dem anderen, und die Fragen des Telefons beantworten. Endet nie mitten in einem Anruf. $warten = 0 beendet nach einer Runde (Tests)
     */
    public static function lauf(\PraxisherzModul $k, ?int $warten = null): void {
        @unlink(Erinnerungsanruf::marke('jetzt'));                                                    // zuerst: Kommt währenddessen ein neuer Probeanruf, geht er nicht verloren
        $uhr = static fn(): int => intdiv(hrtime(true), 1_000_000_000);
        $start = $uhr(); $zahl = 0;
        self::reste();
        self::bereitstellen($k);
        while ($uhr() - $start < 2700) {                                                              // danach macht der nächste Lauf weiter
            $m = self::meldung();
            // Kennt das Telefon eine neue Uhrzeit noch nicht, weiß auch niemand, ob es sie sprechen kann: dann beim nächsten Mal
            $z = !$m['neu'] && in_array($m['stand'], ['ok', 'ansagen'], true) && !($m['stand'] === 'ansagen' && $m['fehlt'] === []) ? Erinnerungsanruf::naechster($k, $m['fehlt']) : null;
            if ($z === null) {
                if (Erinnerungsanruf::probe() === '' || $uhr() - $start >= ($warten ?? self::WARTEN)) break;
                sleep(2);
                continue;
            }
            self::ruf($z['ruf']);
            $zahl++;
            while (Speicher::zahl("SELECT COUNT(*) FROM anrufe WHERE id = ? AND stand <> 'fertig'", [$z['id']])) {
                try { self::runde($k); } catch (\Throwable $e) { self::protokoll($e); sleep(1); }
                if ($warten === 0) return;
                usleep(200000);
                Erinnerungsanruf::haengt();
            }
            @unlink(self::ordner('ruf.json'));
        }
        Erinnerungsanruf::nachsehen($k);
        self::bereitstellen($k);
        Erinnerungsanruf::markeSetzen();
        if ($zahl) echo $zahl === 1 ? "1 Anruf.\n" : "$zahl Anrufe.\n";
    }

    /** Das Telefon anstoßen: nur, dass jetzt ein Anruf fällig ist, nicht wer oder wann */
    private static function ruf(string $ruf): void { if (!Menue::schreiben(self::ordner('ruf.json'), (string)json_encode(['format' => 1, 'ruf' => $ruf, 'bis' => time() + self::ABHOLEN - 20]))) throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }

    /** Nie der Text eines Fehlers: Er könnte Angaben enthalten. */
    private static function protokoll(\Throwable $e): void { error_log('kalender anruf: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }

    /** Fragen des Telefons beantworten, jede einmal: Die Datei ist weg, bevor etwas geschieht. @return int Zahl */
    public static function runde(\PraxisherzModul $k): int {
        $n = 0;
        clearstatcache();
        foreach (@scandir($o = self::ordner('auftraege')) ?: [] as $name) {
            if (!preg_match(self::NAME, $name, $m)) continue;
            $f = $o . '/' . $name;
            $roh = is_link($f) || !is_file($f) || (int)@filesize($f) > MenueAuftrag::GROSS ? '' : (string)@file_get_contents($f);
            if (!@unlink($f)) throw new \RuntimeException('Auftrag nicht löschbar.');
            $d = $roh !== '' ? MenueAuftrag::oeffnen(Menue::schluessel($k), $roh, 'ansage', $m[1]) : null;
            if (!$d || !is_string($d['art'] ?? null) || !isset(self::FRIST[$d['art']]) || !is_string($d['ruf'] ?? null) || !preg_match('/^[0-9a-f]{32}$/D', $d['ruf'])) continue;
            $n++;
            $a = self::antwort($k, $d);
            $schluessel = is_string($d['k'] ?? null) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $d['k']) ? (string)base64_decode(strtr($d['k'], '-_', '+/')) : '';
            if (strlen($schluessel) !== 32) continue;                                                 // „ende“ braucht keine Antwort
            $nonce = random_bytes(12);
            Menue::schreiben(self::ordner('antworten') . '/' . $name, (string)json_encode(['format' => 1, 'auftrag' => $m[1], 'nonce' => Menue::b64($nonce),
                'ct' => Menue::b64(sodium_crypto_aead_chacha20poly1305_ietf_encrypt((string)json_encode(['format' => 1] + $a), MenueAuftrag::INFO . '|antwort|' . $m[1], $nonce, $schluessel))]));
        }
        return $n;
    }

    /** @return array<string,mixed> stand: anrufen | ok | falsch | schluss | weg */
    private static function antwort(\PraxisherzModul $k, array $d): array {
        $jetzt = time(); $weg = ['stand' => 'weg'];
        $rechtzeitig = is_int($d['zeit'] ?? null) && $d['zeit'] <= $jetzt + 5 && $jetzt <= $d['zeit'] + self::FRIST[$d['art']];
        $z = Speicher::zeile("SELECT * FROM anrufe WHERE ruf = ? AND stand <> 'fertig'", [$d['ruf']]);
        if (!$z || !$rechtzeitig) return $weg;
        $probe = $z['termin'] === null;
        if ($d['art'] === 'ende') {
            $a = in_array($d['ausgang'] ?? null, self::ENDE, true) ? $d['ausgang'] : 'fehler';
            // Wer die Uhrzeit gehört und dann aufgelegt hat, ist erinnert; ob er kommt, fragt das Team
            Erinnerungsanruf::beenden($z, (int)$z['gehoert'] ? 'offen' : $a);
            return ['stand' => 'ok'];
        }
        if ($d['art'] === 'wen') {
            if ($z['stand'] !== 'wartet') return $weg;
            $g = $probe ? null : Erinnerungsanruf::gilt($k, (int)$z['termin']);
            $nummer = $probe ? Erinnerungsanruf::probe() : ($g['nummer'] ?? '');
            if ($nummer === '') { Erinnerungsanruf::beenden($z, 'weg'); return $weg; }
            // Ab hier zählt er als Versuch, auch wenn gleich alles stehen bleibt
            return Speicher::tun("UPDATE anrufe SET stand = 'laeuft' WHERE id = ? AND stand = 'wartet'", [$z['id']]) ? ['stand' => 'anrufen', 'nummer' => $nummer, 'intern' => $probe] : $weg;
        }
        $t = $probe ? null : Erinnerungsanruf::steht($k, (int)$z['termin']);
        if ($z['stand'] !== 'laeuft' || (!$probe && !$t)) return $weg;
        if ($d['art'] === 'geburt') {
            if ((int)$z['falsch'] >= self::FALSCH) return ['stand' => 'schluss'];
            $soll = $probe ? Erinnerungsanruf::PROBE['geburt'] : (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string)(Kontakt::eintrag($t['patient'])['geburt'] ?? ''), $m) ? $m[3] . $m[2] . $m[1] : '');
            if ($soll === '' || !is_string($d['geburt'] ?? null) || !hash_equals($soll, $d['geburt'])) {
                Speicher::tun('UPDATE anrufe SET falsch = falsch + 1 WHERE id = ?', [$z['id']]);
                return ['stand' => (int)$z['falsch'] + 1 >= self::FALSCH ? 'schluss' : 'falsch'];
            }
            Speicher::tun('UPDATE anrufe SET gehoert = 1 WHERE id = ?', [$z['id']]);
            return ['stand' => 'ok', 'ansage' => $probe ? sprintf('morgen-%04d', Erinnerungsanruf::PROBE['minute']) : Erinnerungsanruf::ansage($t['beginn'], Zeit::heute()),
                'art' => !$probe && $k->darfNennen('termin') ? (string)$t['terminart'] : ''];
        }
        $w = self::WAHL[is_int($d['wahl'] ?? null) ? $d['wahl'] : 0] ?? '';
        if ($w === '' || !(int)$z['gehoert']) return $weg;
        return Speicher::schreiben(static function () use ($k, $z, $w, $probe, $t): array {
            if (!Erinnerungsanruf::beenden($z, $w)) return ['stand' => 'weg'];
            if ($probe) return ['stand' => 'ok'];
            if ($w === 'abgesagt') foreach ([(int)$t['id'], ...Mehrere::mitDavor((int)$t['id'])] as $x) Termine::absagen($k, $x, 'Patient am Telefon', null, Termine::WUNSCH);
            else Speicher::verlauf($k, (int)$t['id'], Speicher::zahl('SELECT COALESCE(person, 0) FROM termine WHERE id = ?', [$t['id']]) ?: null, Erinnerungsanruf::FERTIG[$w], 'automatischer Anruf');
            if ($w === 'keine') Erinnerungsanruf::merken($k, $t['patient'], false, 'Patient am Telefon');
            return ['stand' => 'ok'];
        });
    }

    /** Reste, die niemand mehr abholt (Dienst und Pflege) */
    public static function reste(): void {
        foreach (['', 'auftraege', 'antworten'] as $u) foreach (@scandir($o = self::ordner($u)) ?: [] as $n)
            if (($u === '' ? $n === 'ruf.json' || (str_starts_with($n, '.') && str_ends_with($n, '.tmp')) : !in_array($n, ['.', '..'], true)) && abs(time() - (int)@filemtime($o . '/' . $n)) > self::REST) @unlink($o . '/' . $n);
    }
}
