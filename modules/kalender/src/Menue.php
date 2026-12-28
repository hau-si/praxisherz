<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Termine im Telefonmenü buchen, je Terminart eingeschaltet (docs/MODUL-SCHNITTSTELLE.md, „Termine im Telefonmenü“): Schalter, Zustand, Lebenszeichen und Dienst. Der Kalender allein vergibt; das Telefon kennt nur die Zeiten, die
 * er ihm gerade hält, und sagt „gebucht“ erst nach seiner Antwort. Welche Zeiten: MenueAngebot; halten, buchen, loslassen: MenueAuftrag; Patient zuordnen: MenuePatient.
 * Austausch im Ordner kalender_telefon/menue: bereit.json beschreibt den Akuttermin und ist das Lebenszeichen, arten.json gibt es nur, wenn eine weitere Terminart dabei ist.
 * Der Schalter ist die Spalte terminarten.telefon, Vorgabe aus. Wo eine Methode $art nimmt, meint '' alle eingeschalteten Terminarten zusammen.
 */
final class Menue {
    /** So lange hält eine Zeit ab dem Auftrag „halten“ (Sekunden); nie verlängert. */
    public const HALTEN = 300;
    /** Älter darf bereit.json für das Telefon nicht sein (Sekunden); erneuert wird sie alle zwanzig. */
    public const ALT = 45;
    /** telefon.json kommt jede Minute; ist sie älter, meldet sich das Telefon nicht. */
    private const TELEFON_ALT = 300;
    /** So lange nach dem Einschalten ist es normal, dass Dienst und Telefon sich noch nicht gemeldet haben. */
    private const ANLAUF = 300;
    /** So viele Ansagen für Uhrzeiten nimmt das Telefon höchstens (telefon/lib/kzf_akut.py: MAX_UHRZEITEN). */
    public const ANSAGEN_MAX = 600;
    /** Ab so vielen Buchungen in 15 Minuten fragt die Tagesliste nach. */
    public const VIELE = 6;
    /** Was das Telefon in telefon.json melden darf */
    private const STAENDE = ['ok', 'ki', 'ablauf', 'taste', 'stimme', 'aufnahme', 'ordner', 'ansagen', 'ausfall'];

    // ---- Schalter ---------------------------------------------------------------------------------------------------

    /** So viele Terminarten nennt das Menü höchstens: Mehr merkt sich am Telefon niemand. */
    public const ARTEN_MAX = 4;
    public const ZU_VIELE = 'Am Telefon gehen höchstens vier Terminarten. Bitte zuerst eine andere ausschalten.';
    /** So lang ist ein Name in der Ansage höchstens. */
    public const NAME_MAX = 40;
    /** So weit im Voraus am Telefon buchbar (Tage) */
    public const TAGE = [7 => 'die nächsten 7 Tage', 14 => 'die nächsten 2 Wochen', 28 => 'die nächsten 4 Wochen'];

    /** Der Akuttermin: im Menü immer die Taste 1, mit eigenen Ansagen und Regeln */
    public static function art(): string { return Online::art(); }
    /** Wovon Tagesliste und Hinweise sprechen: der Name der einen Terminart oder „Termine“ */
    public static function name(): string { $a = Speicher::zeilen('SELECT name FROM terminarten WHERE telefon = 1'); return count($a) === 1 ? (string)$a[0]['name'] : 'Termine'; }
    /** So heißt sie in der Ansage */
    public static function ansagename(array $a): string { return $a['telefon_name'] !== '' ? (string)$a['telefon_name'] : (string)$a['name']; }

