<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * KIM-Nachrichten als Anliegen: der Ordner `kim/` im Austausch mit dem Modul Dokumente (docs/MODUL-SCHNITTSTELLE.md). Dokumente ruft das KIM-Postfach ab
 * und verschickt; hier liegen nur Aufträge (Antwort, KIM zu einem anderen Anliegen, Ausnahme „an T2med geben“) und ihr Stand. Text, Name und PDFs gehen nur
 * verschlüsselt hinüber, der Empfänger steht nie im Auftrag: Dokumente nimmt den Absender der Nachricht bzw. schlägt den festen Eintrag selbst nach.
 * Was am Anliegen steht, ändert nur Vorgaenge (kim…).
 */
final class Kim {
    public const TEXT_MAX = 6000;
    /** So lange (Sekunden) darf ein Auftrag liegen, bis das Anliegen sagt, dass Dokumente ihn nicht abholt. */
    public const STOCKT = 1800;
    /** Abgeholt, aber so lange (Sekunden) ohne Stand: Ausgang ungeklärt. Dokumente sendet höchstens eine Stunde lang. */
    public const VERSCHOLLEN = 7200;
    /** So lange bleibt eine übernommene Nachricht höchstens im KIM-Postfach (Modul Dokumente); danach gibt es nichts mehr an T2med zu geben. */
    public const IM_POSTFACH = 3 * 86400;
    public const ARTEN = ['antwort', 'neu', 't2med', 't2med-zurueck'];
    /** Diese Aufträge verschicken etwas: Antwort auf eine KIM-Nachricht, KIM zu einem anderen Anliegen. */
    public const SCHREIBEN = ['antwort', 'neu'];
    public const BETREFF_MAX = 120;
    public const BETREFF = 'Ihre Anfrage an unsere Praxis';
    public const STAENDE = ['gesendet', 'fehler', 'ungeklaert', 'zurueck', 'frei', 'weg', 'abgeholt'];
    private const KENNUNG = '/^[0-9]{8}_[0-9]{6}_kim-[0-9a-f]{12}$/D';
    private const ANLIEGEN = '/^[A-Za-z0-9_-]{1,80}$/D';
    private const JOB = '/^[0-9a-f]{32}$/D';

    private static function ordner(): string { return Vorgaenge::$austauschDokumente . '/kim'; }

    /** Unterordner anlegen; ohne das Modul Dokumente fehlt schon der Austauschordner. Nicht über chmod: das nähme das geerbte setgid weg (Dienste laufen mit UMask 0077). */
    private static function da(string $unter = ''): bool {
        $ax = Vorgaenge::$austauschDokumente;
        if (!@is_dir($ax) || is_link($ax)) return false;
        foreach ([self::ordner(), ...($unter !== '' ? [self::ordner() . $unter] : [])] as $o) {
            if (is_link($o)) return false;
            if (is_dir($o)) continue;
            $u = umask(0007);
            $ok = @mkdir($o, 0770);
            umask($u);
            if (!$ok && !is_dir($o)) return false;
        }
        return true;
    }

    public static function kennung(string $id): bool { return preg_match(self::KENNUNG, $id) === 1; }
    /** Passt die Kennung zur Art? „neu“ gehört zu Anliegen, die nicht per KIM kamen, alles andere zu einer KIM-Nachricht. */
    private static function passt(string $art, mixed $kennung): bool { return is_string($kennung) && in_array($art, self::ARTEN, true) && ($art === 'neu' ? preg_match(self::ANLIEGEN, $kennung) === 1 && !self::kennung($kennung) : self::kennung($kennung)); }
    public static function auftragsnummer(string $job): bool { return preg_match(self::JOB, $job) === 1; }

    /** Dieses Modul versteht KIM-Anliegen: Erst mit dieser Marke übergibt Dokumente Textnachrichten, sonst bleiben sie im Postfach. */
    public static function bereitMelden(): void {
        if (is_file(self::ordner() . '/bereit') || is_file(self::entferntDatei()) || !self::da()) return;
        $u = umask(0007);
        @file_put_contents(self::ordner() . '/bereit', "1\n");
        umask($u);
    }

    private static function entferntDatei(): string { return Anlage::$data . '/.kim-entfernt'; }

