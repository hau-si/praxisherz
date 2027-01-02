<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Was der Posteingang ohne KI weiß und prüft:
 *  - Angaben aus einem eArztbrief (KIM), die das Dokument schon mitbringt (Spalte „vorgabe“),
 *  - Regeln der Praxis (Einstellungen → Regeln für Dokumente): „Fax von dieser Nummer ist immer …“,
 *  - Absender aus dem Verzeichnis der Praxis: an Faxnummer, E-Mail- oder KIM-Adresse erkannt; bei Scans nur als Vorschlag und nur bei genau einem Treffer,
 *  - gelernte Absender: Was die Anmeldung an einem Dokument korrigiert, gilt beim nächsten Dokument desselben Absenders (bei Scans als Vorschlag),
 *  - vermutlich doppelte Dokumente (gleicher Text auf anderem Weg),
 *  - passt der gewählte Patient zum Text?
 *  - Auswertung (Eingänge, Liegezeiten).
 * Rang beim Anwenden: eArztbrief vor Regel vor Verzeichnis vor Gelerntem vor KI. Nichts davon geht an einen KI-Dienst.
 */
final class Wissen {
    public const REGELN_MAX = 30;
    public const GLEICH_TAGE = 30;
    public const GLEICH_ANTEIL = 0.85;    // Anteil gemeinsamer Wörter, ab dem zwei Dokumente als gleich gelten
    public const GLEICH_WOERTER = 40;     // darunter ist ein Vergleich nicht verlässlich
    public const DRINGEND_STUNDEN = 4;

