<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * SMS zum Termin. An eine beim Patienten hinterlegte Nummer: Praxis, Tag, Uhrzeit und der Hinweissatz der Terminart; Name und Terminart nur, wenn die Praxis das unter
 * Praxis → Texte und Signatur eingeschaltet hat (PraxisherzModul::darfNennen). An jede andere Nummer: nur Praxis, Tag und Uhrzeit. Der Anlass steht nie darin.
 * Verschickt wird über den Nachrichten-Ausgang der Basis; hier steht je SMS nur ihr Stand, nie Nummer oder Text. Beim Klick des Teams wartet sie, solange „Rückgängig“ dasteht.
 */
final class Nachricht {
    public const ARTEN = ['neu' => 'Termin', 'verlegt' => 'Neue Uhrzeit', 'absage' => 'Absage'];

    /** Steht in der Vorschau für Tag und Uhrzeit; genauso lang wie „Montag, 4. Januar um 11:00 Uhr“, damit die Länge ungefähr stimmt (auch in kalender.js). */
    public const WANN = '{{Wochentag, Datum und Zeit.}}';

    /**
     * Wortlaut als ganzer Satz (höchstens 320 Zeichen, auch mit langem Praxisnamen). Einzige Stelle, auch für jede Vorschau. Mit Link zum Absagen soll sie weiter in eine
     * SMS passen: Reicht der Platz nicht, entfällt zuerst „Guten Tag, “, dann der Hinweissatz (beim Verlegen „Der bisherige Termin entfällt.“).
     * $eigen = Nummer beim Patienten hinterlegt (Kontakt::lage); sonst nie Name, Terminart oder Hinweissatz. $code = Code des Links samt Zusatz (Aenderlink::code), '' = ohne
     * Link (oder die ganze Adresse eines Terminlinks: Absage::adresse), null = Vorschau. Sagt die Praxis ab, führt der Link gleich zu den freien Zeiten, wenn die Terminart welche auf der Homepage hat (Absagelink::neueZeit).
     * @param array<string,mixed> $t Termine::eins() oder tag, uhr, hinweis, art_name, patient, anruf
     */
    public static function text(\PraxisherzModul $k, array $t, string $art, bool $eigen, string $wann = '', ?string $code = null): string {
        $anruf = Anruf::istAnruf($t);                                                                  // „wir rufen Sie am … ab … Uhr an“ statt „Ihr Termin ist am … um …“
        $wann = $wann !== '' ? $wann : Zeit::satz($t['tag'], $t['uhr'], $anruf);
        [$anrede, $was] = self::darf($k, $t, $eigen);
        if ($art === 'absage') {
            $code ??= Absagelink::neueZeit($k, $t) ? Aenderlink::platz($t, true) : '';
            if ($code !== '' && ($text = self::neueZeit($k, $t, $anrede, $was, $code)) !== '') return $text;
        }
        $code = $art === 'absage' ? '' : $code ?? (Absagelink::gilt($k) ? Aenderlink::platz($t) : '');
        [$satz, $dazu] = match ($art) {
            'verlegt' => ['Ihr Termin' . self::WAS . ' ist jetzt am ' . $wann . '.', ' Der bisherige Termin entfällt.'],
            'absage' => ['Ihr Termin' . self::WAS . ' am ' . $wann . ' entfällt leider. Bitte rufen Sie uns an.', ''],
            default => ['Ihr Termin' . self::WAS . ' ist am ' . $wann . '.', $eigen && $t['hinweis'] !== '' ? ' ' . $t['hinweis'] : ''],
        };
        if ($anruf) $satz = Anruf::satz($art, $wann);
        return self::mitLink($k, $t, $wann, static fn(bool $aendern): string => self::fassen($k, $anrede, $was, $wann, $satz, $dazu, Absagelink::text($code, $aendern)));
    }

    /** „Ändern oder absagen: …“, wenn der Patient selbst verschieben darf und das in eine SMS passt, sonst „Absagen: …“. $bauen bekommt true oder false. */
    private static function mitLink(\PraxisherzModul $k, array $t, string $wann, callable $bauen): string {
        $text = Aenderlink::verschieben($t) ? $bauen(true) : '';
        return $text !== '' && self::passt($text, $wann) ? $text : $bauen(false);
    }