    public static function eingeschaltet(string $art = ''): bool { return $art === '' ? Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE telefon = 1') > 0 : (int)(Terminarten::eine($art)['telefon'] ?? 0) === 1; }

    /** Eingeschaltet, und die Terminart passt noch dazu; in der Reihenfolge der Tasten, der Akuttermin zuerst. @return list<array<string,mixed>> */
    public static function arten(): array {
        $o = array_values(array_filter(Speicher::zeilen('SELECT * FROM terminarten WHERE telefon = 1 AND aktiv = 1 ORDER BY kennung <> ?, pos, name, kennung', [self::art()]), static fn(array $a): bool => !Anruf::istAnruf($a)));
        return array_slice($o, 0, self::ARTEN_MAX);
    }
    public static function an(string $art = ''): bool { $a = self::arten(); return $art === '' ? $a !== [] : in_array($art, array_column($a, 'kennung'), true); }

    /** @return array{name:string, zeit:int}|null */
    private static function vermerk(string $name): ?array { $d = json_decode(Speicher::wert($name), true); return is_array($d) ? $d + ['name' => '', 'zeit' => 0] : null; }
    /** Angehalten? @return array{name:string, zeit:int}|null */
    public static function halt(): ?array { return self::vermerk('menue_halt'); }

    /** Nimmt das Menü neue Anrufe an? Was schon gehalten wird, darf auch danach noch gebucht werden. */
    public static function nimmtAn(string $art = ''): bool { return self::an($art) && !self::halt(); }

    /** Warum lässt es sich gerade nicht einschalten? '' = geht. */
    public static function geht(string $art): string {
        $a = Terminarten::eine($art);
        return match (true) {
            !Anliegen::ordnerDa() => 'Dafür braucht es das Modul Telefon (Einrichtung → Module).',
            !(int)($a['aktiv'] ?? 0) => 'Diese Terminart ist ausgeschaltet. Bitte zuerst bei „Vergeben“ auf „ja“ stellen.',
            Anruf::istAnruf((array)$a) => 'Diese Terminart ist als Telefontermin eingestellt. Am Telefon buchen geht nur für Termine in der Praxis.',
            !Zeitplan::hatZeiten($art) => 'Bitte zuerst Terminzeiten eintragen.',
            default => '',
        };
    }

    /**
     * Eine Terminart ein- oder ausschalten ($art = '' ist der Akuttermin): telefon, gesperrt = Haken „in T2med gesperrt“ (derselbe wie unter „Online buchen“), nur nötig, solange dort etwas offen ist;
     * bei weiteren Terminarten auch telefon_name, telefon_tage, telefon_min. @return string Meldung
     */
    public static function speichern(\PraxisherzModul $k, array $in, string $wer, string $art = ''): string {
        $art = $art !== '' ? $art : self::art();
        $a = Terminarten::eine($art) ?? throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        $an = !empty($in['telefon']); $war = (int)$a['telefon'] === 1; $akut = $art === self::art();
        [$name, $tage, $min] = $akut ? [(string)$a['telefon_name'], (int)$a['telefon_tage'], (int)$a['telefon_min']] : self::felder($a, $in);
        if ($an && ($grund = self::geht($art)) !== '') throw new \InvalidArgumentException($grund);
        $paket = Oeffnung::paket($k);
        if ($an && empty($in['gesperrt']) && T2medSperre::unbestaetigt($art, $paket) !== '') throw new \InvalidArgumentException('Bitte zuerst bestätigen, dass diese Zeiten in T2med gesperrt sind.');
        $wieder = false;
        Speicher::schreiben(static function () use ($an, $war, $wer, $paket, $art, $in, $name, $tage, $min, &$wieder): void {
            // Angehalten bleibt angehalten, solange noch eine andere Terminart dabei ist
            $wieder = $an && !$war && !self::eingeschaltet();
            if ($an && !$war && Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE telefon = 1') >= self::ARTEN_MAX) throw new \InvalidArgumentException(self::ZU_VIELE);
            if ($an && !empty($in['gesperrt'])) T2medSperre::bestaetigen($art, mb_substr($wer, 0, 120), $paket);
            Speicher::tun('UPDATE terminarten SET telefon = ?, telefon_name = ?, telefon_tage = ?, telefon_min = ? WHERE kennung = ?', [(int)$an, $name, $tage, $min, $art]);
            if ($wieder || !self::eingeschaltet()) self::merken('menue_halt', null);
            if ($an !== $war) self::merken('menue_an', self::eingeschaltet() ? $wer : null);
        });
        if ($an) self::anstossen($k);
        elseif ($akut || !self::eingeschaltet()) self::zu();
        if (is_file(self::ordner('arten.json'))) try { self::artenMelden(self::artenBereit($k)); } catch (\RuntimeException) { /* der Dienst holt es nach; „halten“ prüft den Schalter ohnehin */ }
        if ($an) return $war ? 'Gespeichert.' : ($akut ? 'Eingeschaltet. In etwa einer Minute lassen sich Termine am Telefon buchen.' : $a['name'] . ' ist in einigen Minuten am Telefon buchbar, sobald die neuen Ansagen gesprochen sind.');
        return !$war ? 'Gespeichert.' : (self::eingeschaltet() ? $a['name'] . ' ist am Telefon nicht mehr buchbar. Schon gebuchte Termine bleiben.' : 'Ausgeschaltet. Terminwünsche am Telefon werden wieder aufgenommen. Schon gebuchte Termine bleiben.');
    }

    /** Name in der Ansage, Tage im Voraus und Minuten vorher einer weiteren Terminart; was fehlt, bleibt. @return array{0:string, 1:int, 2:int} */
    private static function felder(array $a, array $in): array {
        $zahl = static fn(string $f): int => !array_key_exists($f, $in) ? (int)$a[$f] : (is_scalar($in[$f]) && ctype_digit((string)$in[$f]) ? (int)$in[$f] : -1);
        [$tage, $min] = [$zahl('telefon_tage'), $zahl('telefon_min')];
        if (!isset(self::TAGE[$tage])) throw new \InvalidArgumentException('Bitte wählen, wie weit im Voraus am Telefon buchbar ist.');
        if (!isset(OnlineArten::SPAETESTENS[$min])) throw new \InvalidArgumentException('Bitte wählen, bis wann vorher am Telefon buchbar ist.');
        $name = array_key_exists('telefon_name', $in) ? trim((string)preg_replace('/[\x00-\x1f\x7f<>\s]+/u', ' ', is_string($in['telefon_name']) ? $in['telefon_name'] : '')) : (string)$a['telefon_name'];
        if ($name === $a['name']) $name = '';
        if (mb_strlen($name) > self::NAME_MAX || (!empty($in['telefon']) && mb_strlen($name !== '' ? $name : (string)$a['name']) > self::NAME_MAX)) throw new \InvalidArgumentException('Bitte einen kürzeren Namen für die Ansage eintragen, höchstens ' . self::NAME_MAX . ' Zeichen.');
        return [$name, $tage, $min];
    }

    /** Notschalter: ab sofort bietet das Telefon nichts mehr an. */
    public static function anhalten(string $wer): void {
        if (!self::halt()) self::merken('menue_halt', $wer);
        self::zu();
    }

    public static function weiter(\PraxisherzModul $k): void {
        self::merken('menue_halt', null);
        self::merken('menue_an', (string)(self::vermerk('menue_an')['name'] ?? ''));          // bis das Telefon es weiß, vergehen ein paar Sekunden
        self::anstossen($k);
    }

    private static function merken(string $name, ?string $wer): void { Speicher::setzen($name, $wer === null ? '' : (string)json_encode(['name' => mb_substr($wer, 0, 120), 'zeit' => Zeit::jetzt()], JSON_UNESCAPED_UNICODE)); }

    // ---- Gehaltene Zeiten -------------------------------------------------------------------------------------------

    /**
     * Zeiten, die an diesem Tag gerade jemand am Telefon wählt. kaestchen = belegte Kästchen, geschrieben wie die Schlüssel von Frei::belegt()
     * @return list<array{terminart:string, beginn:int, ende:int, kontingent:int, kaestchen:list<string>}>
     */
    public static function gehalten(string $tag): array {
        return array_map(static fn(array $z): array => ['terminart' => (string)$z['terminart'], 'beginn' => (int)$z['beginn'], 'ende' => (int)$z['ende'], 'kontingent' => (int)$z['kontingent'],
            'kaestchen' => array_map(static fn(array $x): string => $x[0] . '.' . $x[1] . '.' . $x[2], (array)json_decode((string)$z['zellen'], true))], Speicher::zeilen("SELECT * FROM menue WHERE stand = 'gehalten' AND tag = ? ORDER BY beginn, nr", [$tag]));
    }

    /**
     * Haltungen, deren Frist vorbei ist, freigeben. Das tut nicht nur der Dienst: Jede Stelle, die Zeiten vergibt oder anbietet, fragt vorher hier. Sonst bliebe eine Zeit gesperrt, solange er steht.
     * Meist gibt es nichts; nur dann braucht es die Schreibsperre nicht. @return int Zahl der Zeiten
     */
    public static function abgelaufen(): int {
        $wo = "FROM menue WHERE stand = 'gehalten' AND (bis <= CAST(? AS INTEGER) OR bis > CAST(? AS INTEGER))";      // zu weit in der Zukunft: Die Uhr des Servers ging vor
        $w = static fn(): array => [Zeit::jetzt(), Zeit::jetzt() + self::HALTEN + 60];
        if (!Speicher::zahl("SELECT COUNT(*) $wo", $w())) return 0;
        return Speicher::schreiben(static fn(): int => count(array_map(self::freigeben(...), Speicher::zeilen("SELECT * $wo", $w()))));
    }

    /** Alle Zeiten, die dieser Anruf noch hält (in der Schreibsperre); $ausser = Nummer der Zeile, die er bucht */
    public static function anrufFrei(string $anruf, int $ausser = 0): void {
        foreach (Speicher::zeilen("SELECT * FROM menue WHERE anruf = ? AND stand = 'gehalten' AND nr <> CAST(? AS INTEGER)", [$anruf, $ausser]) as $z) self::freigeben($z);
    }

    /** @param array<string,mixed> $z Zeile aus menue */
    private static function freigeben(array $z): void { self::kaestchenFrei($z); Speicher::tun("UPDATE menue SET stand = 'frei' WHERE nr = ?", [$z['nr']]); }

    /**
     * Jemand anderem gehört diese Zeit, obwohl am Telefon gerade einer sie wählt (in der Schreibsperre): Das Team schiebt bewusst ein, oder auf der Homepage hat dort jemand gebucht, von dem der
     * Kalender nichts wusste. Die Haltung endet, und der Anrufer hört, dass diese Zeit nicht mehr geht. Bliebe sie, bekäme die Zeit danach noch er oder der nächste Anrufer.
     * @param list<array<int,int|string>> $kaestchen [Ressource, Spur, Nummer, …]
     */
    public static function nehmen(array $kaestchen): void {
        $schluessel = static fn(array $x): string => $x[0] . '.' . $x[1] . '.' . $x[2];
        $weg = array_map($schluessel, $kaestchen);
        foreach (Speicher::zeilen("SELECT * FROM menue WHERE stand = 'gehalten'") as $z)
            if (array_intersect($weg, array_map($schluessel, (array)json_decode((string)$z['zellen'], true)))) self::freigeben($z);
    }

    /** Kästchen und Nummer im Zeitraum, solange noch kein Termin daran hängt. */
    public static function kaestchenFrei(array $z): void {
        foreach ((array)json_decode((string)$z['zellen'], true) as [$r, $s, $nr]) Speicher::tun("DELETE FROM zellen WHERE ressource = ? AND spur = ? AND zelle = ? AND termin IS NULL AND art = 'gesperrt'", [$r, $s, $nr]);
        if ((int)$z['kontingent']) Speicher::tun('DELETE FROM kontingent WHERE fenster = ? AND tag = ? AND terminart = ? AND nr = ? AND termin IS NULL', [$z['fenster'], $z['tag'], $z['terminart'], $z['kontingent']]);
    }

    /**
     * Kästchen und Nummer einer freien Zeit belegen, wie beim Angebot für die Homepage (in der Schreibsperre): ganz oder gar nicht. $p = Zeit aus Frei::tag(), $raum = ihr Zeitraum von dort
     * @return array{zellen:string, fenster:int, kontingent:int}|null
     */
    public static function belegen(array $a, string $tag, array $p, array $raum): ?array {
        $nr = 0;
        if ($raum['rest'] !== null) {
            $weg = array_map('intval', array_column(Speicher::zeilen('SELECT nr FROM kontingent WHERE fenster = ? AND tag = ? AND terminart = ?', [$raum['id'], $tag, $a['kennung']]), 'nr'));
            for ($i = 1; $i <= $raum['hoechstens'] && !$nr; $i++) if (!in_array($i, $weg, true)) $nr = $i;
            if (!$nr) return null;
        }
        $zellen = $gut = [];
        foreach ($p['ressourcen'] as [$r, $s]) foreach (Frei::kaestchen($p['beginn'], $p['ende'], $a) as [$z, $was]) $zellen[] = [$r, $s, $z, $was];
        foreach ($zellen as [$r, $s, $z]) if (Speicher::tun("INSERT OR IGNORE INTO zellen(ressource, spur, zelle, art) VALUES(?, ?, ?, 'gesperrt')", [$r, $s, $z])) $gut[] = [$r, $s, $z];
        if (!$zellen || count($gut) < count($zellen)) { foreach ($gut as $g) Speicher::tun('DELETE FROM zellen WHERE ressource = ? AND spur = ? AND zelle = ?', $g); return null; }
        if ($nr) Speicher::tun('INSERT INTO kontingent(fenster, tag, terminart, nr) VALUES(?, ?, ?, ?)', [$raum['id'], $tag, $a['kennung'], $nr]);
        return ['zellen' => (string)json_encode($zellen), 'fenster' => (int)$raum['id'], 'kontingent' => $nr];
    }

    // ---- Austauschordner --------------------------------------------------------------------------------------------

    public static function ordner(string $unter = ''): string { return Anliegen::$austausch . '/menue' . ($unter !== '' ? '/' . $unter : ''); }

    /** Schlüsselpaar für die Hüllen; der geheime Teil bleibt verschlüsselt hier. @return array{geheim:string, pk:string} */
    public static function schluessel(\PraxisherzModul $k): array {
        $g = (string)hex2bin(Speicher::geheim($k, 'menue_schluessel'));
        return ['geheim' => $g, 'pk' => sodium_crypto_scalarmult_base($g)];
    }

    public static function b64(string $roh): string { return rtrim(strtr(base64_encode($roh), '+/', '-_'), '='); }

    /** Ordner und öffentlichen Schlüssel bereitstellen. Nur der Kalender legt sie an. @return bool false = geht nicht */
    public static function einrichten(\PraxisherzModul $k): bool {
        if (!Anliegen::ordnerDa()) return false;
        foreach (['', 'auftraege', 'arbeit', 'antworten', 'patient'] as $u) {
            $o = self::ordner($u);
            if (is_link($o) || (!is_dir($o) && !@mkdir($o, 0770) && !is_dir($o))) return false;
            @chmod($o, 0770);                                                                        // der Dienst läuft mit UMask 0077
        }
        $f = self::ordner('schluessel.json');
        $neu = (string)json_encode(['format' => 1, 'pk' => self::b64(self::schluessel($k)['pk'])]);
        return @file_get_contents($f) === $neu || self::schreiben($f, $neu);
    }

    /** In einem Zug, lesbar für das Telefon. */
    public static function schreiben(string $datei, string $inhalt): bool {
        $tmp = dirname($datei) . '/.' . bin2hex(random_bytes(8)) . '.tmp';
        if (@file_put_contents($tmp, $inhalt) === strlen($inhalt) && @chmod($tmp, 0660) && @rename($tmp, $datei)) return true;
        @unlink($tmp);
        return false;
    }

    /** Darf das Telefon fragen, und welche Uhrzeiten muss es sprechen können? @return array{format:int, an:bool, termintage:bool, ansagen:list<string>} */
    public static function bereit(\PraxisherzModul $k): array {
        if (!self::nimmtAn(self::art())) return ['format' => 1, 'an' => false, 'termintage' => false, 'ansagen' => []];
        $paket = Oeffnung::paket($k);
        $a = (array)Terminarten::eine(self::art());
        $ansagen = MenueAngebot::ansagen($a, $paket);
        return ['format' => 1, 'an' => $ansagen !== [] && !self::zuViele($ansagen) && MenueAngebot::bestaetigt($a, $paket), 'termintage' => MenueAngebot::termintage($a, $paket), 'ansagen' => self::zuViele($ansagen) ? [] : $ansagen];
    }

    /**
     * Alle Terminarten des Menüs in der Reihenfolge der Tasten; [] = keine außer dem Akuttermin, dann gibt es arten.json nicht und das Telefon fragt wie bisher. Eine Terminart ohne Zeiten oder ohne
     * bestätigte Sperre in T2med fehlt; „nichts frei“ heißt es erst nach der Wahl. uhren = Uhrzeiten, die das Telefon sprechen können muss, beim Akuttermin leer (bereit.json).
     * @return list<array{nr:int, name:string, akut:bool, tage:int, uhren:list<string>}>
     */
    public static function artenBereit(\PraxisherzModul $k): array {
        $arten = self::nimmtAn() ? self::arten() : [];
        if (!array_filter($arten, OnlineArten::istWeitere(...))) return [];
        $paket = Oeffnung::paket($k); $o = [];
        foreach ($arten as $a) {
            if (self::geht((string)$a['kennung']) !== '') continue;
            $akut = !OnlineArten::istWeitere($a);
            $uhren = $akut ? [] : MenueAngebot::uhren($a, $paket);
            if ($akut ? !self::bereit($k)['an'] : !$uhren || !MenueAngebot::bestaetigt($a, $paket)) continue;
            $o[] = ['nr' => (int)$a['nr'], 'name' => mb_substr(self::ansagename($a), 0, self::NAME_MAX), 'akut' => $akut, 'tage' => $akut ? MenueAngebot::TAGE : (int)$a['telefon_tage'], 'uhren' => $uhren];
        }
        return array_filter($o, static fn(array $a): bool => !$a['akut']) ? $o : [];
    }

    /** arten.json schreiben, nur wenn sie sich ändert; ohne weitere Terminart gibt es sie nicht. @param list<array<string,mixed>> $arten */
    public static function artenMelden(array $arten): void {
        $f = self::ordner('arten.json');
        if (!$arten) { if (is_file($f) || is_link($f)) @unlink($f); return; }
        $neu = (string)json_encode(['format' => 1, 'arten' => $arten], JSON_UNESCAPED_UNICODE);
        if (@file_get_contents($f) !== $neu && !self::schreiben($f, $neu)) throw new \RuntimeException('Austauschordner nicht beschreibbar.');
    }

    /** Das Telefon spricht zu „1-0600“ drei Sätze: „Am Montag um 10 Uhr“ und, für alle Tage gemeinsam, „Heute um 10 Uhr“ und „Morgen um 10 Uhr“. @param list<string> $ansagen */
    public static function zuViele(array $ansagen): bool { return count($ansagen) + 2 * count(array_unique(array_map(static fn(string $x): string => substr($x, 2), $ansagen))) > self::ANSAGEN_MAX; }

    /** bereit.json erneuern: der Inhalt nur, wenn er sich ändert, die Änderungszeit immer. */
    public static function lebenszeichen(array $bereit): void {
        $f = self::ordner('bereit.json');
        $neu = (string)json_encode($bereit);
        if (@file_get_contents($f) === $neu && @touch($f)) return;
        if (!self::schreiben($f, $neu)) throw new \RuntimeException('Austauschordner nicht beschreibbar.');
    }

    /** Sofort „aus“ für das Telefon, auch ohne den Dienst. Hat es noch nie etwas gelesen, gibt es nichts zu tun. */
    private static function zu(): void {
        if (!self::nimmtAn()) @unlink(self::ordner('arten.json'));
        if (is_file(self::ordner('bereit.json'))) self::schreiben(self::ordner('bereit.json'), (string)json_encode(['format' => 1, 'an' => false, 'termintage' => false, 'ansagen' => []]));
    }

    // ---- Dienst -----------------------------------------------------------------------------------------------------

    /** Marke, ohne die systemd den Dienst nicht startet (praxisherz-kalender-menue.timer sieht jede Minute nach) */
    public static function marke(): string { return Speicher::$data . '/menue.an'; }

    /** Gibt es etwas zu tun: eingeschaltet, jemand wählt gerade, oder Termine aus dem Menü stehen noch bevor (Patient zuordnen, SMS)? */
    public static function laeuft(): bool {
        return self::eingeschaltet() || Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten'") || Speicher::zahl("SELECT COUNT(*) FROM termine WHERE menue = 1 AND stand IN ('gebucht', 'vorgemerkt') AND ende > CAST(? AS INTEGER)", [Zeit::jetzt()]);
    }

    /** Nach dem Einschalten, nach einem Update und stündlich: Ordner und Marke, wenn der Dienst gebraucht wird. Wirft nie. */
    public static function anstossen(\PraxisherzModul $k): void {
        try {
            if (!self::laeuft()) { if (is_file(self::marke())) { self::zu(); @unlink(self::marke()); } return; }
            if (self::einrichten($k) && !is_file(self::marke())) @touch(self::marke());
        } catch (\Throwable $e) { self::protokoll($e); }
    }

    /** Nie der Text eines Fehlers: Er könnte Angaben enthalten. Derselbe höchstens einmal je Minute. */
    private static function protokoll(\Throwable $e): void {
        static $zuletzt = [];
        $was = get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine();
        if (time() - ($zuletzt[$was] ?? 0) < 60) return;
        $zuletzt[$was] = time();
        error_log('kalender telefonmenü: ' . $was);
    }

    /**
     * Dienst praxisherz-kalender-menue: sieht alle 0,2 Sekunden nach Aufträgen, weil am anderen Ende jemand wartet. Klappt etwas nicht, gibt es kein Lebenszeichen, und das Telefon nimmt wieder nur auf.
     * Endet nach einer Stunde, systemd startet neu; ohne Marke startet er nicht mehr.
     */
    public static function dienst(\PraxisherzModul $k, int $sekunden = 3600): void {
        $uhr = static fn(): int => intdiv(hrtime(true), 1_000_000_000);                            // nie nach der Uhr des Servers: Wird sie zurückgestellt, bliebe das Lebenszeichen so lange aus
        $ende = $uhr() + $sekunden; $patient = $lebt = $rechnen = $langsam = $uhr() - 60; $fassung = -1; $bereit = null; $zahl = []; $artenAm = $uhr() - 60;
        self::anstossen($k);
        while ($uhr() < $ende && is_file(self::marke())) {
            clearstatcache();
            try {
                $n = MenueAuftrag::runde($k);
                foreach ($n as $was => $wie) $zahl[$was] = ($zahl[$was] ?? 0) + $wie;
                if (!empty($n['gebucht'])) { Anliegen::abgleichen($k); $fassung = -1; if (!is_file(Online::marke())) Online::anstossen($k); }
                self::abgelaufen();
                if ($uhr() - $patient >= 2) { $patient = $uhr(); if (MenuePatient::runde($k)) { Anliegen::abgleichen($k); Terminbogen::nachholen($k); Laborauftrag::abgleichen($k); $fassung = -1; } }
                $jetzt = Speicher::zahl('PRAGMA data_version');
                if ($uhr() - $lebt >= 20 || ($jetzt !== $fassung && $uhr() > $lebt)) {
                    if (!self::laeuft()) { self::anstossen($k); if (!self::laeuft()) break; }
                    if ($bereit === null || $jetzt !== $fassung || $uhr() - $rechnen >= 60) { [$bereit, $fassung, $rechnen] = [self::bereit($k), $jetzt, $uhr()]; self::zustandMerken($k); }
                    self::lebenszeichen($bereit);
                    $lebt = $uhr();
                    // Vier Wochen rechnen dauert länger: höchstens alle fünf Sekunden, und nie, während jemand wartet
                    if ($uhr() - $artenAm >= 5 && !MenueAuftrag::wartet()) { self::artenMelden(self::artenBereit($k)); $artenAm = $uhr(); }
                }
                if ($uhr() - $langsam >= 10) { $langsam = $uhr(); Nachricht::online($k); Nachricht::abgleichen($k); Anliegen::abgleichen($k); MenueAuftrag::reste(); }
            } catch (\Throwable $e) { self::protokoll($e); sleep(1); }
            usleep(200000);
            clearstatcache();
        }
        if ($zahl) echo implode(', ', array_map(static fn(string $was, int $n): string => $n . ' ' . $was, array_keys($zahl), $zahl)) . "\n";      // nur Zahlen, nie Nummer, Uhrzeit oder Vorgang
    }

    // ---- Zustand ----------------------------------------------------------------------------------------------------

    /** Was das Telefon zuletzt gemeldet hat; '' = es meldet sich nicht. */
    public static function telefon(): string {
        $f = self::ordner('telefon.json');
        clearstatcache(true, $f);
        $d = !is_link($f) ? json_decode((string)@file_get_contents($f, false, null, 0, 4096), true) : null;
        return is_array($d) && ($d['format'] ?? null) === 1 && in_array($d['stand'] ?? null, self::STAENDE, true) && abs(time() - (int)@filemtime($f)) <= self::TELEFON_ALT ? $d['stand'] : '';
    }

    /** Läuft der Dienst? Dasselbe fragt das Telefon vor jeder Ansage. */
    public static function lebt(): bool { $f = self::ordner('bereit.json'); clearstatcache(true, $f); return is_file($f) && abs(time() - (int)@filemtime($f)) <= self::ALT; }

    /**
     * Zustand in einem Satz, der erste, der zutrifft. art: aus | halt | gelb | rot | grau | an; ziel = Seite im Telefon, die weiterhilft (telefonZiel), seit = seit wann (Unix)
     * @return array{art:string, grund:string, text:string, ziel:string, seit:int}
     */
    public static function zustand(\PraxisherzModul $k): array {
        $o = static fn(string $art, string $grund, string $text, string $ziel = ''): array => ['art' => $art, 'grund' => $grund, 'text' => $text, 'ziel' => $ziel, 'seit' => self::seit($grund)];
        if (!self::eingeschaltet()) return $o('aus', 'aus', 'Am Telefon lässt sich nichts buchen.');
        if ($h = self::halt()) return $o('halt', 'halt', 'Angehalten' . ($h['name'] !== '' ? ' von ' . $h['name'] : '') . ', ' . (Zeit::tagVon($h['zeit']) === Zeit::heute() ? '' : Zeit::kurz(Zeit::tagVon($h['zeit'])) . ' ') . Zeit::uhrVon($h['zeit']) . ' Uhr.');
        // Was einer Terminart fehlt, hält die anderen nicht auf: rot erst, wenn keine mehr geht
        $paket = Oeffnung::paket($k); $an = Speicher::zeilen('SELECT * FROM terminarten WHERE telefon = 1 ORDER BY kennung <> ?, pos, name, kennung', [self::art()]); $gut = $fehlt = [];
        foreach ($an as $a) if ($f = self::fehlt($a, $paket)) $fehlt[] = [$f[0], (count($an) > 1 ? $a['name'] . ': ' : '') . $f[1]]; else $gut[] = $a;
        if (!$gut) return $o('rot', ...$fehlt[0]);
        $teil = $fehlt ? $fehlt[0][1] : '';
        foreach ($gut as $a) if ($teil === '' && ($g = T2medSperre::unbestaetigt((string)$a['kennung'], $paket)) !== '') $teil = (count($an) > 1 ? $a['name'] . ': ' : '') . self::NICHT_GESPERRT . $g . '.';
        $frisch = Zeit::jetzt() - (int)(self::vermerk('menue_an')['zeit'] ?? 0) < self::ANLAUF;
        if (!($lebt = self::lebt()) || self::telefon() === '') return $frisch ? $o('gelb', 'anlauf', 'Wird eingerichtet. Das dauert etwa eine Minute.')
            : (!$lebt ? $o('rot', 'dienst', 'Der Dienst für das Telefonmenü läuft nicht. Das Telefon nimmt Terminwünsche auf wie bisher. Bitte unter Einrichtung → Module das Modul Kalender neu starten.') : $o('rot', 'still', 'Das Modul Telefon meldet sich nicht.'));
        $satz = match ($t = self::telefon()) {
            'ausfall' => ['Das Telefon ist ausgefallen, zurzeit kommt kein Anruf an.', 'start'],
            'ablauf' => ['Das Telefon nutzt das ausführliche Menü. Bitte im Telefon auf „Einfach“ stellen.', 'ablauf'],
            'taste' => ['Im Telefonmenü hat „Termin“ keine Taste.', 'ablauf'],
            'stimme' => ['Im Telefon ist noch keine Stimme eingerichtet.', 'einstellungen'],
            'aufnahme' => ['Das Telefon kann gerade nichts aufnehmen.', 'einstellungen'],
            'ordner' => ['Das Telefon kann dem Kalender nichts übergeben. Bitte unter Einrichtung → Module das Modul Telefon neu starten.', ''],
            default => null,
        };
        if ($satz) return $o('rot', $t, ...$satz);
        if ($t === 'ansagen') return Zeit::jetzt() - self::seit('ansagen') < 3600 ? $o('gelb', $t, 'Die Ansagen entstehen gerade. Das dauert ein paar Minuten.') : $o('rot', $t, 'Die Ansagen ließen sich nicht erzeugen.', 'ablauf');
        if ($teil !== '') return $o('gelb', 'offen', $teil);                                           // nur ein Teil fehlt: Der Rest läuft
        $stumm = array_filter($gut, static fn(array $a): bool => OnlineArten::istWeitere($a) && !self::gesprochen($a));
        if ($stumm && self::ansagenHaengen()) return $o(count($stumm) === count($gut) ? 'rot' : 'gelb', 'neu', (count($gut) > 1 ? implode(', ', array_column($stumm, 'name')) . ': ' : '') . 'Die Ansagen ließen sich nicht erzeugen.', 'ablauf');
        if ($stumm) return $o('gelb', 'neu', count($gut) > 1 ? implode(', ', array_column($stumm, 'name')) . ': Die Ansagen entstehen gerade.' : 'Die Ansagen entstehen gerade. Das dauert ein paar Minuten.');
        if (!array_filter($gut, static fn(array $a): bool => MenueAngebot::termintage($a, $paket))) return $o('grau', 'ok', 'Läuft. In den nächsten Tagen gibt es keine ' . (count($gut) === 1 && !OnlineArten::istWeitere($gut[0]) ? 'Akutzeiten' : 'Zeiten') . '.');
        if (!($n = array_sum(array_map(static fn(array $a): int => count(MenueAngebot::frei($a, $paket)), $gut)))) return $o('grau', 'ok', 'Läuft. Zurzeit ist keine Zeit frei.');
        return $o('an', 'ok', $t === 'ki' ? 'Läuft. Solange die KI Gespräche führt, kommt das Menü erst nach einem Tastendruck.' : 'Läuft. Zurzeit ' . ($n === 1 ? 'ist eine Zeit' : 'sind ' . $n . ' Zeiten') . ' am Telefon frei.');
    }

    /** Warten die Ansagen einer weiteren Terminart schon länger als eine Stunde? Dann entstehen sie nicht mehr von selbst. */
    public static function ansagenHaengen(): bool { return Zeit::jetzt() - self::seit('neu') >= 3600; }

    private const NICHT_GESPERRT = 'Zeiten noch nicht als in T2med gesperrt bestätigt: ';

    /** Was hindert diese eingeschaltete Terminart ganz? @return array{0:string, 1:string}|null Grund, Satz */
    private static function fehlt(array $a, array $paket): ?array {
        $art = (string)$a['kennung'];
        if (($g = self::geht($art)) !== '') return ['geht', $g];
        if (!MenueAngebot::bestaetigt($a, $paket) && ($g = T2medSperre::unbestaetigt($art, $paket)) !== '') return ['offen', self::NICHT_GESPERRT . $g . '.'];
        if (!OnlineArten::istWeitere($a) && self::zuViele(MenueAngebot::ansagen($a, $paket))) return ['viele', 'Zu viele verschiedene Uhrzeiten für das Telefon. Bitte die Zeiten für Akuttermine verkürzen.'];
        return null;
    }

    /** Kann das Telefon diese weitere Terminart schon ansagen? Ein älteres Telefon meldet das nicht und bietet sie auch nicht an. */
    public static function gesprochen(array $a): bool { return in_array((int)$a['nr'], self::telefonArten(), true); }

    /** @return list<int> Nummern der Terminarten, die das Telefon im Menü nennt */
    private static function telefonArten(): array {
        $d = self::telefon() !== '' ? json_decode((string)@file_get_contents(self::ordner('telefon.json'), false, null, 0, 4096), true) : null;
        return array_values(array_filter(is_array($d['arten'] ?? null) ? $d['arten'] : [], is_int(...)));
    }

    /** Seit wann gilt dieser Grund? Steht der Dienst, zählt sein letztes Lebenszeichen. */
    private static function seit(string $grund): int {
        if ($grund === 'dienst') return max((int)@filemtime(self::ordner('bereit.json')), (int)(self::vermerk('menue_an')['zeit'] ?? 0));
        $d = json_decode(Speicher::wert('menue_zustand'), true);
        return is_array($d) && ($d['grund'] ?? '') === $grund ? min((int)$d['seit'], Zeit::jetzt()) : Zeit::jetzt();
    }

    /** Merkt sich, seit wann ein Zustand gilt (Dienst, jede Minute). */
    public static function zustandMerken(\PraxisherzModul $k): void {
        $z = self::zustand($k);
        if (((array)json_decode(Speicher::wert('menue_zustand'), true) + ['grund' => ''])['grund'] !== $z['grund']) Speicher::setzen('menue_zustand', (string)json_encode(['grund' => $z['grund'], 'seit' => Zeit::jetzt()]));
    }

    /** Für den Prüfwert der Tagesliste; ohne langes Rechnen, denn jeder Browser fragt alle paar Sekunden. */
    public static function pruefwert(): string {
        if (!self::laeuft()) return '';
        return implode('.', array_map('strval', (array)Speicher::zeile("SELECT COALESCE(SUM(stand = 'gehalten'), 0), COALESCE(SUM(stand = 'gebucht'), 0), COALESCE(MAX(patient), 0) FROM menue"))) . Speicher::wert('menue_halt') . (int)self::eingeschaltet() . (int)self::lebt() . self::telefon();
    }

    /** Buchungen über das Menü in den letzten 15 Minuten */
    public static function eben(): int { return Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gebucht' AND zeit > CAST(? AS INTEGER)", [Zeit::jetzt() - 900]); }

    /** Pflege (in der Schreibsperre, vor dem Löschen der Termine). $termine, $w = welche gerade gelöscht werden */
    public static function loeschen(string $termine, array $w): void {
        self::abgelaufen();
        Speicher::tun("DELETE FROM menue WHERE stand = 'frei' AND zeit < CAST(? AS INTEGER)", [Zeit::jetzt() - 86400]);
        Speicher::tun("DELETE FROM menue WHERE termin IN ($termine)", $w);
        Speicher::tun('DELETE FROM menue_auftraege WHERE zeit < CAST(? AS INTEGER)', [Zeit::jetzt() - 3600]);
    }
}