    private static function zeile(mixed $v, int $max): string {
        return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1f\x7f]/u', ' ', is_scalar($v) ? (string)$v : ''))), 0, $max);
    }

    // ---- Gelernte Absender -----------------------------------------------------------------------------------------
    public static function lernenAn(): bool { return Speicher::wert('lernen', '1') === '1'; }

    /** Ohne Absenderangabe des Geräts: nur der Inhalt sagt, von wem das Dokument kommt. */
    public const OHNE_ADRESSE = ['scan', 'upload', 'foto'];

    /** Text für den Namensvergleich: klein, nur Buchstaben und Ziffern, einzelne Leerzeichen. */
    private static function name(string $v): string { return trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($v))); }

    /** Wörter, die in vielen Einrichtungen vorkommen und nichts unterscheiden. */
    private const ALLGEMEIN = ['praxis', 'praxen', 'gemeinschaftspraxis', 'hausarztpraxis', 'facharztpraxis', 'arztpraxis', 'facharzt', 'fachärzte', 'klinik', 'kliniken', 'klinikum', 'krankenhaus', 'zentrum', 'medizinisches',
        'versorgungszentrum', 'medizin', 'innere', 'abteilung', 'station', 'institut', 'labor', 'pflegeheim', 'seniorenheim', 'altenheim', 'pflegedienst', 'ambulanter', 'gmbh', 'ggmbh', 'dres', 'prof'];

    /** Haben zwei Namen ein unterscheidendes Wort gemeinsam („Klinikum Musterort, Chirurgie“ und „Klinikum Musterort Innere“)? */
    private static function verwandt(string $a, string $b): bool {
        $w = static fn(string $x): array => array_filter(explode(' ', self::name($x)), static fn(string $y): bool => mb_strlen($y) >= 4 && !in_array($y, self::ALLGEMEIN, true));
        return (bool)array_intersect($w($a), $w($b));
    }

    /** Ist $name der Patient des Dokuments oder ein Patient aus dem Verzeichnis? Dann nie als Absender merken und nie als Einrichtung anbieten. */
    private static function istPatient(array $d, string $name): bool {
        $n = ' ' . self::name($name) . ' ';
        $nach = self::name((string)$d['p_nachname']);
        $vor = self::name((string)$d['p_vorname']);
        if ($nach !== '' && $vor !== '' && str_contains($n, " $nach ") && str_contains($n, " $vor ")) return true;
        $n = trim((string)preg_replace('/ (?:herr|herrn|frau) /u', ' ', $n));
        if (Faxen::$wege || !in_array(substr_count($n, ' '), [1, 2, 3], true)) return false;
        $k = \PraxisherzPatienten::verzeichnis();
        return $k !== null && (bool)$k::suchen($n, 1, 'patient');
    }

    /** Gehört die Faxnummer bzw. E-Mail-Adresse eines Schlüssels einem Patienten aus dem Verzeichnis (und keiner Einrichtung)? */
    private static function adresseEinesPatienten(string $schluessel): bool {
        [$quelle, $h] = explode(':', $schluessel, 2) + [1 => ''];
        $k = in_array($quelle, ['fax', 'email', 'kim'], true) ? \PraxisherzPatienten::verzeichnis() : null;
        if ($k === null) return false;
        if ($quelle === 'fax') return Faxen::zurFaxnummer($h) === null && in_array('patient', array_column($k::alleNachNummer(Faxen::anzeige(Faxen::nummer($h))), 'art'), true);
        return Faxen::zurAdresse($h) === null && (bool)$k::nachEmail(Faxen::adresse($h), 1);
    }

    /** Schlüssel des Absenders: Faxnummer bzw. E-Mail-/KIM-Adresse; bei Scans, Hochgeladenem und Fotos der Absender, wie ihn die KI gelesen hat. */
    public static function schluessel(array $d): string {
        if (in_array($d['quelle'], self::OHNE_ADRESSE, true)) {
            $n = self::name((string)($d['abs_ki'] ?? ''));
            return mb_strlen($n) >= 5 ? 'scan:' . mb_substr($n, 0, 120) : '';
        }
        $h = mb_strtolower(trim((string)$d['herkunft']));
        if (!in_array($d['quelle'], ['fax', 'email', 'kim'], true) || $h === '' || str_starts_with($h, 'unbekannt')) return '';
        return $d['quelle'] . ':' . mb_substr($h, 0, 120);
    }

    /** Nach „Speichern“ unter „Erkannt“: Art, Kurzname und Absender für diesen Absender merken. */
    public static function lernen(array $d, array $angaben): void {
        $s = self::schluessel($d);
        if ($s === '' || !self::lernenAn() || ($angaben['absender'] === '' && $angaben['kurz'] === '')) return;
        // Schreibt der Patient selbst (Name oder Adresse eines Patienten), wird nichts gemerkt und Früheres vergessen; ebenso, wenn das Verzeichnis gerade nicht lesbar ist
        try {
            if (self::istPatient($d, $angaben['absender']) || (str_starts_with($s, 'scan:') ? self::istPatient($d, (string)$d['abs_ki']) : self::adresseEinesPatienten($s))) {
                Speicher::pdo()->prepare('DELETE FROM absender_wissen WHERE schluessel = ?')->execute([$s]);
                return;
            }
        } catch (\Throwable) {
            return;
        }
        Speicher::pdo()->prepare('INSERT INTO absender_wissen (schluessel, art, kurz, absender, zeit) VALUES (?, ?, ?, ?, ?)
            ON CONFLICT (schluessel) DO UPDATE SET art = excluded.art, kurz = excluded.kurz, absender = excluded.absender, zeit = excluded.zeit')
            // Bei Scans ohne die Art: Dasselbe Krankenhaus schickt Briefe und Laborberichte
            ->execute([$s, str_starts_with($s, 'scan:') ? '' : $angaben['art'], $angaben['kurz'], $angaben['absender'], time()]);
    }

    /** Gelerntes aufräumen (Dienst): einmal am Tag weg, was nach der Löschfrist der Basis niemand mehr brauchte oder was inzwischen zu einem Patienten gehört. Liefert die Anzahl. */
    public static function aufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        if (Speicher::wert('wissen_geprueft') === date('Y-m-d', $jetzt)) return 0;
        $n = 0;
        if (($grenze = dk_modul()->fristen()->grenze('absender', null, $jetzt)) !== null) {
            $weg = Speicher::pdo()->prepare('DELETE FROM absender_wissen WHERE zeit < CAST(? AS INTEGER)');
            $weg->execute([$grenze]);
            $n = $weg->rowCount();
        }
        $weg = Speicher::pdo()->prepare('DELETE FROM absender_wissen WHERE schluessel = ?');
        try {
            foreach (Speicher::pdo()->query('SELECT schluessel, absender FROM absender_wissen')->fetchAll() as $z) {
                $s = (string)$z['schluessel'];
                $niemand = ['p_nachname' => '', 'p_vorname' => ''];
                if (!self::istPatient($niemand, (string)$z['absender']) && !(str_starts_with($s, 'scan:') ? self::istPatient($niemand, substr($s, 5)) : self::adresseEinesPatienten($s))) continue;
                $weg->execute([$s]);
                $n++;
            }
        } catch (\RuntimeException) {
            return $n;                    // Verzeichnis gerade nicht lesbar: beim nächsten Lauf noch einmal
        }
        Speicher::setzen('wissen_geprueft', date('Y-m-d', $jetzt));
        return $n;
    }

    public static function gelernt(array $d): ?array {
        $s = self::schluessel($d);
        if ($s === '' || !self::lernenAn()) return null;
        $q = Speicher::pdo()->prepare('SELECT art, kurz, absender FROM absender_wissen WHERE schluessel = ?');
        $q->execute([$s]);
        return $q->fetch() ?: null;
    }

    // ---- Absender im Verzeichnis der Praxis ------------------------------------------------------------------------
    /** Einrichtung, von der das Dokument sicher kommt (Faxnummer, KIM- oder E-Mail-Adresse des Absenders steht im Verzeichnis); null = unbekannt oder ohne Adresse. */
    public static function einrichtung(array $d): ?array {
        $h = (string)$d['herkunft'];
        return match ((string)$d['quelle']) {
            'fax' => Faxen::zurFaxnummer($h),
            'email', 'kim', 'mail' => Faxen::zurAdresse($h),
            default => null,
        };
    }

    /**
     * Vorschlag für den Absender eines Scans (nie von selbst übernommen): genau eine Einrichtung des Verzeichnisses, deren Name im gelesenen Absender steckt oder deren
     * Fax-, Telefonnummer, E-Mail- oder KIM-Adresse im Briefkopf steht (weiter unten nur, wenn auch der gelesene Name dazu passt); sonst, was die Praxis bei demselben gelesenen Absender zuletzt eingetragen hat.
     * null = nichts Eindeutiges, schon übernommen oder von Hand anders eingetragen.
     * @return array{absender:string,kurz:string,bid:int,woher:string}|null
     */
    public static function vorschlag(array $d): ?array {
        if (!in_array($d['quelle'], self::OHNE_ADRESSE, true) || ($d['absender'] !== '' && $d['absender'] !== ($d['abs_ki'] ?? ''))) return null;
        $v = null;
        $g = self::gelernt($d);
        if ($g && $d['absender'] !== '' && $g['absender'] === $d['absender'] && $g['kurz'] === $d['kurz']) return null;      // jemand hat es genau so gespeichert: nicht weiter fragen
        $c = self::imText($d);
        if ($c) $v = ['absender' => mb_substr((string)$c['name'], 0, 120), 'kurz' => mb_substr((string)$c['benennung'], 0, 40), 'bid' => (int)$c['bid'], 'woher' => 'verzeichnis'];
        elseif ($g) $v = ['absender' => (string)$g['absender'], 'kurz' => (string)$g['kurz'], 'bid' => 0, 'woher' => 'gelernt'];
        if (!$v || $v['absender'] === '' || ($v['absender'] === $d['absender'] && ($v['kurz'] === '' || $v['kurz'] === $d['kurz']))) return null;
        return $v;
    }

    /** So viele Zeichen am Anfang gelten als Briefkopf. */
    private const BRIEFKOPF = 800;

    private static function imText(array $d): ?array {
        $wege = Faxen::zentralWege() ?? [];
        if (!$wege) return null;
        $abs = ' ' . self::name((string)$d['absender']) . ' ';
        $text = mb_strtolower(mb_substr((string)$d['text'], 0, 60000));
        // Nummern und Adressen => steht im Briefkopf? Weiter unten nennt ein Brief auch andere Einrichtungen (Kopie an …, wohnt im …).
        $da = [];
        preg_match_all('#(?:\+|\b0)[0-9][0-9 ()/.\-–]{4,24}#u', $text, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [$x, $wo]) if (($n = Faxen::nummer($x)) !== '') $da[$n] = ($da[$n] ?? false) || $wo < self::BRIEFKOPF;
        preg_match_all('/[a-z0-9._%+-]{1,64}@[a-z0-9.-]{3,120}/', $text, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [$x, $wo]) $da[rtrim($x, '.-')] = ($da[rtrim($x, '.-')] ?? false) || $wo < self::BRIEFKOPF;
        $eigen = self::name((string)(dk_modul()->praxis()['name'] ?? ''));
        $treffer = [];
        foreach ($wege as $z) {
            if ($eigen !== '' && self::name((string)$z['name']) === $eigen) continue;         // die eigene Praxis ist der Empfänger
            $nennt = array_filter([Faxen::nummer((string)($z['fax'] ?? '')), Faxen::nummer((string)($z['telefon'] ?? '')), mb_strtolower((string)($z['email'] ?? '')), mb_strtolower((string)($z['kim'] ?? ''))],
                static fn(string $x): bool => $x !== '' && isset($da[$x]));
            $passt = $nennt && (array_filter($nennt, static fn(string $x): bool => $da[$x]) || self::verwandt((string)$d['absender'], $z['name'] . ' ' . ($z['kurz'] ?? '') . ' ' . ($z['bereich'] ?? '')));
            // Name nur als ganze Wörter und nicht zu allgemein („Praxis“ allein sagt nichts)
            $n = self::name((string)$z['name']);
            if (!$passt && (int)($z['pos'] ?? 0) === 0 && mb_strlen($n) >= 8 && str_contains($n, ' ') && str_contains($abs, ' ' . $n . ' ')) $passt = true;
            if ($passt) $treffer[] = $z;
        }
        return Faxen::eindeutig($treffer);
    }

    /** Vorschlag übernehmen (ein Klick): Absender und Kurzname, sonst nichts. $bid und $absender aus dem Formular müssen noch zum Vorschlag passen. */
    public static function vorschlagNehmen(int $id, string $absender, string $wer): void {
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $v = self::vorschlag($d);
        if (!$v && $absender !== '' && $d['absender'] === $absender) return;                // doppelter Klick oder am anderen PC schon übernommen
        if (!$v || $v['absender'] !== $absender) throw new \InvalidArgumentException('Der Vorschlag gilt nicht mehr. Bitte den Absender unter „Angaben“ eintragen.');
        Ki::vorHand($d);
        $neu = ['absender' => $v['absender']] + ($v['kurz'] !== '' ? ['kurz' => $v['kurz']] : []);
        $kern = Dokumente::kern($d);
        if ($kern['sicher']['absender'] !== '') { $kern['sicher']['absender'] = ''; $neu['kern'] = (string)json_encode($kern, JSON_UNESCAPED_UNICODE); }
        Dokumente::setzen($id, $neu);
        self::lernen($d, ['art' => '', 'absender' => $neu['absender'], 'kurz' => $neu['kurz'] ?? (string)$d['kurz']]);
        Dokumente::vermerken($id, $wer, 'Absender übernommen');
    }

    /** Symbol im Verzeichnis je Dokumentart. */
    public const SYMBOL = ['facharzt' => 'arztpraxis', 'krankenhaus' => 'krankenhaus', 'pflegeheim' => 'pflegeheim', 'pflegedienst' => 'pflegedienst', 'labor' => 'labor'];
    public const MELDEN_FRIST = 600;

    /**
     * Darf der Absender mit einem Klick als Einrichtung ins Verzeichnis? '' = ja; sonst: bekannt | gemeldet (gerade eben) | nein (kein Name, keine Adresse, gehört
     * einem Patienten, das Dokument ist von ihm selbst oder über die Adresse schreiben verschiedene Absender).
     */
    public static function neuerAbsender(array $d): string {
        $name = trim((string)$d['absender']);
        $fax = $d['quelle'] === 'fax' ? Faxen::nummer((string)$d['herkunft']) : '';
        $adr = in_array($d['quelle'], ['email', 'kim', 'mail'], true) ? Faxen::adresse((string)$d['herkunft']) : '';
        if ($name === '' || ($fax === '' && $adr === '') || Faxen::zentralWege() === null) return 'nein';
        if (self::einrichtung($d)) return 'bekannt';
        // Steht die Adresse bei zwei Einrichtungen, ist sie bekannt, nur nicht eindeutig
        foreach ($adr !== '' ? (Faxen::zentralWege() ?? []) : [] as $z) if (in_array($adr, [mb_strtolower((string)($z['email'] ?? '')), mb_strtolower((string)($z['kim'] ?? ''))], true)) return 'bekannt';
        if (self::sammelt($d, $fax, $adr)) return 'nein';
        try {
            if (self::istPatient($d, $name)) return 'nein';
            $k = Faxen::$wege ? null : \PraxisherzPatienten::verzeichnis();
            if ($k && $adr !== '' && $d['quelle'] !== 'kim' && $k::nachEmail($adr, 1)) return 'nein';
            if ($k && $fax !== '') foreach ($k::alleNachNummer(Faxen::anzeige($fax)) as $p) if ($p['art'] === 'patient') return 'nein';
        } catch (\Throwable) {
            return 'nein';
        }
        return isset(self::gemeldet()[hash('sha256', $fax . $adr)]) ? 'gemeldet' : '';
    }

    /**
     * Über diese Nummer oder Adresse kommen Briefe verschiedener Absender (Faxdienst per E-Mail, Scanner der Praxis, „noreply“, eigenes Postfach)? Eingetragen als
     * eine Einrichtung, trüge danach jeder dieser Briefe deren Namen.
     */
    private static function sammelt(array $d, string $fax, string $adr): bool {
        if ($adr !== '') {
            if (preg_match('/^(?:no-?_?reply|do-?not-?reply|(?:e-?)?fax|scan|scanner|kopierer|drucker|mailer-daemon|postmaster)[^@]{0,20}@/', $adr)) return true;
            foreach (Post::alle() as $p) if (in_array($adr, [mb_strtolower((string)($p['adresse'] ?? '')), mb_strtolower((string)($p['nutzer'] ?? ''))], true)) return true;
        }
        $s = Speicher::pdo()->prepare("SELECT absender, herkunft FROM dokumente WHERE id != ? AND quelle = ? AND absender != '' AND herkunft LIKE ? ESCAPE '\\' ORDER BY id DESC LIMIT 50");
        $s->execute([(int)$d['id'], (string)$d['quelle'], $adr !== '' ? '%' . addcslashes($adr, '%_\\') . '%' : (string)$d['herkunft']]);
        foreach ($s->fetchAll() as $x) if (self::name((string)$x['absender']) !== self::name((string)$d['absender']) && !self::verwandt((string)$x['absender'], (string)$d['absender'])) return true;
        return false;
    }

    /** Gerade gemeldete Absender (Prüfwert => Zeit), bis die Basis sie eingetragen hat. @return array<string,int> */
    private static function gemeldet(): array {
        return array_filter((array)json_decode(Speicher::wert('abs_neu', '{}'), true), static fn($z): bool => is_int($z) && $z > time() - self::MELDEN_FRIST);
    }

    /** Absender als feste Einrichtung an das Verzeichnis der Basis melden (nie doppelt, nie überschreibend: Verzeichnis::festMelden). */
    public static function insVerzeichnis(int $id, string $wer): void {
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $stand = self::neuerAbsender($d);
        if ($stand === 'bekannt' || $stand === 'gemeldet') return;
        if ($stand !== '') throw new \InvalidArgumentException('Dieser Absender lässt sich nicht als Einrichtung eintragen. Bitte unter „Angaben“ den Namen der Einrichtung eintragen und speichern.');
        $fax = $d['quelle'] === 'fax' ? Faxen::nummer((string)$d['herkunft']) : '';
        $adr = $fax === '' ? Faxen::adresse((string)$d['herkunft']) : '';
        if (!\PraxisherzPatienten::melden(['fest' => ['name' => mb_substr(trim((string)$d['absender']), 0, 80), 'kurz' => mb_substr((string)$d['kurz'], 0, 30), 'symbol' => self::SYMBOL[$d['art']] ?? '']
            + ($fax !== '' ? ['fax' => Faxen::anzeige($fax)] : ($d['quelle'] === 'kim' ? ['kim' => $adr] : ['email' => $adr]))])) throw new \InvalidArgumentException('Das Verzeichnis ist gerade nicht erreichbar. Bitte später noch einmal versuchen.');
        Speicher::setzen('abs_neu', (string)json_encode([hash('sha256', $fax . $adr) => time()] + self::gemeldet()));
        Dokumente::vermerken($id, $wer, 'Absender ins Verzeichnis eingetragen');
    }

    public static function gelerntZahl(): int { return (int)Speicher::pdo()->query('SELECT COUNT(*) FROM absender_wissen')->fetchColumn(); }
    public static function vergessen(): void { Speicher::pdo()->exec('DELETE FROM absender_wissen'); }

    // ---- Regeln ----------------------------------------------------------------------------------------------------
    /** @return list<array> */
    public static function regeln(): array {
        $roh = json_decode(Speicher::wert('regeln', '[]'), true);
        return array_values(array_filter(is_array($roh) ? $roh : [], fn($r) => is_array($r) && preg_match('/^[0-9a-f]{8}$/D', (string)($r['id'] ?? ''))));
    }

    /** Regel anlegen oder ändern. $personen: Liste der Basis (für „immer vorlegen“). */
    public static function regelSpeichern(array $f, array $personen): void {
        $regeln = self::regeln();
        $id = self::zeile($f['regel'] ?? '', 8);
        $r = ['id' => $id, 'name' => self::zeile($f['name'] ?? '', 60), 'quelle' => self::zeile($f['quelle'] ?? '', 10), 'herkunft' => mb_strtolower(self::zeile($f['herkunft'] ?? '', 80)), 'wort' => mb_strtolower(self::zeile($f['wort'] ?? '', 80)),
            'art' => self::zeile($f['art'] ?? '', 20), 'kurz' => self::zeile($f['kurz'] ?? '', 40), 'absender' => self::zeile($f['absender'] ?? '', 120), 'arzt' => self::zeile($f['arzt'] ?? '', 64), 'arzt_name' => '',
            'papierkorb' => (int)self::zeile($f['papierkorb'] ?? '0', 3)];
        if ($r['name'] === '') throw new \InvalidArgumentException('Bitte einen Namen für die Regel eintragen.');
        if ($r['quelle'] !== '' && !isset(Dokumente::QUELLEN[$r['quelle']])) throw new \InvalidArgumentException('Unbekannter Eingang.');
        if ($r['art'] !== '' && !isset(Dokumente::ARTEN[$r['art']])) throw new \InvalidArgumentException('Unbekannte Art.');
        if ($r['quelle'] === '' && $r['herkunft'] === '' && $r['wort'] === '') throw new \InvalidArgumentException('Die Regel braucht eine Bedingung (Eingang, Absender oder Wort im Text) – sonst gälte sie für alles.');
        if ($r['wort'] !== '' && mb_strlen($r['wort']) < 4) throw new \InvalidArgumentException('Das Wort im Text braucht mindestens vier Zeichen.');
        if ($r['papierkorb'] < 0 || $r['papierkorb'] > 365) throw new \InvalidArgumentException('Tage bis zum Papierkorb: 0 (nie) bis 365.');
        if ($r['arzt'] !== '' && $r['arzt'] !== '*') {
            $p = array_values(array_filter(Dokumente::aerzte($personen), fn($x) => $x['login'] === $r['arzt']));
            if (!$p) throw new \InvalidArgumentException('Diese Person kann nicht vidieren.');
            $r['arzt_name'] = (string)$p[0]['name'];
        }
        if ($r['art'] === '' && $r['kurz'] === '' && $r['absender'] === '' && $r['arzt'] === '' && $r['papierkorb'] === 0) throw new \InvalidArgumentException('Die Regel bewirkt nichts. Bitte mindestens eine Folge wählen.');
        if ($id === '') {
            if (count($regeln) >= self::REGELN_MAX) throw new \InvalidArgumentException('Höchstens ' . self::REGELN_MAX . ' Regeln.');
            $r['id'] = bin2hex(random_bytes(4));
            $regeln[] = $r;
        } else {
            $da = false;
            foreach ($regeln as $i => $x) if ($x['id'] === $id) { $regeln[$i] = $r; $da = true; }
            if (!$da) throw new \InvalidArgumentException('Die Regel gibt es nicht mehr.');
        }
        Speicher::setzen('regeln', (string)json_encode($regeln, JSON_UNESCAPED_UNICODE));
    }

    public static function regelLoeschen(string $id): void {
        Speicher::setzen('regeln', (string)json_encode(array_values(array_filter(self::regeln(), fn($r) => $r['id'] !== $id)), JSON_UNESCAPED_UNICODE));
    }

    /** Erste Regel, die auf das Dokument passt (alle angegebenen Bedingungen müssen stimmen). */
    public static function regelFuer(array $d): ?array {
        $herkunft = mb_strtolower((string)$d['herkunft']);
        $text = null;
        foreach (self::regeln() as $r) {
            if (($r['quelle'] ?? '') !== '' && $r['quelle'] !== $d['quelle']) continue;
            if (($r['herkunft'] ?? '') !== '' && !str_contains($herkunft, $r['herkunft'])) continue;
            if (($r['wort'] ?? '') !== '') {
                $text ??= mb_strtolower((string)$d['text']);
                if (!str_contains($text, $r['wort'])) continue;
            }
            return $r;
        }
        return null;
    }

    // ---- Anwenden --------------------------------------------------------------------------------------------------
    /**
     * Vorgaben auf ein Dokument anwenden: nach der Aufbereitung ($nachKi = false) und noch einmal, nachdem die KI gelesen hat (sie
     * überschreibt sonst, was die Praxis schon besser weiß). Vorlegen und Papierkorb-Frist einer Regel gelten nur beim ersten Mal.
     */
    public static function anwenden(int $id, bool $nachKi = false): void {
        $d = Dokumente::eins($id);
        if (!$d) return;
        $felder = [];
        $woher = [];
        // Von hier kommt noch etwas: Gelerntes bleibt (aufraeumen); höchstens einmal im Monat vermerkt
        Speicher::pdo()->prepare('UPDATE absender_wissen SET zeit = ? WHERE schluessel = ? AND zeit < ?')->execute([time(), self::schluessel($d), time() - 30 * 86400]);
        // Bei Scans sind Verzeichnis und Gelerntes nur ein Vorschlag am Dokument (vorschlag)
        $g = in_array($d['quelle'], self::OHNE_ADRESSE, true) ? null : self::gelernt($d);
        if ($g) {
            foreach (['art', 'kurz', 'absender'] as $f) if ($g[$f] !== '') $felder[$f] = $g[$f];
            $woher[] = 'bekannter Absender';
        }
        // Absender steht im Verzeichnis der Praxis (Faxnummer, E-Mail- oder KIM-Adresse): Name und Benennung von dort, z. B. „APH Beispiel WB 1“
        // (Kurzname der Einrichtung + Kurzname des Bereichs; Wunsch des Nutzers 19.12.2026). Geht vor Gelerntem und KI, hinter Regel und eArztbrief.
        $c = self::einrichtung($d);
        if ($c) {
            $felder['absender'] = mb_substr((string)$c['name'], 0, 120);
            if ((string)$c['benennung'] !== '') $felder['kurz'] = mb_substr((string)$c['benennung'], 0, 60);
            $woher[] = 'Verzeichnis der Praxis';
        }
        $r = self::regelFuer($d);
        if ($r) {
            foreach (['art', 'kurz', 'absender'] as $f) if (($r[$f] ?? '') !== '') $felder[$f] = $r[$f];
            $woher[] = 'Regel „' . $r['name'] . '“';
        }
        $v = json_decode((string)$d['vorgabe'], true);
        if (is_array($v) && array_intersect_key($v, ['absender' => 1, 'patient' => 1])) {      // sonst nur Text oder Warnung der Nachricht
            // Ohne Betreff: der Titel eines eArztbriefs ist meist „E-Arztbrief zu <Name> <Geburtsdatum>“ – den Betreff schreibt die KI (Wunsch des Nutzers 16.12.2026).
            foreach (['absender', 'kurz', 'datum'] as $f) if (is_string($v[$f] ?? null) && $v[$f] !== '') $felder[$f] = $v[$f];
            if (!isset($felder['art']) && is_string($v['art'] ?? null) && isset(Dokumente::ARTEN[$v['art']])) $felder['art'] = $v['art'];
            $p = is_array($v['patient'] ?? null) ? $v['patient'] : [];
            if (($p['nachname'] ?? '') !== '' && !in_array($d['p_stand'], ['hand', 'telefonbuch', 'gefunden', 'mehrdeutig'], true)) {
                $felder += ['p_nachname' => (string)$p['nachname'], 'p_vorname' => (string)($p['vorname'] ?? ''), 'p_geb' => (string)($p['geburtsdatum'] ?? ''), 'p_stand' => 'ki'];
            }
            $woher[] = 'eArztbrief';
        }
        if (!$nachKi && $r) {
            if ((int)($r['papierkorb'] ?? 0) > 0) $felder['weg_ab'] = (int)$d['eingang'] + (int)$r['papierkorb'] * 86400;
            if (($r['arzt'] ?? '') !== '' && in_array($d['status'], ['neu', 'lesen', 'offen'], true)) $felder['regel_arzt'] = $r['id'];
        }
        if ($felder) {
            Dokumente::setzen($id, $felder);
            if (!$nachKi) Dokumente::vermerken($id, '', 'Angaben übernommen: ' . implode(', ', $woher));
        }
        Geschwister::abgleichen($id);
    }

    /** Regel „immer vorlegen“: sobald das Dokument an der Anmeldung liegt (also nach der KI), geht es zur Ansicht an Ärztin oder Arzt. Liefert die Anzahl. */
    public static function vorlegen(): int {
        $n = 0;
        $regeln = array_column(self::regeln(), null, 'id');
        foreach (Speicher::pdo()->query("SELECT id, regel_arzt FROM dokumente WHERE regel_arzt != '' AND status = 'offen'")->fetchAll() as $d) {
            $r = $regeln[$d['regel_arzt']] ?? null;
            $felder = ['regel_arzt' => ''];
            if ($r && ($r['arzt'] ?? '') !== '') {
                $felder += ['status' => 'arzt', 'arzt' => $r['arzt'] === '*' ? '' : $r['arzt'], 'arzt_name' => $r['arzt'] === '*' ? '' : (string)$r['arzt_name'], 'arzt_von' => 'Regel „' . $r['name'] . '“', 'arzt_frage' => '', 'arzt_zeit' => time()];
                Dokumente::vermerken((int)$d['id'], '', 'Nach Regel „' . $r['name'] . '“ vorgelegt' . ($r['arzt'] === '*' ? '' : ' an ' . $r['arzt_name']));
                $n++;
            }
            Dokumente::setzen((int)$d['id'], $felder);
        }
        return $n;
    }

    /** Regel „nach n Tagen in den Papierkorb“: nur Unberührtes an der Anmeldung, nie Dringendes, nie mit offener Aufgabe. Liefert die Anzahl. */
    public static function ablaufen(?int $jetzt = null): int {
        $jetzt ??= time();
        $s = Speicher::pdo()->prepare("SELECT id, status FROM dokumente WHERE weg_ab > 0 AND weg_ab < ? AND status = 'offen' AND dringend = 0 AND vidiert_zeit = 0
            AND NOT EXISTS (SELECT 1 FROM aufgaben a WHERE a.dokument = dokumente.id AND a.erledigt = 0)");
        $s->execute([$jetzt]);
        $n = 0;
        foreach ($s->fetchAll() as $d) {
            Dokumente::setzen((int)$d['id'], ['status' => 'papierkorb', 'vor_papierkorb' => $d['status'], 'weg_ab' => 0]);
            Dokumente::vermerken((int)$d['id'], '', 'Nach Regel in den Papierkorb gelegt');
            $n++;
        }
        return $n;
    }

    // ---- Doppelte --------------------------------------------------------------------------------------------------
    /** Wörter eines Textes für den Vergleich (ab vier Zeichen, klein, ohne Ziffernfolgen wie Faxkopfzeilen). @return array<string,true> */
    public static function woerter(string $text): array {
        preg_match_all('/[\p{L}]{4,}/u', mb_strtolower(mb_substr($text, 0, 60000)), $m);
        return array_fill_keys(array_slice(array_unique($m[0]), 0, 4000), true);
    }

    /** Anteil gemeinsamer Wörter (0 bis 1). */
    public static function aehnlich(array $a, array $b): float {
        if (!$a || !$b) return 0.0;
        $gemeinsam = count(array_intersect_key($a, $b));
        return $gemeinsam / (count($a) + count($b) - $gemeinsam);
    }

    /** Nach der Aufbereitung: Gibt es dasselbe Dokument schon (z. B. per Fax und per KIM)? Merkt die Nummer des älteren in „gleich“. */
    public static function doppeltSuchen(int $id): int {
        $d = Dokumente::eins($id);
        if (!$d) return 0;
        $w = self::woerter((string)$d['text']);
        if (count($w) < self::GLEICH_WOERTER) return 0;
        $s = Speicher::pdo()->prepare("SELECT id, text FROM dokumente WHERE id != ? AND status != 'papierkorb' AND eingang > ? AND seiten BETWEEN ? AND ? AND length(text) BETWEEN CAST(? AS INTEGER) AND CAST(? AS INTEGER) ORDER BY id DESC LIMIT 300");
        $l = strlen((string)$d['text']);
        $s->execute([$id, (int)$d['eingang'] - self::GLEICH_TAGE * 86400, max(1, (int)$d['seiten'] - 1), (int)$d['seiten'] + 1, (int)($l * 0.6), (int)($l * 1.6) + 200]);
        foreach ($s->fetchAll() as $x) {
            if (self::aehnlich($w, self::woerter((string)$x['text'])) >= self::GLEICH_ANTEIL) {
                Dokumente::setzen($id, ['gleich' => (int)$x['id']]);
                return (int)$x['id'];
            }
        }
        return 0;
    }

    // ---- Passt der Patient zum Text? -------------------------------------------------------------------------------
    public const LESBAR_AB = 40;       // so viele Buchstaben und Ziffern braucht es, damit „steht nicht im Text“ etwas aussagt
    public const KAUM_LESBAR = 'Der Text war kaum lesbar. Bitte prüfen Sie, ob das Dokument zu diesem Patienten gehört.';
    public const KAUM_WAHL = 'Der Text war kaum lesbar. Bitte vergleichen Sie Ihre Auswahl mit dem Dokument.';
    public const KURZE_MAIL = 'Die E-Mail enthält kaum Text. Bitte prüfen Sie, ob sie zu diesem Patienten gehört.';

    /** Hinweis, wenn zu wenig Text da ist, um den Patienten daran zu erkennen (Bild, Handschrift, schlechtes Fax); '' = genug Text oder noch nicht aufbereitet. */
    public static function kaumLesbar(array $d): string {
        if (($d['status'] ?? '') === 'neu' || preg_match_all('/[\p{L}\p{N}]/u', (string)$d['text']) >= self::LESBAR_AB) return '';
        return ($d['quelle'] ?? '') === 'mail' ? self::KURZE_MAIL : self::KAUM_LESBAR;
    }

    /** Praktisch kein Text (weniger als LESBAR_AB Zeichen, Satzzeichen mitgezählt): enger als kaumLesbar. */
    public static function fastLeer(array $d): bool { return mb_strlen(preg_replace('/\s+/u', '', (string)$d['text']) ?? '') < self::LESBAR_AB; }

    /**
     * '' = passt oder kein Patient; sonst der Hinweis, was im Text fehlt bzw. dass er kaum lesbar war. Geprüft werden Nachname und
     * Geburtsdatum (übliche Schreibweisen); fehlt eines von beiden, verlangt die Ablage eine Bestätigung. Fragen immer über Akte::zweifel.
     */
    public static function patientPasst(array $d): string {
        $text = mb_strtolower((string)$d['text']);
        $nach = mb_strtolower(trim((string)$d['p_nachname']));
        $kaum = $nach !== '' ? self::kaumLesbar($d) : '';
        if (mb_strlen($nach) < 2 || ($d['status'] ?? '') === 'neu') return $kaum;
        $klar = static fn(string $s): string => strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', '-' => ' ']);
        $nameDa = str_contains($klar($text), $klar($nach));
        $gebDa = $kaum === '';         // ohne eingetragenes Geburtsdatum genügt der Name nur in einem lesbaren Text
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string)$d['p_geb'], $m)) {
            [$j, $mo, $t] = [(int)$m[1], (int)$m[2], (int)$m[3]];
            $ziffern = preg_replace('/\s+/', '', $text) ?? '';
            $gebDa = false;
            foreach ([sprintf('%02d.%02d.%04d', $t, $mo, $j), sprintf('%d.%d.%04d', $t, $mo, $j), sprintf('%02d.%02d.%02d', $t, $mo, $j % 100), sprintf('%04d-%02d-%02d', $j, $mo, $t), sprintf('%02d/%02d/%04d', $t, $mo, $j)] as $form) {
                if (str_contains($ziffern, $form)) { $gebDa = true; break; }
            }
        }
        if ($nameDa && $gebDa) return '';
        if ($kaum !== '') return $kaum;
        if (!$nameDa && !$gebDa) return 'Im Text des Dokuments stehen weder der Nachname noch das Geburtsdatum dieses Patienten.';
        return $nameDa ? 'Im Text des Dokuments steht das Geburtsdatum dieses Patienten nicht.' : 'Im Text des Dokuments steht der Nachname dieses Patienten nicht.';
    }

    // ---- Liegezeiten und Auswertung --------------------------------------------------------------------------------
    public static function dringendStunden(): int { return max(0, min(72, (int)Speicher::wert('dringend_stunden', (string)self::DRINGEND_STUNDEN))); }

    /** Dringende Dokumente, die länger als eingestellt unvidiert liegen. */
    public static function dringendUeberfaellig(?int $jetzt = null): int {
        $h = self::dringendStunden();
        if ($h < 1) return 0;
        $s = Speicher::pdo()->prepare("SELECT COUNT(*) FROM dokumente WHERE " . Dokumente::dringendSql() . " AND (status != 'erledigt' OR ? = '1') AND eingang < ?");
        $s->execute([Speicher::wert('dringend_arzt'), ($jetzt ?? time()) - $h * 3600]);
        return (int)$s->fetchColumn();
    }

    /** Zahlen der letzten $tage Tage, soweit die Dokumente noch aufbewahrt sind. Nie Namen oder Inhalte. */
    public static function auswertung(int $tage = 30, ?int $jetzt = null): array {
        $jetzt ??= time();
        $s = Speicher::pdo()->prepare("SELECT quelle, status, eingang, erledigt, abgelegt, dringend, vidiert_zeit FROM dokumente WHERE eingang > ? AND status != 'papierkorb'");
        $s->execute([$jetzt - $tage * 86400]);
        $a = ['tage' => $tage, 'gesamt' => 0, 'quellen' => [], 'erledigt' => 0, 'abgelegt' => 0, 'offen' => 0, 'offen_alt' => 0, 'dauer' => null, 'dringend' => 0, 'dringend_dauer' => null];
        $dauern = $dd = [];
        foreach ($s->fetchAll() as $d) {
            $a['gesamt']++;
            $a['quellen'][$d['quelle']] = ($a['quellen'][$d['quelle']] ?? 0) + 1;
            if ($d['status'] === 'erledigt' && (int)$d['erledigt'] > 0) { $a['erledigt']++; $dauern[] = (int)$d['erledigt'] - (int)$d['eingang']; }
            elseif ($d['status'] !== 'erledigt') { $a['offen']++; if ((int)$d['eingang'] < $jetzt - 3 * 86400) $a['offen_alt']++; }
            if ((int)$d['abgelegt'] > 0) $a['abgelegt']++;
            if ((int)$d['dringend']) { $a['dringend']++; if ((int)$d['vidiert_zeit'] > 0) $dd[] = (int)$d['vidiert_zeit'] - (int)$d['eingang']; }
        }
        $mitte = static function (array $x): ?int { if (!$x) return null; sort($x); return (int)$x[intdiv(count($x), 2)]; };
        $a['dauer'] = $mitte($dauern);
        $a['dringend_dauer'] = $mitte($dd);
        arsort($a['quellen']);
        return $a;
    }

    public static function dauerText(?int $sekunden): string {
        if ($sekunden === null) return '–';
        if ($sekunden < 3600) return max(1, (int)round($sekunden / 60)) . ' Min.';
        if ($sekunden < 48 * 3600) return number_format($sekunden / 3600, 1, ',', '') . ' Std.';
        return number_format($sekunden / 86400, 1, ',', '') . ' Tage';
    }
}