    /** Steht im Satz dort, wo die Terminart genannt werden darf (fassen) */
    private const WAS = "\x01";
    /** Wie TAG_LAENGE für den kurzen Tag: „24. September um 10:00 Uhr“ */
    private const KURZ_LAENGE = 26;

    /**
     * Die Praxis hat abgesagt, und hinter dem Link stehen freie Zeiten: immer eine SMS. Es gilt die erste Fassung, die passt; Name und Terminart stehen nur darin, wenn der Platz
     * reicht. '' = auch die kürzeste ist zu lang, dann bittet die SMS um einen Anruf.
     */
    private static function neueZeit(\PraxisherzModul $k, array $t, string $anrede, string $was, string $code): string {
        [$ding, $um] = Anruf::istAnruf($t) ? ['unser Anruf', ' ab '] : ['Ihr Termin', ' um ']; $Ding = ucfirst($ding);
        $lang = Zeit::satz($t['tag'], $t['uhr'], $um === ' ab '); $kurz = Zeit::tagMonat($t['tag']) . $um . $t['uhr'] . ' Uhr';
        $ende = ' ' . Absage::adresse($code) . strtr(' ' . self::gruss($k), self::SCHLICHT);
        $f = [];
        if ($anrede . $was !== '') $f[] = [($anrede ?: 'Guten Tag') . ', ' . $ding . $was . ' am ' . $lang . ' entfällt leider. Neue Zeit wählen:', $lang];
        array_push($f, ['Guten Tag, ' . $ding . ' am ' . $lang . ' entfällt leider. Neue Zeit wählen:', $lang], [$Ding . ' am ' . $lang . ' entfällt leider. Neue Zeit wählen:', $lang], [$Ding . ' am ' . $kurz . ' entfällt leider. Neue Zeit wählen:', $kurz],
            [$Ding . ' am ' . $kurz . ' entfällt leider. Neue Zeit:', $kurz], [$Ding . ' am ' . $kurz . ' entfällt. Neue Zeit:', $kurz]);
        foreach ($f as [$satz, $wann]) if (self::passt($text = strtr($satz, self::SCHLICHT) . $ende, $wann, $wann === $lang ? self::TAG_LAENGE : self::KURZ_LAENGE)) return $text;
        return '';
    }

    /** Zeichen, die es in einer SMS nur mit 70 statt 160 Zeichen gäbe; sie kommen über Praxisname, Hinweissatz oder Terminart hinein. */
    private const SCHLICHT = ['–' => '-', '—' => '-', '‐' => '-', '‑' => '-', '„' => '"', '“' => '"', '”' => '"', '»' => '"', '«' => '"', '‚' => "'", '‘' => "'", '’' => "'", '…' => '...', '•' => '-', '·' => '-',
        "\u{a0}" => ' ', "\u{202f}" => ' ', "\u{2009}" => ' ', "\u{ad}" => '', "\u{200b}" => ''];

    /** So lang ist eine SMS; darüber kostet sie zwei. */
    public const EINE = 160;
    /** Der längste Tag („Donnerstag, 24. September um 10:00 Uhr“): Damit wird gerechnet, sonst änderte sich der Wortlaut je nach Datum. */
    private const TAG_LAENGE = 38;