    /** Modul wird entfernt: Marke weg, sonst gäbe Dokumente weiter Nachrichten her, die niemand liest. Der Minutendienst läuft noch kurz und darf sie nicht neu setzen. */
    public static function abmelden(): void {
        @touch(self::entferntDatei());
        if (!is_link(self::ordner())) @unlink(self::ordner() . '/bereit');
        Vorgaenge::einsammeln();                // was schon herübergegeben ist, bleibt so bei den Daten des Moduls
    }

    /** Modul (wieder) installiert oder aktualisiert. */
    public static function anmelden(): void { if (is_file(self::entferntDatei())) @unlink(self::entferntDatei()); }

    /** Eine kleine Datei des anderen Moduls lesen; null = fehlt, Verweis, zu groß oder kein JSON-Objekt dieser Fassung. */
    private static function lesen(string $datei): ?array {
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 4096) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['format'] ?? null) === 1 ? $d : null;
    }

    /**
     * Was Dokumente gerade kann: senden = Versand per KIM eingerichtet, t2med = der KIM-Filter hält Nachrichten zurück, neu = KIM auch zu anderen Anliegen,
     * anhaenge und anhang_max = so viele PDFs je Nachricht und so viele Bytes zusammen (0 = keine; eine ältere Fassung von Dokumente nennt nichts davon).
     * @return array{pub:string, senden:bool, t2med:bool, neu:bool, anhaenge:int, anhang_max:int}
     */
    public static function kann(): array {
        $d = self::lesen(self::ordner() . '/dokumente.json') ?? [];
        $pub = is_string($d['pub'] ?? null) ? base64_decode($d['pub'], true) : false;
        $ok = is_string($pub) && strlen($pub) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES;
        $senden = $ok && ($d['senden'] ?? false) === true;
        $zahl = $senden && is_int($d['anhaenge'] ?? null) && is_int($d['anhang_max'] ?? null) && $d['anhang_max'] > 0 ? max(0, min(KimAnhang::HOECHSTENS, $d['anhaenge'])) : 0;
        return ['pub' => $ok ? $pub : '', 'senden' => $senden, 't2med' => $ok && ($d['t2med'] ?? false) === true, 'neu' => $senden && ($d['neu'] ?? false) === true,
            'anhaenge' => $zahl, 'anhang_max' => $zahl > 0 ? $d['anhang_max'] : 0];
    }

    /** Eine Datei für Dokumente hinlegen: erst unter verborgenem Namen schreiben, dann umbenennen, damit nie eine halbe gelesen wird. */
    private static function hinlegen(string $ziel, string $name, string $inhalt): void {
        $tmp = $ziel . '/.' . $name . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $inhalt) === strlen($inhalt) && @chmod($tmp, 0660) && @rename($tmp, "$ziel/$name")) return;
        @unlink($tmp);
        throw new \RuntimeException('Der Austauschordner mit Dokumente ist nicht beschreibbar. Es wurde nichts verschickt.');
    }

    /**
     * Auftrag ablegen; gilt ab $ab. $geheim (text, wer, bei „neu“ auch betreff und an) ist nur für Dokumente lesbar, ebenso die PDFs in $pdfs (Liste {name, daten}).
     * Erst die Anhänge, dann der Auftrag; scheitert etwas, bleibt nichts liegen.
     */
    public static function ablegen(string $job, string $art, string $kennung, int $ab, array $geheim, iterable $pdfs = []): void {
        if (!self::auftragsnummer($job) || !self::passt($art, $kennung)) throw new \InvalidArgumentException('Unbekannter Auftrag.');
        $pub = self::kann()['pub'];
        if ($pub === '' || !self::da('/auftraege')) throw new \InvalidArgumentException('Das Modul Dokumente ist für KIM nicht bereit. Es wurde nichts verschickt.');
        try {
            $n = 0;
            foreach ($pdfs as $p) {
                if (++$n > KimAnhang::HOECHSTENS || !self::da('/anhaenge')) throw new \RuntimeException('Die Anhänge ließen sich nicht übergeben. Es wurde nichts verschickt.');
                self::hinlegen(self::ordner() . '/anhaenge', "$job-$n.enc", sodium_crypto_box_seal($p['daten'], $pub));
                $geheim['anhaenge'][] = ['n' => $n, 'name' => $p['name'], 'sha256' => hash('sha256', $p['daten']), 'groesse' => strlen($p['daten'])];
            }
            $box = base64_encode(sodium_crypto_box_seal((string)json_encode($geheim, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $pub));
            self::hinlegen(self::ordner() . '/auftraege', $job . '.json', (string)json_encode(['format' => 1, 'art' => $art, 'kennung' => $kennung, 'ab' => $ab, 'box' => $box]));
        } catch (\Throwable $e) {
            self::anhaengeWeg($job);
            throw $e;
        }
    }

    private static function anhaengeWeg(string $job): void {
        if (is_link(self::ordner()) || is_link(self::ordner() . '/anhaenge')) return;
        for ($n = 1; $n <= KimAnhang::HOECHSTENS; $n++) @unlink(self::ordner() . "/anhaenge/$job-$n.enc");
    }

    /** Auftrag wegnehmen, bevor Dokumente ihn (durch Umbenennen) an sich nimmt; danach seine Anhänge. true = er wird sicher nicht ausgeführt. */
    public static function wegnehmen(string $job): bool {
        if (!self::auftragsnummer($job) || !self::da('/auftraege') || !@unlink(self::ordner() . '/auftraege/' . $job . '.json')) return false;
        self::anhaengeWeg($job);
        return true;
    }

    /** Aufträge, die Dokumente seit STOCKT Sekunden nicht abgeholt hat: Auftrag → Kennung des Anliegens. */
    public static function liegenGeblieben(int $jetzt): array {
        $aus = [];
        foreach (@glob(self::ordner() . '/auftraege/*.json') ?: [] as $f) {
            if ((int)@filemtime($f) > $jetzt - self::STOCKT || ($d = self::lesenGross($f)) === null) continue;
            if (self::auftragsnummer($job = basename($f, '.json')) && in_array($art = (string)($d['art'] ?? ''), self::SCHREIBEN, true) && self::passt($art, $d['kennung'] ?? null)) $aus[$job] = (string)$d['kennung'];
        }
        return $aus;
    }

    /** Liegt der Auftrag noch da? */
    public static function liegt(string $job): bool { return self::auftragsnummer($job) && is_file(self::ordner() . '/auftraege/' . $job . '.json'); }

    /** Eigener Auftrag: mit dem verschlüsselten Text größer als die Dateien von Dokumente. */
    private static function lesenGross(string $f): ?array {
        $d = is_link($f) || (int)@filesize($f) > 65536 ? null : json_decode((string)@file_get_contents($f), true);
        return is_array($d) ? $d : null;
    }

    /**
     * Meldungen von Dokumente an $tun(job, {kennung, art, stand, grund, zeit}) geben und danach löschen. Erst wenn sie am Anliegen steht, verschwindet die
     * Datei; scheitert das, kommt sie beim nächsten Mal wieder (höchstens einen Tag lang).
     */
    public static function staende(callable $tun): void {
        if (is_link(self::ordner()) || is_link(self::ordner() . '/stand')) return;
        foreach (@glob(self::ordner() . '/stand/*.json') ?: [] as $f) {
            $d = self::lesen($f);
            $job = basename($f, '.json');
            if ($d !== null && self::auftragsnummer($job) && is_string($d['art'] ?? null) && self::passt($d['art'], $d['kennung'] ?? null) && in_array($d['stand'] ?? null, self::STAENDE, true)) {
                $grund = is_string($d['grund'] ?? null) ? trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $d['grund'])) : '';
                $zeit = is_int($d['zeit'] ?? null) && $d['zeit'] > 0 && $d['zeit'] <= time() + 300 ? $d['zeit'] : time();
                try { $tun($job, ['kennung' => $d['kennung'], 'art' => $d['art'], 'stand' => $d['stand'], 'grund' => mb_substr($grund, 0, 300), 'zeit' => $zeit]); }
                catch (\Throwable $e) {
                    error_log('telefon: Stand einer KIM-Nachricht ließ sich nicht vermerken (' . get_class($e) . ').');
                    if ((int)@filemtime($f) > time() - 86400) continue;
                }
            }
            @unlink($f);
        }
    }

    // ---- Am Anliegen (stand.kim: Liste {job, art antwort|neu|t2med, zeit, name, stand, grund, da, gesehen, zurueck}) ------------------------
    /** @return list<array> */
    public static function auftraege(array $stand, string $art = ''): array {
        return array_values(array_filter((array)($stand['kim'] ?? []), static fn($x): bool => is_array($x) && is_string($x['job'] ?? null) && ($art === '' || ($x['art'] ?? '') === $art)));
    }

    /** Was von hier aus per KIM geschrieben wurde: Antworten und Nachrichten zu anderen Anliegen. @return list<array> */
    public static function antworten(array $stand): array { return array_values(array_filter(self::auftraege($stand), static fn(array $x): bool => in_array($x['art'] ?? '', self::SCHREIBEN, true))); }

    /** Freigabe für T2med, die noch läuft (wartet, liegt für T2med bereit oder wird gerade zurückgenommen); null = keine. */
    public static function beiT2med(array $stand): ?array {
        foreach (array_reverse(self::auftraege($stand, 't2med')) as $x) if (in_array($x['stand'] ?? '', ['wartet', 'frei', 'holt'], true)) return $x;
        return null;
    }

    /** Antwort, die nicht oder nicht sicher hinausging und die noch niemand gesehen hat. */
    public static function fehler(array $stand): ?array {
        foreach (array_reverse(self::antworten($stand)) as $x) if (in_array($x['stand'] ?? '', ['fehler', 'ungeklaert', 'stockt', 'unzustellbar'], true) && empty($x['gesehen'])) return $x;
        return null;
    }

    /** Steht „Ausnahme: an T2med geben …“ im Menü? Nur solange der Filter läuft und die Nachricht noch im Postfach liegen kann; sonst fehlt die Zeile ganz. */
    public static function t2medGeht(array $v, ?int $jetzt = null): bool {
        if (!self::kennung((string)($v['id'] ?? '')) || isset($v['fehler']) || !in_array($v['ort'] ?? '', ['offen', 'erledigt'], true) || self::beiT2med($v['stand']) !== null) return false;
        foreach (self::auftraege($v['stand'], 't2med') as $x) if (in_array($x['stand'] ?? '', ['abgeholt', 'weg'], true)) return false;
        return Vorgaenge::eingang((string)$v['id'], (string)$v['ort']) > ($jetzt ?? time()) - self::IM_POSTFACH && self::kann()['t2med'];
    }

    /** Stand eines Auftrags in einem Satz (Anzeige am Anliegen und „Alle Schritte“). */
    public static function satz(array $x): string {
        $grund = trim((string)($x['grund'] ?? ''));
        $grund = $grund !== '' ? ' ' . rtrim($grund, '.') . '.' : '';
        if (($x['art'] ?? '') === 't2med') return match ($x['stand'] ?? '') {
            'wartet', 'frei' => 'T2med holt die Nachricht beim nächsten Abruf.',
            'holt' => 'Die Weitergabe an T2med wird zurückgenommen.',
            'zurueck' => 'Die Weitergabe an T2med wurde zurückgenommen.',
            'abgeholt' => 'Nicht mehr im KIM-Postfach, vermutlich von T2med abgeholt.',
            'weg' => 'Die Nachricht liegt nicht mehr im KIM-Postfach und ging nicht an T2med.',
            default => 'Die Nachricht ging nicht an T2med.' . $grund,
        };
        $was = ($x['art'] ?? '') === 'neu' ? 'Die KIM-Nachricht' : 'Die Antwort per KIM';
        return match ($x['stand'] ?? '') {
            'wartet' => $was . ' wird verschickt.',
            'gesendet' => $was . ' ist verschickt.',
            'unzustellbar' => $was . ' kam als unzustellbar zurück.' . $grund . ' Bitte die Praxis auf anderem Weg erreichen.',
            'stockt' => $was . ' ist noch nicht hinaus. Das Modul Dokumente hat sie nicht abgeholt; sie geht hinaus, sobald es wieder läuft. Bitte nicht noch einmal schicken.',
            'ungeklaert' => 'Ob ' . lcfirst($was) . ' ankam, ist ungeklärt.' . $grund . ' Praxisherz schickt sie nicht von selbst noch einmal. Bitte beim Empfänger nachfragen.',
            default => $was . ' ging nicht hinaus.' . $grund,
        };
    }
}