    /**
     * Anrede, $satz mit der Terminart ($was) an der Stelle WAS, $dazu, $link und Unterschrift. Über 320 Zeichen fällt zuerst die Terminart weg, dann der Name; ohne beides entfällt „Guten Tag, “,
     * wenn sie sonst nicht in eine SMS passt. $dazu entfällt nur mit Link. $online = Bestätigung einer Online-Buchung: $dazu nur zusammen mit der Terminart.
     */
    private static function fassen(\PraxisherzModul $k, string $anrede, string $was, string $wann, string $satz, string $dazu, string $link, bool $online = false): string {
        $bauen = static fn(string $a, string $w, string $d): string => strtr($a . str_replace(self::WAS, $w, $a === '' ? ucfirst($satz) : $satz) . ($online && $w === '' ? '' : $d), self::SCHLICHT) . $link . strtr(' ' . self::gruss($k), self::SCHLICHT);
        $lang = static fn(string $text): bool => !self::passt($text, $wann);
        foreach ([$anrede, ''] as $a) foreach ([$was, ''] as $w) {
            $gruss = ($a !== '' ? $a : 'Guten Tag') . ', ';
            $text = $bauen($gruss, $w, $dazu);
            if (mb_strlen($text) <= 320) break 2;
        }
        if ($a === '' && ($w === '' || ($link !== '' && !$online)) && $lang($text)) $text = $bauen($gruss = '', $w, $dazu);
        if ($link !== '' && !$online && $dazu !== '' && $lang($text)) $text = $bauen($gruss, $w, '');
        return $text;
    }

    /** Passt der Text in eine SMS? $wann = Tag und Uhrzeit, die darin stehen: Gerechnet wird mit dem längsten Tag, damit bei allen dieselbe Fassung hinausgeht. */
    private static function passt(string $text, string $wann = '', int $laengste = self::TAG_LAENGE): bool { return mb_strlen($text) + ($wann !== '' ? $laengste - mb_strlen($wann) : 0) <= self::EINE; }

    /**
     * Die erste Fassung, die in eine SMS passt, sonst die letzte. Die Fassungen stehen vom ausführlichsten zum kürzesten Text, jede als ganzer Satz. Zeichen, die eine SMS
     * verkürzen, werden ersetzt – nie in Adressen: [davor, Link, danach]. @param non-empty-list<string|list<string>> $fassungen
     */
    public static function kuerzen(array $fassungen, string $wann = ''): string {
        foreach ($fassungen as $f) {
            $text = is_string($f) ? strtr($f, self::SCHLICHT) : implode('', array_map(static fn(string $teil, int $i): string => $i % 2 ? $teil : strtr($teil, self::SCHLICHT), $f, array_keys($f)));
            if (self::passt($text, $wann)) break;
        }
        return $text;
    }

    /** Unterschrift: „Ihre Praxis Dr. Beispiel“; heißt sie nicht „…praxis“, nur ihr Name. */
    public static function gruss(\PraxisherzModul $k): string {
        $praxis = Woerter::praxis($k)[0];                                                            // auch im Hintergrunddienst
        return $praxis === '' ? 'Ihre Arztpraxis' : (preg_match('/^\S*praxis\b/iu', $praxis) ? 'Ihre ' : '') . $praxis;
    }

    /**
     * SMS zu einem Termin ablegen. $gezeigt = Marken aus PraxisherzPatienten::fremdHinweis (Nummer gehört auch jemand anderem), $anders = Marke aus Kontakt::lage (beim
     * Patienten steht eine andere Nummer): Beides muss vorher auf der Seite gestanden haben. $nochmal = bewusst ein zweites Mal. $fertig = Wortlaut für mehrere Termine (Mehrere), ohne Link.
     * Wirft InvalidArgumentException, wenn keine SMS möglich ist. @return int Nummer in der Tabelle nachrichten
     */
    public static function senden(\PraxisherzModul $k, int $id, string $art, string $wer, mixed $gezeigt = '', bool $nochmal = false, bool $vonSelbst = false, mixed $anders = '', ?string $fertig = null): int {
        $t = Termine::eins($k, $id);
        if (!$t || !isset(self::ARTEN[$art])) throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
        if (!in_array($t['stand'], $art === 'absage' ? ['abgesagt'] : ['gebucht', 'vorgemerkt'], true)) throw new \InvalidArgumentException('Die SMS passt nicht mehr zum Termin (' . Termine::STAENDE[$t['stand']] . ').');
        if ($t['ende'] <= Zeit::jetzt()) throw new \InvalidArgumentException('Der Termin ist schon vorbei.');
        $ziel = Kontakt::sms($t);
        if ($ziel['grund'] !== '') throw new \InvalidArgumentException($ziel['grund']);
        if ($vonSelbst) {
            if (!Kontakt::vonSelbst($ziel)) throw new \InvalidArgumentException('Von selbst geht hier keine SMS hinaus. Bitte anrufen.');
            $gezeigt = \PraxisherzPatienten::fremdVonSelbst($ziel['fremd']);
        }
        if (\PraxisherzPatienten::fremdPruefen($ziel['fremd'], $gezeigt) !== '') throw new \InvalidArgumentException('Die Handynummer gehört jemand anderem oder nicht nur dem Patienten. Es wurde nichts verschickt. Bitte prüfen und noch einmal senden.');      // ohne den Namen: Die Meldung steht in der Adresse
        if ($ziel['anders'] !== '' && $anders !== $ziel['marke']) throw new \InvalidArgumentException('Beim Patienten steht eine andere Handynummer. Es wurde nichts verschickt. Bitte prüfen und noch einmal senden.');
        // Erst eintragen, dann ablegen: Zwei Klicks im selben Augenblick ergeben eine SMS
        $wunsch = $fertig === null && $art === 'absage' && Termine::aufWunsch($t['id']);              // Er hat selbst abgesagt: nur bestätigen, keine neue Zeit anbieten
        $link = $fertig === null && !$wunsch && ($art === 'absage' ? Absagelink::neueZeit($k, $t) : Absagelink::gilt($k));
        $nummer = self::nummer($k, $ziel['handy']);
        $n = Speicher::schreiben(static function () use ($k, $t, $art, $wer, $nochmal, $link, $nummer): int {
            // Auch „noch einmal“ geht erst, wenn die vorige hinaus ist: Ein Doppelklick ergäbe sonst zwei
            if (Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND art = ? AND (stand = 'wartet'" . ($nochmal ? '' : " OR (stand = 'gesendet' AND fassung = CAST(? AS INTEGER))") . ')', [$t['id'], $art, ...($nochmal ? [] : [$t['fassung']])])) throw new \InvalidArgumentException('Diese SMS ist schon unterwegs.');
            Speicher::tun("INSERT INTO nachrichten(termin, art, fassung, stand, zeit, wer, nummer) VALUES(?, ?, ?, 'wartet', ?, ?, ?)", [$t['id'], $art, $t['fassung'], Zeit::jetzt(), mb_substr($wer, 0, 120), $nummer]);
            $n = (int)Speicher::pdo()->lastInsertId();
            if ($link) Termine::linkGeben($k, $t['id'], $art === 'absage');
            return $n;
        });
        $code = $link ? Aenderlink::code($k, (array)Termine::eins($k, $id), $art === 'absage') : '';
        $fehler = self::ablegen($k, $n, $ziel['handy'], $fertig ?? ($wunsch ? self::abgesagt($k, $t, $ziel['eigen']) : self::text($k, $art === 'absage' ? Klaerung::gesagt($t) : $t, $art, $ziel['eigen'], '', $code)));
        if ($fehler !== '') throw new \InvalidArgumentException('SMS nicht verschickt: ' . $fehler);
        return $n;
    }

    /** Die vermerkte SMS in den Ausgang legen; dort wartet sie, solange „Rückgängig“ dasteht. $frist = Sekunden, nach denen sie nicht mehr hinausgehen soll (0 = ohne). @return string warum das nicht ging, '' = liegt dort */
    public static function ablegen(\PraxisherzModul $k, int $n, string $handy, string $text, int $frist = 0): string {
        try {
            Speicher::tun('UPDATE nachrichten SET job = ? WHERE id = ?', [$k->smsSenden($handy, $text, $k->rueckWarten(), $frist), $n]);
            return '';
        } catch (\Throwable $e) {
            $bekannt = $e instanceof \RuntimeException || $e instanceof \InvalidArgumentException;
            Speicher::tun("UPDATE nachrichten SET stand = 'fehler', meldung = ? WHERE id = ?", [$bekannt ? mb_substr($e->getMessage(), 0, 300) : 'Nicht verschickt.', $n]);
            return $bekannt ? $e->getMessage() : 'Bitte später noch einmal.';
        }
    }

    /** Prüfwert der Nummer, an die eine SMS ging: Die Nummer selbst steht nur verschlüsselt am Termin. */
    public static function nummer(\PraxisherzModul $k, string $handy): string { return Speicher::pruefwert($k, 'sms|' . $handy); }

    /** „Wir liegen zurück“: für alle gleich, ohne Name, Uhrzeit und Terminart. Eigener Text aus Praxis → Texte und Signatur (verzug_sms), sonst unserer, immer eine SMS. */
    public static function verzugText(\PraxisherzModul $k, int $minuten): string {
        if (is_string($k->verbindung('texte')['fest']['verzug_sms']['text'] ?? null)) return $k->festerText('verzug_sms', ['minuten' => (string)$minuten])['text'];
        $gruss = self::gruss($k);
        $text = self::kuerzen(array_map(static fn(string $satz): string => $satz . $gruss, ['Guten Tag, heute warten Sie etwa ' . $minuten . ' Minuten länger. Bitte kommen Sie trotzdem pünktlich. ', 'Heute warten Sie etwa ' . $minuten . ' Minuten länger. Bitte kommen Sie trotzdem pünktlich. ', 'Heute etwa ' . $minuten . ' Minuten länger warten. Bitte trotzdem pünktlich kommen. ']));
        return rtrim(mb_substr($text, 0, self::EINE));                                                 // nur bei einem Praxisnamen über 80 Zeichen
    }

    // ---- Online gebucht: gemeinsamer Takt ---------------------------------------------------------------------------

    /** Alle zwei Minuten gehen die Bestätigungen gesammelt hinaus, dazu bis zu einer Minute Streuung. */
    private const TAKT = 120;
    /** So viele SMS legt der Kalender in 60 Minuten höchstens ab. Die Basis verschickt 60 je Modul und Stunde, der Rest scheitert dort nach einer halben Stunde. */
    private const JE_STUNDE = 50;
    /** Bestätigungen an Patienten, die selbst gebucht oder neu gewählt haben, dürfen etwas darüber hinaus: Fallen viele Termine aus, folgen auf die Absagen gleich viele Bestätigungen. Für einzelne SMS des Teams bleibt Platz. */
    private const JE_STUNDE_ONLINE = 55;
    private const ABGELEGT = 'abgelegt';

    /**
     * Bestätigung einer Buchung oder Absage vormerken, die der Patient selbst gemacht hat (in der Schreibsperre). Sie geht immer an die Nummer, die er eingetippt oder mit der er angerufen hat, und bei allen zur gleichen
     * Zeit: Ob jemand bekannt ist, schon einen Termin hat oder keine SMS möchte, darf man ihr nicht ansehen. Das Team sieht es am Termin. $wer = woher der Wunsch kam („Homepage“ oder „Telefon“).
     */
    public static function vormerken(int $termin, string $art, string $wer = 'Homepage', string $nummer = ''): void {
        $jetzt = Zeit::jetzt();
        Speicher::tun("INSERT INTO nachrichten(termin, art, fassung, stand, zeit, wer, nummer, ab) SELECT id, ?, fassung, 'wartet', ?, ?, ?, ? FROM termine WHERE id = ?", [$art, $jetzt, $wer, $nummer, (intdiv($jetzt, self::TAKT) + 1) * self::TAKT + random_int(0, 60), $termin]);
    }

    /** So viele Bestätigungen von der Homepage bekommt eine Nummer in 24 Stunden, die nicht beim Patienten steht. */
    public const JE_NUMMER = 3;

    /** Bestätigungen von der Homepage an diese Nummer (Prüfwert) in den letzten 24 Stunden, auch noch wartende. */
    public static function anNummer(string $nummer): int {
        return Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE nummer = ? AND art = 'neu' AND wer = 'Homepage' AND zeit > CAST(? AS INTEGER)", [$nummer, Zeit::jetzt() - 86400]);
    }

    /** Der Termin gilt doch: Wartete seine Bestätigung beim Absagen noch und ging deshalb nicht hinaus, kommt sie jetzt (in der Schreibsperre). */
    public static function doch(int $termin): void {
        $n = Speicher::zeile("SELECT id, stand, job, takt, art, klaerung FROM nachrichten WHERE termin = ? AND art <> 'verzug' AND takt <> 'absage' AND klaerung < 2 ORDER BY id DESC LIMIT 1", [$termin]);
        if ($n && $n['stand'] === 'zurueck' && $n['job'] === '' && $n['takt'] === 'online' && $n['art'] !== 'absage') {
            Speicher::tun("UPDATE nachrichten SET stand = 'wartet', ab = MAX(ab, CAST(? AS INTEGER)), zeit = ?, fassung = (SELECT fassung FROM termine WHERE id = nachrichten.termin) WHERE id = ?", [Zeit::jetzt(), Zeit::jetzt(), $n['id']]);
            if ((int)$n['klaerung']) Absage::markeSetzen();
        }
    }

    /**
     * Fällige Bestätigungen in den Ausgang legen, jede höchstens einmal: Erst beansprucht, dann abgelegt. Bricht es dazwischen ab, fragt das Team nach (abgleichen). Ist die Stunde voll,
     * warten sie, für alle gleich; wessen Termin in den nächsten 24 Stunden liegt, kommt zuerst.
     */
    public static function online(\PraxisherzModul $k): void {
        foreach (Speicher::zeilen("SELECT n.id, n.termin, n.art FROM nachrichten n JOIN termine t ON t.id = n.termin WHERE n.stand = 'wartet' AND n.job = '' AND n.takt = 'online' AND n.klaerung = 0 AND n.ab > 0 AND n.ab <= CAST(? AS INTEGER) AND n.zeit > CAST(? AS INTEGER) ORDER BY t.beginn > CAST(? AS INTEGER), n.ab, n.id LIMIT 30", [Zeit::jetzt(), Sicherungshalt::bis(), Zeit::jetzt() + 86400]) as $n) {
            $mein = Speicher::schreiben(static fn(): ?int => self::platz(self::JE_STUNDE_ONLINE) < 1 ? null : Speicher::tun("UPDATE nachrichten SET job = ?, zeit = ? WHERE id = ? AND job = '' AND stand = 'wartet'", [self::ABGELEGT, Zeit::jetzt(), $n['id']]));
            if ($mein === null) return;
            if (!$mein) continue;
            $t = Termine::eins($k, (int)$n['termin']);
            try {
                if (!$t || $t['ende'] <= Zeit::jetzt()) throw new \RuntimeException('Der Termin war schon vorbei.');
                $t['handy'] = Kontakt::antwort($t);
                Speicher::tun('UPDATE nachrichten SET job = ?, nummer = ? WHERE id = ?', [$k->smsSenden($t['handy'], self::onlineText($k, $t, (string)$n['art'])), self::nummer($k, $t['handy']), $n['id']]);
            } catch (\Throwable $e) {
                Speicher::tun("UPDATE nachrichten SET stand = 'fehler', meldung = ? WHERE id = ?", [mb_substr($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Nicht verschickt.', 0, 300), $n['id']]);
            }
        }
    }

    /** Wortlaut; Name, Terminart und Hinweissatz nur mit Freigabe der Praxis und nur an die beim Patienten hinterlegte Nummer. */
    public static function onlineText(\PraxisherzModul $k, array $t, string $art): string {
        $eigen = \PraxisherzPatienten::seine(Kontakt::eintrag($t['patient']), $t['handy']);
        if ($art === 'absage') return self::abgesagt($k, $t, $eigen);
        [$anrede, $was] = self::darf($k, $t, $eigen);
        $anruf = Anruf::istAnruf($t);
        $wann = Zeit::satz($t['tag'], $t['uhr'], $anruf);
        [$satz, $dazu] = $art === 'verlegt' ? ['Ihr Termin' . self::WAS . ' ist jetzt am ' . $wann . '.', ' Der bisherige Termin entfällt.'] : ['Ihr Termin' . self::WAS . ' ist am ' . $wann . '.', $t['hinweis'] !== '' ? ' ' . $t['hinweis'] : ''];
        if ($anruf) $satz = Anruf::satz($art, $wann);
        return self::mitLink($k, $t, $wann, static fn(bool $aendern): string => self::fassen($k, $anrede, $was, $wann, $satz, $dazu, Absagelink::online($k, $t, $aendern), $art !== 'verlegt'));
    }

    /** Der Patient hat selbst abgesagt, über den Link oder am Telefon: nur bestätigen, ohne Link und ohne Bitte. */
    public static function abgesagt(\PraxisherzModul $k, array $t, bool $eigen): string {
        [$anrede, $was] = self::darf($k, $t, $eigen);
        $wann = Zeit::satz($t['tag'], $t['uhr'], $anruf = Anruf::istAnruf($t));
        $auch = ($d = Mehrere::davor((int)$t['id'])) && $d['stand'] === 'abgesagt' && Termine::aufWunsch($d['id']) ? ' Auch der Termin am ' . Zeit::tagMonat($d['tag']) . ' entfällt.' : '';      // z. B. die Blutabnahme davor; wofür er war, steht nicht da
        return self::fassen($k, $anrede, $was, $wann, ($anruf ? Anruf::satz('abgesagt', $wann) : 'Ihr Termin' . self::WAS . ' am ' . $wann . ' ist abgesagt.') . $auch, '', '', true);
    }

    /** Was die Praxis in SMS nennen lässt, nur an die beim Patienten hinterlegte Nummer. @return array{0:string, 1:string} Anrede, „ (Terminart)“ */
    private static function darf(\PraxisherzModul $k, array $t, bool $eigen): array {
        return [$eigen && $k->darfNennen('name') ? $k->textEinsetzen('{{anrede}}', ['anrede' => \PraxisherzModul::anrede($t['patient'])], 'sms') : '', $eigen && $k->darfNennen('termin') ? ' (' . $t['art_name'] . ')' : ''];
    }

    /** E-Mail nach dem Verlegen durch die Praxis, wenn keine SMS geht. Die Terminart steht nur darin, wenn die Praxis das erlaubt. $code wie bei text(). @return array{betreff:string, text:string} */
    public static function mail(\PraxisherzModul $k, array $t, string $bisher, string $code): array {
        $anruf = Anruf::istAnruf($t); $wann = Zeit::satz($t['tag'], $t['uhr'], $anruf); $telefon = Woerter::praxis($k)[1];
        $was = $k->darfNennen('termin') ? ' (' . $t['art_name'] . ')' : '';
        $o = ['Guten Tag,', ($anruf ? str_replace(self::WAS, $was, ucfirst(Anruf::satz('verlegt', $wann))) : 'Ihr Termin' . $was . ' ist jetzt am ' . $wann . '.') . ' Der bisherige Termin am ' . Zeit::tagMonat($bisher) . ' entfällt.'];
        if ($code !== '') $o[] = (Aenderlink::verschieben($t) ? 'Hier können Sie den Termin ändern oder absagen:' : 'Hier können Sie den Termin absagen:') . "\n" . Aenderlink::mitCode($code);
        $o[] = $telefon !== '' ? 'Passt es Ihnen nicht? Bitte rufen Sie uns an: ' . $telefon : 'Passt es Ihnen nicht? Bitte rufen Sie uns an.';
        $o[] = $k->signatur();
        return ['betreff' => ($anruf ? 'Unser Anruf' : 'Ihr Termin') . ' ist jetzt am ' . Zeit::tagMonat($t['tag']), 'text' => implode("\n\n", $o)];
    }

    /** Noch nicht verschickte SMS zurücknehmen. false = zu spät. */
    public static function zurueck(\PraxisherzModul $k, int $nachricht): bool {
        $n = Speicher::zeile('SELECT * FROM nachrichten WHERE id = ?', [$nachricht]);
        if (!$n || in_array($n['stand'], ['fehler', 'zurueck'], true)) return true;                 // ist nie hinausgegangen
        if ($n['job'] === '' && (int)$n['ab'] > 0) return Speicher::tun("UPDATE nachrichten SET stand = 'zurueck' WHERE id = ? AND job = '' AND stand = 'wartet'", [$nachricht]) > 0;      // noch nicht im Ausgang
        if ($n['job'] === '' || !$k->nachrichtZurueck((string)$n['job'])) return false;
        Speicher::tun("UPDATE nachrichten SET stand = 'zurueck' WHERE id = ?", [$nachricht]);
        if ($n['art'] === 'verzug') Speicher::tun('DELETE FROM verzug_info WHERE nachricht = ?', [$nachricht]);
        return true;
    }

    /** SMS eines Termins, die noch im Ausgang warten und nicht mehr stimmen (abgesagt, verlegt, andere Nummer). Eine SMS für mehrere Termine bleibt, wenn sich nur einer davon ändert: Dazu geht danach eine eigene; $auchAlle = mit ihr. @return bool true = eine SMS zum Termin angehalten */
    public static function anhalten(\PraxisherzModul $k, int $termin, bool $auchAlle = false): bool {
        $o = false;
        Erinnerung::anhalten($k, $termin);
        foreach (Speicher::zeilen("SELECT id, art FROM nachrichten WHERE termin = ? AND stand = 'wartet' AND (job <> '' OR ab > 0)" . ($auchAlle ? '' : ' AND id NOT IN (SELECT sms FROM verbund)'), [$termin]) as $n) $o = (self::zurueck($k, (int)$n['id']) && $n['art'] !== 'verzug') || $o;
        return $o;
    }

    /** Ergebnisse des Ausgangs übernehmen. */
    public static function abgleichen(\PraxisherzModul $k): void {
        foreach (Speicher::zeilen("SELECT id, job, zeit FROM nachrichten WHERE stand = 'wartet' AND NOT (job = '' AND ab > 0) ORDER BY id LIMIT 200") as $n) {
            $s = $n['job'] !== '' ? $k->nachricht((string)$n['job']) : ['stand' => 'unbekannt', 'meldung' => ''];
            // Kein Auftrag und kein Ergebnis mehr da: nach einer Stunde gilt sie als nicht verschickt, damit das Team nachsieht
            if ($s['stand'] === 'unbekannt' && Zeit::jetzt() - (int)$n['zeit'] > 3600) $s = ['stand' => 'fehler', 'meldung' => 'Nicht bekannt, ob die SMS verschickt wurde.'];
            if (in_array($s['stand'], ['gesendet', 'fehler'], true)) Speicher::tun('UPDATE nachrichten SET stand = ?, meldung = ? WHERE id = ?', [$s['stand'], $s['stand'] === 'fehler' ? mb_substr((string)$s['meldung'], 0, 300) : '', $n['id']]);
        }
    }

    /** So viele SMS dürfen jetzt noch in den Ausgang, alle Arten zusammen. Wer viele auf einmal verschickt, fragt vorher. Abgelegtes zählt auch, wenn es dort scheiterte. */
    public static function platz(int $grenze = self::JE_STUNDE): int {
        $ab = [Zeit::jetzt() - 3600];
        return max(0, $grenze - Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE weg = 'sms' AND job <> '' AND stand <> 'zurueck' AND zeit > CAST(? AS INTEGER)", $ab)
            - Speicher::zahl("SELECT COUNT(*) FROM erinnerungen WHERE weg = 'sms' AND job <> '' AND stand <> 'zurueck' AND zeit > CAST(? AS INTEGER)", $ab)
            - Speicher::zahl("SELECT COUNT(*) FROM terminlinks WHERE job <> '' AND geaendert > CAST(? AS INTEGER)", $ab));
    }

    /** Offene Termine, deren letzte SMS nicht hinausging. Um Absagen im Takt „absage“ und Nachrichten aus „Termine klären“ kümmert sich die Telefonliste. @return list<int> */
    public static function gescheitert(): array {
        return array_map('intval', array_column(Speicher::zeilen("SELECT t.id FROM termine t JOIN nachrichten n ON n.id = (SELECT MAX(id) FROM nachrichten WHERE termin = t.id AND art <> 'verzug')
            WHERE n.stand = 'fehler' AND n.takt <> 'absage' AND n.klaerung = 0 AND t.stand IN ('vorgemerkt', 'gebucht', 'abgesagt') AND t.ende > ? ORDER BY t.beginn", [Zeit::jetzt()]), 'id'));
    }
}
