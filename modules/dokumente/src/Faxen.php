<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Fax-Ausgang: Entwürfe (gedruckt auf einen Faxdrucker, hochgeladen, aus dem Ordner „Fax-Ausgang“ oder aus dem Posteingang), Senden über
 * die Telefonanlage des Moduls Telefon, Stand und Versuche, Sendeberichte, Empfänger aus dem Verzeichnis der Praxis, Faxdrucker und Sperren.
 *
 * Gesendet wird über den Austauschordner mit dem Modul Telefon (Format: modules/telefon/docs/AUSTAUSCH-FAX.md): Dieses Modul legt einen
 * Auftrag nach queue/<auftrag>/ (job.json + doc.pdf), der Fax-Dienst der Telefonanlage sendet und legt einen Bericht ab, den dieses Modul
 * sofort abholt. Im Austauschordner bleiben nur laufende Aufträge.
 */
final class Faxen {
    public static string $austausch = '/var/spool/praxisherz/austausch/dokumente_telefon';
    /** Meldung ohne Telefonanlage; der Weg ist ein Ziel der Basis (core/php/Ziele.php), core.js macht daraus einen Link. */
    public const OHNE_TELEFON = 'Die Telefonanlage ist nicht erreichbar. Zum Faxen muss das Modul Telefon installiert sein (Einrichtung → Module → Telefon).';
    public const VORSATZ = 'vFax';                 // Faxdrucker heißen vFax, vFax2, vFaxLabor … (module.toml [printer_list])
    public const MAX_DRUCKER = 8;                  // zusammen mit den festen Druckern vPatient und Hausbesuch höchstens 10 (Basis)
    public const MAX_EMPFAENGER = 5;
    public const MAX_ANHAENGE = 10;
    public const ENTWURF_ALT = 7200;               // ab zwei Stunden zählt ein Entwurf als vergessen (Zahl am Knopf „Ausgang“, Hinweis)
    public const VERLOREN_NACH = 900;              // Auftrag ist weder in der Warteschlange noch als Bericht da
    /** Vorwahlen hinter der 0, die nie angewählt werden (teure Sonderrufnummern, Auskunft). Gleiche Liste: FAX_GESPERRT in telefon/lib/anlage.py. */
    public const GESPERRT = ['900', '137', '138', '118', '19'];
    public const QUELLEN = ['drucker' => 'Gedruckt', 'upload' => 'Hochgeladen', 'ordner' => 'Aus dem Ordner „Fax-Ausgang“', 'dokument' => 'Aus dem Posteingang', 'kimtext' => 'KIM-Nachricht',
        'patientordner' => 'Aus dem Ordner „Patienten-Ausgang“'];
    /** Ergebnis des Fax-Dienstes in Alltagssprache. */
    public const GRUND = ['OK' => 'gesendet', 'BUSY' => 'besetzt', 'BELEGT' => 'Leitung der Praxis belegt', 'NOANSWER' => 'niemand hat abgenommen', 'CONGESTION' => 'Netz überlastet oder Nummer nicht erreichbar',
        'CHANUNAVAIL' => 'Leitung nicht verfügbar', 'FAX' => 'Übertragung abgebrochen (Gegenstelle oder Leitung)', 'OTHER' => 'unbekannter Fehler', 'GESPERRT' => 'Nummer gesperrt',
        'cancelled' => 'abgebrochen', 'UNTERBROCHEN' => 'durch einen Neustart unterbrochen', 'DOKUMENT' => 'Dokument nicht lesbar', 'ZEIT' => 'Zeit überschritten',
        'VERLOREN' => 'Auftrag ist bei der Telefonanlage nicht angekommen'];

    public static function bereit(): bool { return @is_dir(self::$austausch); }

    // ---- Nummern -------------------------------------------------------------------------------------------------
    /** Faxnummer in der Form der Telefonanlage: nur Ziffern mit Ländervorwahl, ohne „+“ und „00“ (030 9876543 → 49309876543). '' = ungültig. */
    public static function nummer(string $eingabe): string {
        $z = (string)preg_replace('/[^0-9]/', '', $eingabe);
        if (str_starts_with($z, '00')) $z = substr($z, 2);
        elseif (str_starts_with($z, '0')) $z = '49' . substr($z, 1);
        return strlen($z) >= 6 && strlen($z) <= 20 ? $z : '';
    }

    public static function anzeige(string $n): string { return $n === '' ? '' : (str_starts_with($n, '49') ? '0' . substr($n, 2) : '+' . $n); }

    /** '' oder der Grund, warum an diese Nummer nicht gefaxt wird. */
    public static function gesperrt(string $n): string {
        if (!str_starts_with($n, '49')) return Speicher::wert('fax_ausland') === '1' ? '' : 'Faxe ins Ausland sind ausgeschaltet. Ein Admin kann sie unter Einstellungen → Fax erlauben.';
        foreach (self::GESPERRT as $v) if (str_starts_with($n, '49' . $v)) return 'Sonderrufnummern (0900, 0137, 0138, 019, 118) sind für Faxe gesperrt.';
        return '';
    }

    private static function zeile(mixed $v, int $max): string {
        return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1f\x7f]/u', ' ', is_scalar($v) ? (string)$v : ''))), 0, $max);
    }

    /** Empfänger aus dem Formular: empf[i][name|nummer]. Eine Nummer im Namensfeld gilt als Nummer. */
    public static function empfaenger(array $roh): array {
        $liste = [];
        foreach (array_slice(array_values($roh), 0, self::MAX_EMPFAENGER) as $i => $e) {
            if (!is_array($e)) continue;
            $name = self::zeile($e['name'] ?? '', 80);
            $num = self::zeile($e['nummer'] ?? '', 40);
            if ($name === '' && $num === '') continue;
            if ($num === '' && preg_match('#^[0-9 +/().-]{6,30}$#D', $name)) { $num = $name; $name = ''; }
            if ($num === '') {   // nur ein Name: im Verzeichnis nachsehen
                foreach (self::kontakte() as $c) if (mb_strtolower((string)$c['name']) === mb_strtolower($name)) { $num = self::anzeige((string)$c['nummer']); break; }
            }
            $n = self::nummer($num);
            $nr = $i + 1;
            if ($n === '') throw new \InvalidArgumentException("Empfänger $nr: Die Faxnummer fehlt oder ist ungültig.");
            if (($grund = self::gesperrt($n)) !== '') throw new \InvalidArgumentException("Empfänger $nr: $grund");
            if (isset($liste[$n])) continue;
            $liste[$n] = ['name' => $name !== '' ? $name : self::anzeige($n), 'nummer' => $n];
        }
        if (!$liste) throw new \InvalidArgumentException('Bitte einen Empfänger mit Faxnummer angeben.');
        return array_values($liste);
    }

    // ---- Empfänger aus dem Verzeichnis der Praxis ------------------------------------------------------------------
    /** Tests: Ersatz für das zentrale Verzeichnis – liefert die Wege (wie Verzeichnis::festWege) oder null = es gibt keins. */
    public static ?\Closure $wege = null;

    /** Wege der festen Einträge aus dem Verzeichnis der Basis (Praxis → Verzeichnis → Feste Nummern). null = noch kein Verzeichnis. */
    public static function zentralWege(string $suche = ''): ?array {
        try {
            if (self::$wege) return (self::$wege)($suche);
            $k = \PraxisherzPatienten::verzeichnis();
            return $k ? $k::festWege($suche) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string,true> Faxnummern, die hier als Favorit gemerkt sind */
    public static function favoriten(): array {
        return array_fill_keys(Speicher::pdo()->query('SELECT nummer FROM fax_favoriten')->fetchAll(\PDO::FETCH_COLUMN), true);
    }

    public static function favoritSetzen(string $nummer, bool $an): void {
        $n = self::nummer($nummer);
        if ($n === '') return;
        Speicher::pdo()->prepare($an ? 'INSERT OR IGNORE INTO fax_favoriten (nummer) VALUES (?)' : 'DELETE FROM fax_favoriten WHERE nummer = ?')->execute([$n]);
    }

    /**
     * Empfänger zum Faxen: Einträge des Verzeichnisses mit Faxnummer (Wunsch des Nutzers 21.12.2026: nur diese), jede Faxnummer einmal, Favoriten zuerst.
     * Schlüssel: id (Kennung des Wegs), rid, bid, pos, name, nummer, notiz, favorit, symbol, zeichen (des Bereichs: Stockwerk oder Symbol), telefon, kim, email, benennung, einrichtung.
     */
    public static function kontakte(string $suche = ''): array {
        $fav = self::favoriten();
        $o = [];
        foreach (self::zentralWege($suche) ?? [] as $z) {
            $n = self::nummer((string)($z['fax'] ?? ''));
            if ($n === '' || isset($o[$n])) continue;
            $sym = (string)($z['symbol'] ?? '');
            $o[$n] = ['id' => (int)$z['bid'], 'rid' => (int)$z['rid'], 'bid' => (int)$z['bid'], 'pos' => (int)($z['pos'] ?? 0),
                'name' => trim((string)$z['name'] . ((string)($z['bereich'] ?? '') !== '' ? ' · ' . $z['bereich'] : '')), 'nummer' => $n, 'notiz' => (string)($z['notiz'] ?? ''),
                'favorit' => isset($fav[$n]) ? 1 : 0, 'symbol' => isset(self::SYMBOLE[$sym]) ? $sym : '', 'zeichen' => (string)($z['bereich_symbol'] ?? ''), 'telefon' => self::nummer((string)($z['telefon'] ?? '')),
                'kim' => (string)($z['kim'] ?? ''), 'email' => (string)($z['email'] ?? ''), 'benennung' => (string)($z['benennung'] ?? ''), 'einrichtung' => (string)$z['name']];
        }
        $o = array_values($o);
        usort($o, fn($a, $b) => [-$a['favorit'], mb_strtolower($a['name'])] <=> [-$b['favorit'], mb_strtolower($b['name'])]);
        return $o;
    }

    public static function kontakt(int $id): ?array {
        foreach (self::kontakte() as $c) if ($c['id'] === $id) return $c;
        return null;
    }

    /** Eintrag zu einer Faxnummer (z. B. Absender eines empfangenen Faxes); null = unbekannt. */
    public static function zurFaxnummer(string $nummer): ?array {
        $n = self::nummer($nummer);
        if ($n === '') return null;
        foreach (self::kontakte() as $c) if ($c['nummer'] === $n) return $c;
        return null;
    }

    /** Eintrag des Verzeichnisses, von dem ein Dokument kommt (für das Symbol): Faxnummer, KIM-Adresse, E-Mail, sonst genau dieser Name; null = keiner. */
    public static function vonWem(array $d): ?array {
        static $wege = null;
        if ($wege === null || self::$wege) {
            $wege = [];
            foreach (self::zentralWege() ?? [] as $z) {
                $name = trim((string)$z['name'] . ((string)($z['bereich'] ?? '') !== '' ? ' · ' . $z['bereich'] : ''));
                foreach (['f' . self::nummer((string)($z['fax'] ?? '')), 'a' . mb_strtolower((string)($z['kim'] ?? '')), 'a' . mb_strtolower((string)($z['email'] ?? '')), 'n' . mb_strtolower($name)] as $s) if (strlen($s) > 1) $wege[$s] ??= $z;
            }
        }
        $h = (string)$d['herkunft'];
        return ($d['quelle'] === 'fax' ? $wege['f' . self::nummer($h)] ?? null : ($h !== '' ? $wege['a' . self::adresse($h)] ?? null : null)) ?? $wege['n' . mb_strtolower((string)$d['absender'])] ?? null;
    }

    /** Weg aus dem Verzeichnis als Absender: rid, bid, name (wie in kontakte()), benennung, telefon. */
    public static function alsAbsender(array $z): array {
        return ['rid' => (int)$z['rid'], 'bid' => (int)$z['bid'], 'pos' => (int)($z['pos'] ?? 0), 'name' => trim((string)$z['name'] . ((string)($z['bereich'] ?? '') !== '' ? ' · ' . $z['bereich'] : '')),
            'benennung' => (string)($z['benennung'] ?? ''), 'telefon' => self::nummer((string)($z['telefon'] ?? '')), 'einrichtung' => (string)$z['name']];
    }

    /**
     * Die eine Einrichtung zu gefundenen Wegen: genau ein Weg = dieser Bereich, mehrere Wege derselben Einrichtung = die Einrichtung selbst, verschiedene
     * Einrichtungen = null (nie raten). @param list<array> $wege
     */
    public static function eindeutig(array $wege): ?array {
        $wege = array_values(array_column($wege, null, 'bid'));
        if (!$wege || count(array_unique(array_column($wege, 'rid'))) > 1) return null;
        if (count($wege) === 1) return self::alsAbsender($wege[0]);
        foreach ($wege as $w) if ((int)($w['pos'] ?? 0) === 0) return self::alsAbsender($w);
        return ['bereich' => '', 'benennung' => (string)($wege[0]['kurz'] ?? '')] + self::alsAbsender(['bereich' => ''] + $wege[0]);
    }

    /** E-Mail-Adresse aus „Name <adresse>“ oder der bloßen Adresse, klein; '' = keine. */
    public static function adresse(string $roh): string {
        $a = mb_strtolower(trim(preg_match('/<([^<>]+)>/', $roh, $m) ? $m[1] : $roh));
        return filter_var($a, FILTER_VALIDATE_EMAIL) !== false ? $a : '';
    }

    /** Einrichtung des Verzeichnisses zu einer E-Mail- oder KIM-Adresse; null = unbekannt oder nicht eindeutig. Patienten kommen hier nie vor (nur feste Einträge). */
    public static function zurAdresse(string $roh): ?array {
        $a = self::adresse($roh);
        if ($a === '') return null;
        return self::eindeutig(array_filter(self::zentralWege() ?? [], static fn(array $z): bool => mb_strtolower((string)($z['email'] ?? '')) === $a || mb_strtolower((string)($z['kim'] ?? '')) === $a));
    }

    // ---- Heim des Patienten: Faxempfänger vorwählen (nie von selbst senden) -------------------------------------------
    /** Tests: Ersatz für das Verzeichnis (Patient → Verzeichnis::heimVon oder null). */
    public static ?\Closure $heim = null;

    /**
     * Heim des Patienten als Faxempfänger: rid, bid (0 = ohne Wohnbereich), name (wie in kontakte()), nummer ('' = dort steht keine Faxnummer); das Fax des
     * Wohnbereichs geht vor. Nur, wenn die Patientennummer im Verzeichnis sicher zu genau diesem Patienten gehört, sonst null: Ein falsches Heim wäre ein Datenschutzfehler.
     */
    public static function heim(array $p): ?array {
        $nr = ltrim((string)($p['nummer'] ?? ''), '0');
        if ($nr === '') return null;
        try {
            if (self::$heim) $h = (self::$heim)($p);
            else {
                $v = \PraxisherzPatienten::verzeichnis();
                $e = $v && method_exists($v, 'heimVon') ? $v::sicher($p) : null;
                $h = $e && ltrim((string)$e['nummer'], '0') === $nr ? $v::heimVon($e) : null;
            }
        } catch (\Throwable) {
            return null;
        }
        if (!$h) return null;
        $n = self::nummer((string)$h['fax']['nummer']);
        return ['rid' => (int)$h['rid'], 'bid' => (int)$h['bid'], 'nummer' => $n, 'name' => $h['heim'] . ($h['bereich'] !== '' && ($n === '' || $h['fax']['bid'] === $h['bid']) ? ' · ' . $h['bereich'] : '')];
    }

    /** Heim des Patienten an einem Dokument; ist die Zuordnung noch zu prüfen, null. */
    public static function heimZumDokument(array $d): ?array {
        return self::patientSicher($d) ? self::heim(['nummer' => $d['p_nummer'], 'vorname' => $d['p_vorname'], 'nachname' => $d['p_nachname'], 'geburtsdatum' => $d['p_geb']]) : null;
    }

    /**
     * Darf mit diesem Patienten weitergearbeitet werden (Heim vorwählen, Nachricht, Recall)? Fast ohne Text (Bild, Handschrift) ist das kein Hindernis, vor der
     * Akte fragt Akte::zweifel danach. Steht etwas mehr da, muss der Patient dazu passen – sonst könnte dort ein anderer genannt sein.
     */
    public static function patientSicher(array $d): bool {
        return $d['p_nummer'] !== '' && $d['p_nachname'] !== '' && !in_array($d['p_stand'], ['mehrdeutig', 'unbekannt'], true) && !in_array('patient', Dokumente::unsicher($d), true) && (Akte::zweifel($d) === '' || Wissen::fastLeer($d));
    }

    /** Für welchen Patienten und welches Heim wurde angeboten (verstecktes Feld „fuer“)? Ändert sich eines davon, geht das Fax nicht hinaus; core.js trägt danach auch die alte Nummer nicht wieder ein. */
    private static function heimMarke(string $patient, ?array $heim): string {
        return substr(hash('sha256', $patient . '|' . ($heim ? $heim['rid'] . '|' . $heim['bid'] . '|' . $heim['nummer'] : '')), 0, 16);
    }

    public static function markeDokument(array $d): string { return self::heimMarke(Akte::patientMarke($d), self::heimZumDokument($d)); }

    public static function markeEntwurf(array $f): string { return self::heimMarke((string)$f['patient'], self::heim(Patientenpost::patient($f))); }

    /** @param string $gezeigt Marke der Seite, '' = dort war kein Heim angeboten */
    public static function markePruefen(string $gezeigt, string $jetzt, string $tun = 'Bitte den Empfänger noch einmal prüfen.'): void {
        if ($gezeigt !== '' && $gezeigt !== $jetzt) throw new \InvalidArgumentException('Der Patient oder sein Heim wurde inzwischen geändert. ' . $tun);
    }

    /** Von Hand gewählter Empfänger eines Entwurfs: bleibt, wenn danach der Patient gewechselt wird. */
    public static function empfaengerMerken(int $id, string $name, string $nummer): void {
        $f = self::eins($id);
        $n = self::nummer($nummer);
        if ($f && $f['status'] === 'entwurf' && $f['weg'] === 'fax' && $n !== '') self::setzen($id, ['name' => self::zeile($name, 80), 'nummer' => $n]);
    }

    /** Neuen Empfänger („Empfänger merken“) ins Verzeichnis der Praxis geben; was dort schon steht, bleibt, wie es ist. */
    public static function merken(string $name, string $nummer): void {
        $name = self::zeile($name, 80);
        $n = self::nummer($nummer);
        if ($name === '' || $n === '' || self::zurFaxnummer($nummer)) return;
        // Steht die Nummer noch als früherer, im Verzeichnis entfallener Eintrag da (−1), gilt jetzt der ausdrückliche Wunsch.
        Speicher::pdo()->prepare('INSERT INTO fax_melden (nummer, name) VALUES (?, ?) ON CONFLICT (nummer) DO UPDATE SET name = excluded.name, gemeldet = 0 WHERE gemeldet < 0')->execute([$n, $name]);
        self::buchMelden();
    }

    /**
     * Wartende Empfänger (früheres Fax-Telefonbuch, „Empfänger merken“) ans Verzeichnis melden; die Basis legt nur an, was sie noch nicht kennt. Eine Zeile
     * verschwindet erst, wenn das Verzeichnis die Faxnummer hat – bis dahin stündlich neu, damit nichts verloren geht. Liefert die Zahl der Meldungen.
     */
    public static function buchMelden(int $max = 200): int {
        $pdo = Speicher::pdo();
        // Früher Übergebenes, das im Verzeichnis steht, ist erledigt: Wird es dort später gelöscht, taucht es nicht wieder als „entfallen“ auf.
        $alt = $pdo->query('SELECT nummer FROM fax_melden WHERE gemeldet < 0')->fetchAll();
        if ($alt && self::zentralWege() !== null) foreach (array_keys(self::bekannt($alt)) as $nr) $pdo->prepare('DELETE FROM fax_melden WHERE nummer = ?')->execute([(string)$nr]);
        $offen = $pdo->query('SELECT * FROM fax_melden WHERE gemeldet >= 0 ORDER BY nummer LIMIT ' . max(1, min(1000, $max)))->fetchAll();
        if (!$offen) return 0;
        $da = self::bekannt($offen);
        $n = 0;
        foreach ($offen as $c) {
            if (isset($da[$c['nummer']])) { $pdo->prepare('DELETE FROM fax_melden WHERE nummer = ?')->execute([$c['nummer']]); continue; }
            if ((int)$c['gemeldet'] > time() - 3600) continue;
            try {
                $ok = \PraxisherzPatienten::melden(['fest' => ['name' => (string)$c['name'], 'symbol' => (string)$c['symbol'], 'notiz' => (string)$c['notiz'],
                    'fax' => self::anzeige((string)$c['nummer']), 'telefon' => self::anzeige((string)$c['telefon'])]]);
            } catch (\Throwable) {
                $ok = false;
            }
            if (!$ok) break;                      // Ordner fehlt oder voll: beim nächsten Lauf weiter
            $pdo->prepare('UPDATE fax_melden SET gemeldet = ? WHERE nummer = ?')->execute([time(), $c['nummer']]);
            $n++;
        }
        return $n;
    }

    /** Namen der Empfänger, die noch nicht im Verzeichnis angekommen sind. @return list<string> */
    public static function wartend(): array { return Speicher::pdo()->query('SELECT name FROM fax_melden WHERE gemeldet >= 0 ORDER BY name COLLATE NOCASE')->fetchAll(\PDO::FETCH_COLUMN); }

    /** Welche dieser Zeilen aus fax_melden kennt das Verzeichnis? Es vergleicht Nummern mit der Ortsvorwahl der Praxis („9876543“ = „030 9876543“). @return array<string,true> */
    private static function bekannt(array $zeilen): array {
        $da = array_column(self::kontakte(), 'id', 'nummer');
        $buch = self::$wege ? null : \PraxisherzPatienten::verzeichnis();
        $o = [];
        foreach ($zeilen as $c) if (isset($da[$c['nummer']]) || ($buch && $buch::festZurNummer(self::anzeige((string)$c['nummer'])))) $o[$c['nummer']] = true;
        return $o;
    }

    /**
     * Einträge des früheren Fax-Telefonbuchs, die schon einmal ans Verzeichnis gingen, dort aber fehlen (gelöscht oder mit anderer Nummer). Sie kommen nie
     * von selbst zurück; im Reiter „Verzeichnis“ entscheidet eine Person (entfallenSetzen). @return list<array{nummer:string,name:string,notiz:string}>
     */
    public static function entfallen(): array {
        $z = Speicher::pdo()->query('SELECT nummer, name, notiz FROM fax_melden WHERE gemeldet < 0 ORDER BY name COLLATE NOCASE')->fetchAll();
        if (!$z || self::zentralWege() === null) return [];
        $da = self::bekannt($z);
        return array_values(array_filter($z, fn($c) => !isset($da[$c['nummer']])));
    }

    /** Früheren Eintrag doch ins Verzeichnis geben oder endgültig vergessen. */
    public static function entfallenSetzen(string $nummer, bool $behalten): void {
        Speicher::pdo()->prepare($behalten ? 'UPDATE fax_melden SET gemeldet = 0 WHERE nummer = ? AND gemeldet < 0' : 'DELETE FROM fax_melden WHERE nummer = ? AND gemeldet < 0')->execute([$nummer]);
        if ($behalten) self::buchMelden();
    }

    /** Kleine Symbole für Empfänger (Namen aus der Symboltabelle der Basis); '' = keins. */
    public const SYMBOLE = ['' => 'Ohne', 'arztpraxis' => 'Arztpraxis', 'krankenhaus' => 'Krankenhaus', 'apotheke' => 'Apotheke', 'pflegeheim' => 'Altenpflegeheim', 'labor' => 'Labor',
        'pflegedienst' => 'Pflegedienst', 'sanitaetshaus' => 'Sanitätshaus', 'physiotherapie' => 'Physiotherapie', 'person' => 'Person'];

    /** Die zuletzt angefaxten Empfänger (jede Nummer einmal). */
    public static function zuletzt(int $max = 6): array {
        return Speicher::pdo()->query("SELECT name, nummer, MAX(auftrag_zeit) z FROM faxe WHERE nummer != '' AND auftrag_zeit > 0 GROUP BY nummer ORDER BY z DESC LIMIT " . max(1, min(20, $max)))->fetchAll();
    }

    // ---- Faxe ----------------------------------------------------------------------------------------------------
    public static function eins(int $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM faxe WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    public static function pfad(array $f): string { return Speicher::ordner('ausgang') . '/' . $f['datei']; }
    public static function berichtPfad(array $f): string { return Speicher::ordner('ausgang') . '/' . substr((string)$f['datei'], 0, -4) . '-bericht.pdf'; }

    /** Datei ersetzen, nie hineinschreiben: Andere Einträge können auf denselben Inhalt verweisen (Rundfax, Speicher::verweisen). */
    private static function ersetzen(string $pfad, string $inhalt): void {
        if (file_put_contents($pfad . '.neu', $inhalt) !== strlen($inhalt)) { @unlink($pfad . '.neu'); throw new \RuntimeException('Dokument ließ sich nicht speichern (Speicherplatz?).'); }
        chmod($pfad . '.neu', 0600);
        rename($pfad . '.neu', $pfad);
    }

    /**
     * Bericht der Telefonanlage übernehmen (Berichtsseite + gefaxtes Dokument). Liegt das Dokument vollständig daneben, bleibt nur die Berichtsseite; bericht()
     * setzt beides wieder zusammen. Im Zweifel (Seitenzahl passt nicht) bleibt der ganze Bericht.
     */
    private static function berichtMerken(array $f, string $pdf): void {
        $ziel = self::berichtPfad($f);
        if (is_file(self::pfad($f)) && ($n = Verarbeitung::seitenZahl(self::pfad($f))) > 0 && Verarbeitung::seitenZahl($pdf) === $n + 1 && Verarbeitung::ersteSeite($pdf, $ziel)) return;
        @copy($pdf, $ziel);
        @chmod($ziel, 0600);
    }

    /** Sende- oder Fehlerbericht zum Öffnen und Drucken: Berichtsseite und dahinter das gefaxte Dokument. null = kein Bericht. */
    public static function bericht(array $f): ?string {
        $b = self::berichtPfad($f);
        if (!is_file($b)) return null;
        if (is_file(self::pfad($f)) && Verarbeitung::seitenZahl($b) === 1) try { return Verarbeitung::zusammen([$b, self::pfad($f)]); }
        catch (\RuntimeException) { error_log('dokumente: Faxbericht ' . (int)$f['id'] . ' ließ sich nicht mit dem Dokument zusammensetzen.'); }
        return (string)file_get_contents($b);
    }

    private static function setzen(int $id, array $felder): void {
        $felder['geaendert'] = time();
        Speicher::pdo()->prepare('UPDATE faxe SET ' . implode(', ', array_map(fn($f) => "$f = ?", array_keys($felder))) . ' WHERE id = ?')->execute([...array_values($felder), $id]);
    }

    private static function vermerken(array $f, string $wer, string $text): string {
        $v = json_decode((string)$f['verlauf'], true);
        $v = is_array($v) ? $v : [];
        $v[] = ['z' => time(), 'w' => mb_substr($wer, 0, 80), 't' => mb_substr($text, 0, 200)];
        return (string)json_encode(array_slice($v, -40), JSON_UNESCAPED_UNICODE);
    }

    public static function verlauf(array $f): array { $v = json_decode((string)$f['verlauf'], true); return is_array($v) ? $v : []; }
    public static function versuche(array $f): array { $v = json_decode((string)$f['versuche'], true); return is_array($v) ? array_values(array_filter($v, 'is_array')) : []; }

    /** Neuer Entwurf aus einer PDF. $empf: vorbelegter Empfänger (Faxdrucker mit fester Nummer), $sofort: der Dienst sendet ihn von selbst. */
    public static function entwurf(string $pdf, string $quelle, string $titel, string $wer = '', array $empf = [], bool $sofort = false, string $herkunft = '', string $weg = 'fax', array $patient = []): int {
        if (!in_array($weg, ['fax', 'mail'], true)) throw new \InvalidArgumentException('Unbekannter Weg.');
        if (!isset(self::QUELLEN[$quelle])) throw new \InvalidArgumentException('Unbekannte Quelle.');
        if (!str_starts_with($pdf, '%PDF-') || strlen($pdf) > Dokumente::MAX_PDF) throw new \InvalidArgumentException('Keine PDF-Datei oder zu groß (höchstens 30 MB).');
        $name = date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.pdf';
        $ziel = Speicher::ordner('ausgang') . '/' . $name;
        if (file_put_contents($ziel . '.neu', $pdf) !== strlen($pdf)) { @unlink($ziel . '.neu'); throw new \RuntimeException('Dokument ließ sich nicht speichern (Speicherplatz?).'); }
        chmod($ziel . '.neu', 0600);
        rename($ziel . '.neu', $ziel);
        $seiten = Verarbeitung::seitenZahl($ziel);
        if ($seiten < 1) { @unlink($ziel); throw new \InvalidArgumentException('Das Dokument hat keine lesbare Seite.'); }
        $titel = self::zeile(preg_replace('/\.(pdf|ps|png|jpe?g)$/i', '', $titel), 100);
        $n = self::nummer((string)($empf['nummer'] ?? ''));
        $pdo = Speicher::pdo();
        if ($weg === 'mail') $n = '';
        $pdo->prepare('INSERT INTO faxe (status, datei, titel, seiten, groesse, quelle, herkunft, erstellt, von, name, nummer, sofort, geaendert, weg) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute(['entwurf', $name, $titel !== '' ? $titel : 'Dokument', $seiten, strlen($pdf), $quelle, self::zeile($herkunft, 60), time(), mb_substr($wer, 0, 80),
                $n !== '' ? self::zeile($empf['name'] ?? '', 80) : '', $n, $sofort && $n !== '' ? 1 : 0, time(), $weg]);
        $id = (int)$pdo->lastInsertId();
        if ($patient) Patientenpost::patientSetzen($id, $patient, $wer);
        return $id;
    }

    /** Bereich: offen (Entwürfe, unterwegs, Fehler), gesendet (gesendet und abgebrochen). */
    public static function liste(string $bereich, string $suche = '', int $max = 300): array {
        $wo = $bereich === 'gesendet' ? "status IN ('gesendet','abgebrochen')" : "status IN ('entwurf','wartet','fehler')";
        $w = [];
        foreach (array_slice(preg_split('/\s+/u', trim($suche), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $wort) {
            $wo .= " AND (titel || ' ' || name || ' ' || nummer) LIKE ? ESCAPE '\\'";
            $w[] = '%' . addcslashes(mb_substr($wort, 0, 60), '%_\\') . '%';
        }
        $ordnung = $bereich === 'gesendet' ? 'fertig DESC' : "CASE status WHEN 'fehler' THEN 0 WHEN 'wartet' THEN 1 ELSE 2 END, erstellt DESC";
        $s = Speicher::pdo()->prepare("SELECT * FROM faxe WHERE $wo ORDER BY $ordnung, id DESC LIMIT " . max(1, min(1000, $max)));
        $s->execute($w);
        return $s->fetchAll();
    }

    public static function zahlen(): array {
        $z = ['entwurf' => 0, 'wartet' => 0, 'fehler' => 0, 'gesendet' => 0, 'abgebrochen' => 0];
        foreach (Speicher::pdo()->query('SELECT status, COUNT(*) n FROM faxe GROUP BY status') as $r) if (isset($z[$r['status']])) $z[$r['status']] = (int)$r['n'];
        $s = Speicher::pdo()->prepare("SELECT COUNT(*) FROM faxe WHERE status = 'entwurf' AND erstellt < ? AND geaendert < ? AND mail NOT LIKE '%\"danach\":{%'");      // wartet auf die Einwilligung des Patienten: nicht vergessen
        $s->execute([time() - self::ENTWURF_ALT, time() - self::ENTWURF_ALT]);
        $z['vergessen'] = (int)$s->fetchColumn();
        $z['liegen'] = (int)Speicher::pdo()->query("SELECT COUNT(*) FROM faxe WHERE status = 'entwurf' AND weg = 'mail' AND mail LIKE '%\"danach_fehler\":\"_%'")->fetchColumn();
        return $z + ['offen' => $z['entwurf'] + $z['wartet'] + $z['fehler'], 'fertig' => $z['gesendet'] + $z['abgebrochen'], 'buch' => count(self::kontakte())];
    }

    public static function stand(): string {
        $r = Speicher::pdo()->query('SELECT COUNT(*) n, COALESCE(MAX(geaendert), 0) g FROM faxe')->fetch();
        return $r['n'] . '-' . $r['g'];
    }

    // ---- Senden --------------------------------------------------------------------------------------------------
    private static function jsonSchreiben(string $pfad, array $d): void {
        $neu = dirname($pfad) . '/.' . basename($pfad) . '.' . bin2hex(random_bytes(4));
        if (file_put_contents($neu, (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n") === false) throw new \RuntimeException('Auftrag ließ sich nicht schreiben.');
        chmod($neu, 0660);
        rename($neu, $pfad);
    }

    private static function axOrdner(string $sub): string {
        $d = self::$austausch . '/' . $sub;
        if (!is_dir($d)) { @mkdir($d, 0770, true); @chmod($d, 0770); }
        return $d;
    }

    /** Einen Auftrag für die Telefonanlage anlegen (erst vollständig in staging/, dann in die Warteschlange). */
    private static function auftrag(array $f, string $login, string $job): void {
        if (!self::bereit()) throw new \RuntimeException(self::OHNE_TELEFON);
        $pdf = self::pfad($f);
        if (!is_file($pdf)) throw new \InvalidArgumentException('Das Dokument dieses Faxes gibt es nicht mehr.');
        $bau = self::axOrdner('staging') . '/' . $job;
        self::axOrdner('queue');
        if (!mkdir($bau, 0770)) throw new \RuntimeException('Auftrag ließ sich nicht anlegen.');
        chmod($bau, 0770);
        try {
            if (!Verarbeitung::flach($pdf, $bau . '/doc.pdf') && !copy($pdf, $bau . '/doc.pdf')) throw new \RuntimeException('Dokument ließ sich nicht übergeben.');
            chmod($bau . '/doc.pdf', 0660);
            self::jsonSchreiben($bau . '/job.json', ['job_id' => $job, 'created_at' => date('c'), 'status' => 'queued',
                'source' => ['src' => 'dokumente', 'filename_original' => 'fax-' . (int)$f['id'] . '.pdf'],
                'recipient' => ['name' => (string)$f['name'], 'number' => (string)$f['nummer']], 'options' => ['ecm' => true, 'resolution' => 'fine'], 'praxisherz' => ['benutzer' => $login]]);
            if (!rename($bau, self::$austausch . '/queue/' . $job)) throw new \RuntimeException('Auftrag ließ sich nicht in die Warteschlange legen.');
        } catch (\Throwable $e) {
            foreach (glob($bau . '/{,.}*', GLOB_BRACE) ?: [] as $x) if (is_file($x)) @unlink($x);
            @rmdir($bau);
            throw $e;
        }
    }

    /**
     * Fax an die Telefonanlage geben. Zuerst nimmt sich dieser Aufruf das Fax (bedingtes UPDATE, mit der Auftragsnummer), erst dann kommt der Auftrag in die
     * Warteschlange: Zwei gleichzeitige Aufrufe ergeben so nie zwei Aufträge, und ein liegender Auftrag gehört immer zu einem Fax. Scheitert die Übergabe,
     * gilt wieder der Stand davor; bricht der Vorgang dazwischen ab, meldet der Abgleich das Fax nach VERLOREN_NACH als nicht gesendet.
     */
    private static function losschicken(array $f, array $wer, string $vermerk): void {
        $id = (int)$f['id'];
        $job = 'JOB-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 6);
        $neu = ['status' => 'wartet', 'job' => $job, 'auftrag_zeit' => time(), 'stand' => 'queued', 'naechster' => 0, 'versuche' => '', 'grund' => '', 'fertig' => 0, 'gesendet_seiten' => 0,
            'sofort' => 0, 'von' => mb_substr((string)$wer['name'], 0, 80), 'verlauf' => self::vermerken($f, (string)$wer['name'], $vermerk), 'geaendert' => time(), 'gemeldet' => 1];
        $satz = 'UPDATE faxe SET ' . implode(', ', array_map(fn($x) => "$x = ?", array_keys($neu))) . ' WHERE id = ? AND status = ? AND job = ?';
        $s = Speicher::pdo()->prepare($satz);
        $s->execute([...array_values($neu), $id, (string)$f['status'], (string)$f['job']]);
        if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Dieses Fax ist schon unterwegs. Bitte das Ergebnis abwarten.');
        try {
            self::auftrag($f, (string)$wer['login'], $job);
        } catch (\Throwable $e) {
            Speicher::pdo()->prepare($satz)->execute([...array_map(fn($x) => $f[$x], array_keys($neu)), $id, 'wartet', $job]);
            throw $e;
        }
        // Ab hier ist das Fax unterwegs: Nichts darf den Vorgang mehr als gescheitert erscheinen lassen (die Marke holt der Abgleich nach)
        @unlink(self::berichtPfad($f));
        try { self::dokumentStand((int)$f['dokument']); } catch (\PDOException) { /* kommt mit dem Abgleich */ }
    }

    /** Senden zu einem Dokument: immer nur einer auf einmal (zwei Personen, zwei Tabs). */
    public static function nacheinander(callable $was): mixed {
        $sperre = fopen(Speicher::$data . '/.dokfax.lock', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX)) throw new \RuntimeException('Gerade nicht möglich. Bitte noch einmal versuchen.');
        try { return $was(); } finally { flock($sperre, LOCK_UN); fclose($sperre); }
    }

    /** Mehrere PDFs hintereinander zu einem (Ghostscript). */
    private static function zusammen(array $pfade): string {
        $ziel = Speicher::ordner('arbeit') . '/fax-' . bin2hex(random_bytes(6)) . '.pdf';
        [$c] = Verarbeitung::programm(['/usr/bin/gs', '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pdfwrite', '-o', $ziel, ...$pfade]);
        $pdf = $c === 0 && is_file($ziel) ? (string)file_get_contents($ziel) : '';
        @unlink($ziel);
        if (!str_starts_with($pdf, '%PDF-')) throw new \RuntimeException('Die Dokumente ließen sich nicht zusammenfügen.');
        return $pdf;
    }

    /**
     * Entwurf senden: an bis zu fünf Empfänger (je Empfänger ein eigenes Fax in der Liste), auf Wunsch mit weiteren Entwürfen als Anhang
     * (werden hinten angefügt und verschwinden als eigene Entwürfe). Liefert die Anzahl der Faxe.
     * @param array{login:string,name:string} $wer
     */
    public static function senden(int $id, array $empfaenger, array $anhaenge, array $wer, bool $merken = false): int {
        $f = self::eins($id) ?? throw new \InvalidArgumentException('Fax nicht gefunden.');
        if ($f['status'] !== 'entwurf') throw new \InvalidArgumentException('Dieses Fax ist schon unterwegs oder gesendet.');
        if ($f['weg'] !== 'fax') throw new \InvalidArgumentException('Dieser Entwurf geht per E-Mail an den Patienten.');
        if (!self::bereit()) throw new \RuntimeException(self::OHNE_TELEFON);
        $empf = self::empfaenger($empfaenger);
        $dazu = [];
        foreach (array_slice(array_unique(array_map('intval', $anhaenge)), 0, self::MAX_ANHAENGE) as $a) {
            $x = $a !== $id ? self::eins($a) : null;
            if ($x && $x['status'] === 'entwurf' && is_file(self::pfad($x))) $dazu[] = $x;
        }
        if ($dazu) {
            $pdf = self::zusammen([self::pfad($f), ...array_map(self::pfad(...), $dazu)]);
            if (strlen($pdf) > Dokumente::MAX_PDF) throw new \InvalidArgumentException('Zusammen sind die Dokumente zu groß (höchstens 30 MB).');
            // Ein Bericht vom früheren Versuch zeigt, was damals gefaxt wurde: erst zusammensetzen, dann das Dokument ersetzen
            $bisher = self::bericht($f);
            if ($bisher !== null) self::ersetzen(self::berichtPfad($f), $bisher);
            self::ersetzen(self::pfad($f), $pdf);
            Verarbeitung::vorschauWeg('f' . $id);
            foreach ($dazu as $x) self::entfernen($x);
            $f['seiten'] = Verarbeitung::seitenZahl(self::pfad($f));
            self::setzen($id, ['seiten' => $f['seiten'], 'groesse' => strlen($pdf)]);
        }
        $pdo = Speicher::pdo();
        foreach ($empf as $i => $e) {
            $ziel = $f;
            if ($i > 0) {   // weitere Empfänger: eigene Zeile und eigener Dateiname, aber nur einmal Platz
                $name = date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.pdf';
                if (!Speicher::verweisen(self::pfad($f), Speicher::ordner('ausgang') . '/' . $name)) throw new \RuntimeException('Dokument ließ sich nicht speichern (Speicherplatz?).');
                $pdo->prepare('INSERT INTO faxe (status, datei, titel, seiten, groesse, quelle, herkunft, erstellt, von, geaendert, dokument) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute(['entwurf', $name, $f['titel'], $f['seiten'], (int)filesize(self::pfad($f)), $f['quelle'], $f['herkunft'], $f['erstellt'], $f['von'], time(), (int)$f['dokument']]);
                $ziel = self::eins((int)$pdo->lastInsertId());
            }
            $ziel['name'] = $e['name']; $ziel['nummer'] = $e['nummer'];
            self::setzen((int)$ziel['id'], ['name' => $e['name'], 'nummer' => $e['nummer']]);
            self::losschicken($ziel, $wer, 'Gesendet an ' . $e['name']);
            if ($merken && $e['name'] !== self::anzeige($e['nummer'])) self::merken($e['name'], self::anzeige($e['nummer']));
        }
        return count($empf);
    }

    // ---- Fax zu einem Dokument des Posteingangs (Entscheidungen des Nutzers 21.12.2026) ----------------------------
    /** Kennung eines geöffneten Formulars: Mit ihr sendet ein Doppelklick nie zweimal. */
    public static function neuerSchluessel(): string { return bin2hex(random_bytes(16)); }

    public static function zumSchluessel(string $schluessel): ?array {
        if ($schluessel === '') return null;
        $s = Speicher::pdo()->prepare('SELECT * FROM faxe WHERE schluessel = ?');
        $s->execute([$schluessel]);
        return $s->fetch() ?: null;
    }

    /** Faxe zu einem Dokument, neueste zuerst. */
    public static function zumDokument(int $dok): array {
        if ($dok <= 0) return [];
        $s = Speicher::pdo()->prepare('SELECT * FROM faxe WHERE dokument = ? ORDER BY id DESC');
        $s->execute([$dok]);
        return $s->fetchAll();
    }

    /**
     * Eine PDF sofort zu einem Dokument faxen (Antwort oder Weiterleiten), an genau einen Empfänger. $o: titel, erledigt (nach der Übertragung),
     * antwort (Text und Lage, nur bei einer Antwort), akte ('' | text | fax | beides), platz (PC für GDT). Liefert die Nummer des Faxes; derselbe
     * $schluessel liefert das schon begonnene Fax. Scheitert die Übergabe an die Telefonanlage, bleibt kein Eintrag zurück.
     * @param array{login:string,name:string} $wer
     */
    public static function dokumentSenden(int $dok, string $pdf, array $empfaenger, array $wer, string $schluessel, array $o = []): int {
        if (!preg_match('/^[0-9a-f]{32}$/D', $schluessel)) throw new \InvalidArgumentException('Bitte die Seite neu laden und noch einmal senden.');
        return self::nacheinander(fn(): int => self::dokumentSendenAllein($dok, $pdf, $empfaenger, $wer, $schluessel, $o));
    }

    private static function dokumentSendenAllein(int $dok, string $pdf, array $empfaenger, array $wer, string $schluessel, array $o): int {
        if (($da = self::zumSchluessel($schluessel)) !== null) {
            if ($da['status'] !== 'entwurf') return (int)$da['id'];
            self::entfernen($da);                      // beim ersten Mal vor der Übergabe abgebrochen: noch nichts gesendet, neu anfangen
        }
        if (!self::bereit()) throw new \RuntimeException(self::OHNE_TELEFON);
        $e = self::empfaenger([$empfaenger])[0];
        self::nameZurNummer($dok, $e);
        $antwort = (array)($o['antwort'] ?? []);
        if ($antwort) foreach (self::zumDokument($dok) as $x) if ($x['status'] === 'wartet' && $x['antwort'] !== '') throw new \InvalidArgumentException('Eine Antwort auf dieses Fax ist schon unterwegs. Bitte das Ergebnis abwarten.');
        $id = self::entwurf($pdf, 'dokument', (string)($o['titel'] ?? ''), $wer['name'], $e);
        $akte = in_array($o['akte'] ?? '', ['text', 'fax', 'beides'], true) ? (string)$o['akte'] : '';
        try {
            self::setzen($id, ['dokument' => $dok, 'schluessel' => $schluessel, 'danach' => empty($o['erledigt']) ? '' : 'erledigt', 'antwort' => $antwort ? (string)json_encode($antwort, JSON_UNESCAPED_UNICODE) : '',
                'akte' => $akte, 'akte_stand' => $akte !== '' ? 'wartet' : '', 'akte_platz' => empty($o['platz']) ? '' : (string)json_encode($o['platz'], JSON_UNESCAPED_UNICODE)]);
            self::losschicken((array)self::eins($id), $wer, 'Gesendet an ' . $e['name']);
        } catch (\Throwable $x) {
            self::entfernen((array)self::eins($id));
            throw $x;
        }
        Dokumente::vermerken($dok, $wer['name'], $antwort ? 'Antwort per Fax gesendet an ' . $e['name'] : 'Gefaxt an ' . $e['name']);
        // Ein früherer Fehlversuch ist damit ersetzt (sonst bliebe das Dokument rot)
        foreach (self::zumDokument($dok) as $x) if ((int)$x['id'] !== $id && in_array($x['status'], ['fehler', 'abgebrochen'], true) && ($antwort ? $x['antwort'] !== '' : $x['antwort'] === '' && $x['nummer'] === $e['nummer'])) self::entfernen($x);
        return $id;
    }

    /**
     * Name und Nummer müssen zusammenpassen: Steht der Name mit einer anderen Faxnummer im Verzeichnis, wurde vermutlich nur der Name geändert – das Fax ginge an
     * den bisherigen Empfänger, im Verlauf und in der Akte stünde ein anderer. Der unveränderte Absender des Dokuments gilt immer.
     */
    private static function nameZurNummer(int $dok, array $e): void {
        $d = Dokumente::eins($dok);
        if ($d) { $a = Antwort::absender($d); if ($a['nummer'] === $e['nummer'] && $a['name'] === $e['name']) return; }
        $andere = '';
        foreach (self::kontakte() as $c) if (mb_strtolower((string)$c['name']) === mb_strtolower($e['name'])) {
            if ((string)$c['nummer'] === $e['nummer']) return;
            $andere = (string)$c['nummer'];
        }
        if ($andere !== '') throw new \InvalidArgumentException('„' . $e['name'] . '“ hat im Verzeichnis eine andere Faxnummer (' . self::anzeige($andere) . '). Bitte den Empfänger aus der Liste wählen oder Name und Nummer prüfen.');
    }

    /** Stand aller Faxe eines Dokuments an ihm vermerken: Fehler vor unterwegs vor gesendet (Marke in der Liste). */
    public static function dokumentStand(int $dok): void {
        if ($dok <= 0) return;
        $d = Dokumente::eins($dok);
        if (!$d) return;
        $da = array_column(self::zumDokument($dok), 'status');
        $stand = '';
        foreach (['fehler', 'wartet', 'gesendet'] as $s) if (in_array($s, $da, true)) { $stand = $s; break; }
        if ($stand !== $d['fax_stand']) Dokumente::setzen($dok, ['fax_stand' => $stand]);
    }

    /**
     * Nach dem Bericht der Telefonanlage: Ergebnis am Dokument vermerken; angekommen = Akte und „erledigt“, sonst bleibt bzw. kommt es offen. Alles zusammen oder
     * gar nicht (Spalte gemeldet); bricht der Vorgang ab, holt der nächste Abgleich es nach.
     */
    private static function ergebnis(int $id): void {
        $f = self::eins($id);
        $dok = (int)($f['dokument'] ?? 0);
        $d = $dok > 0 ? Dokumente::eins($dok) : null;
        if (!$f) return;
        if (!$d) { self::setzen($id, ['gemeldet' => 1]); return; }
        if ((int)$f['gemeldet'] === 0) {
            $pdo = Speicher::pdo();
            $pdo->beginTransaction();
            try { $weiter = self::ergebnisVermerken($f, $d); self::setzen($id, ['gemeldet' => $weiter ? 2 : 1]); $pdo->commit(); } catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
            if (!$weiter) return;
        } elseif ((int)$f['gemeldet'] !== 2) return;
        try { self::abschliessen($id); } finally { self::setzen($id, ['gemeldet' => 1]); }
    }

    /** Liefert, ob das Dokument jetzt noch „danach erledigt“ werden kann. */
    private static function ergebnisVermerken(array $f, array $d): bool {
        $id = (int)$f['id'];
        $dok = (int)$d['id'];
        self::dokumentStand($dok);
        $was = ($f['antwort'] !== '' ? 'Antwort per Fax' : 'Fax') . ' an ' . $f['name'];
        if ($f['status'] !== 'gesendet') {
            Dokumente::vermerken($dok, '', $was . ($f['status'] === 'abgebrochen' ? ' abgebrochen' : ' nicht angekommen: ' . (self::GRUND[$f['grund']] ?? 'unbekannter Fehler')));
            if ($f['status'] === 'fehler' && $d['status'] === 'erledigt') Dokumente::oeffnen($dok, '');
            return false;
        }
        Dokumente::vermerken($dok, '', $was . ' angekommen');
        if ($f['akte'] !== '' && $f['akte_stand'] === 'wartet') {
            Speicher::pdo()->prepare("UPDATE faxe SET akte_stand = 'offen', akte_zeit = ?, geaendert = ? WHERE id = ? AND akte_stand = 'wartet'")->execute([time(), time(), $id]);
            return false;
        }
        return $f['akte'] === '' || in_array($f['akte_stand'], ['fertig', 'ohne'], true);
    }

    /** Gehört die angekommene Antwort noch in die Akte ihres Dokuments? Dann bleibt das Fax liegen. */
    public static function akteOffen(array $f): bool {
        return $f['status'] === 'gesendet' && in_array($f['akte_stand'], ['wartet', 'offen', 'laeuft', 'hand'], true) && Dokumente::eins((int)$f['dokument']) !== null;
    }

    /** Warum bliebe ein Dokument nach dem Faxen trotz „danach erledigt“ offen? '' = es würde erledigt. */
    public static function bleibtOffen(array $d): string {
        if (Dokumente::dringendOffen($d)) return 'es ist dringend und noch nicht ärztlich gesehen';
        if (Frist::laeuft($d)) return 'es hat eine Frist und ist noch nicht als beantwortet vermerkt';
        return Dokumente::aufgabeOffen((int)$d['id']) ? 'eine Aufgabe ist noch offen' : '';
    }

    /** Felder zur Ablage der Antwort in der Akte setzen (Akte::antwortAblegen). */
    public static function akteSetzen(int $id, array $felder): void { self::setzen($id, $felder); }

    /**
     * „Danach erledigt“: nur, wenn nichts mehr offen ist (kein weiteres Fax unterwegs oder gescheitert, keine offene Aufgabe, nichts Dringendes, das noch niemand
     * ärztlich gesehen hat – das entscheidet nur der Knopf „Erledigt“ mit Rückfrage). Bleibt es offen, steht der Grund im Verlauf.
     */
    public static function abschliessen(int $id): void {
        $f = self::eins($id);
        $dok = (int)($f['dokument'] ?? 0);
        $d = $dok > 0 ? Dokumente::eins($dok) : null;
        if (!$f || $f['danach'] !== 'erledigt' || !$d || !in_array($d['status'], ['offen', 'vidiert'], true)) return;
        $grund = self::bleibtOffen($d);
        foreach (self::zumDokument($dok) as $x) if ($grund === '' && ((int)$x['id'] !== $id && in_array($x['status'], ['wartet', 'fehler'], true) || self::akteOffen($x))) $grund = $x['status'] === 'gesendet' ? 'eine Antwort gehört noch in die Akte' : 'ein weiteres Fax ist nicht angekommen oder noch unterwegs';
        if ($grund !== '') { Dokumente::vermerken($dok, '', 'Bleibt offen: ' . $grund); return; }
        if ((int)$d['mail_ordner'] > 0) Mailarchiv::verschieben($dok, 'erledigt', (string)$f['von']); else Dokumente::erledigen($dok, (string)$f['von']);
    }

    /** Ein fertiges Fax (gesendet, fehlgeschlagen, abgebrochen) noch einmal an denselben Empfänger senden. */
    public static function erneut(int $id, array $wer): void {
        $f = self::eins($id) ?? throw new \InvalidArgumentException('Fax nicht gefunden.');
        if (!in_array($f['status'], ['fehler', 'abgebrochen', 'gesendet'], true) || $f['weg'] !== 'fax') throw new \InvalidArgumentException('Dieses Fax lässt sich gerade nicht erneut senden.');
        if (($grund = self::gesperrt((string)$f['nummer'])) !== '') throw new \InvalidArgumentException($grund);
        if (self::akteOffen($f)) throw new \InvalidArgumentException('Die angekommene Antwort gehört noch in die Akte. Bitte zuerst am Dokument entscheiden.');
        self::nacheinander(static function () use ($f, $id, $wer): void {
            if ($f['antwort'] !== '') foreach (self::zumDokument((int)$f['dokument']) as $x) if ((int)$x['id'] !== $id && $x['status'] === 'wartet' && $x['antwort'] !== '') throw new \InvalidArgumentException('Eine Antwort auf dieses Fax ist schon unterwegs. Bitte das Ergebnis abwarten.');
            self::losschicken($f, $wer, 'Erneut gesendet');
        });
    }

    /** Fehlgeschlagenes oder abgebrochenes Fax wieder zum Entwurf machen (anderer Empfänger, andere Nummer). */
    public static function alsEntwurf(int $id, string $wer): void {
        $f = self::eins($id) ?? throw new \InvalidArgumentException('Fax nicht gefunden.');
        if (!in_array($f['status'], ['fehler', 'abgebrochen'], true) || !is_file(self::pfad($f)) || $f['weg'] !== 'fax') throw new \InvalidArgumentException('Dieses Fax lässt sich nicht mehr ändern.');
        self::setzen($id, ['status' => 'entwurf', 'job' => '', 'stand' => '', 'verlauf' => self::vermerken($f, $wer, 'Zurück zu den Entwürfen')]);
        self::dokumentStand((int)$f['dokument']);
    }

    private static function jobDatei(string $job): string {
        foreach (['processing', 'queue'] as $o) if (is_file($p = self::$austausch . "/$o/$job/job.json")) return $p;
        return '';
    }

    /** Laufendes Fax abbrechen: Bitte in den Auftrag schreiben; der Fax-Dienst legt auf und meldet „abgebrochen“. */
    public static function abbrechen(int $id, string $wer): void {
        $f = self::eins($id) ?? throw new \InvalidArgumentException('Fax nicht gefunden.');
        if ($f['status'] !== 'wartet' || !preg_match('/^JOB-[0-9]{8}-[0-9]{6}-[a-z0-9]{6}$/D', (string)$f['job'])) throw new \InvalidArgumentException('Dieses Fax ist nicht unterwegs.');
        $p = self::jobDatei((string)$f['job']);
        $j = $p !== '' ? json_decode((string)@file_get_contents($p), true) : null;
        if (!is_array($j)) throw new \InvalidArgumentException('Das Fax ist gerade fertig geworden.');
        $j['cancel'] = ['requested' => true, 'at' => date('c')];
        self::jsonSchreiben($p, $j);
        self::setzen($id, ['stand' => 'abbruch', 'verlauf' => self::vermerken($f, $wer, 'Abbrechen verlangt')]);
    }

    /** $nurGescheitert: Knopf „Fax verwerfen“ am Dokument. */
    public static function loeschen(int $id, bool $nurGescheitert = false): void {
        $f = self::eins($id) ?? throw new \InvalidArgumentException('Fax nicht gefunden.');
        if ($f['status'] === 'wartet') throw new \InvalidArgumentException($f['weg'] === 'mail' ? 'Die E-Mail wird gerade verschickt. Bitte kurz warten.' : ($f['weg'] === 'kim' ? 'Die KIM-Nachricht wird gerade gesendet. Bitte kurz warten.' : 'Das Fax ist unterwegs. Bitte erst abbrechen.'));
        if ($nurGescheitert && !in_array($f['status'], ['fehler', 'abgebrochen'], true)) throw new \InvalidArgumentException('Dieses Fax ist inzwischen angekommen.');
        if (self::akteOffen($f)) throw new \InvalidArgumentException($f['akte_stand'] === 'hand' ? 'Diese Antwort ist noch nicht in der Akte. Bitte zuerst am Dokument „Antwort in die Akte“ oder „Nicht in die Akte“ wählen.'
            : 'Diese Antwort wird gerade in die Akte geschrieben. Bitte kurz warten.');
        self::entfernen($f);
    }

    private static function entfernen(array $f): void {
        @unlink(self::pfad($f));
        @unlink(self::berichtPfad($f));
        Verarbeitung::vorschauWeg('f' . (int)$f['id']);
        KimAnhang::weg('fax', (int)$f['id']);
        Speicher::pdo()->prepare('DELETE FROM faxe WHERE id = ?')->execute([(int)$f['id']]);
        self::dokumentStand((int)($f['dokument'] ?? 0));
    }

    public static function seitenbild(array $f, int $seite): string {
        if ($seite < 1 || $seite > max(1, (int)$f['seiten'])) throw new \InvalidArgumentException('Seite nicht gefunden.');
        return Verarbeitung::bild(self::pfad($f), $seite, 'f' . (int)$f['id']);
    }

    // ---- Abgleich mit der Telefonanlage --------------------------------------------------------------------------
    private static function versucheAus(array $j): string {
        $v = [];
        foreach (array_slice(is_array($j['versuche'] ?? null) ? $j['versuche'] : [], -12) as $x) {
            if (!is_array($x)) continue;
            $v[] = ['nr' => (int)($x['nr'] ?? 0), 'zeit' => self::zeile($x['zeit'] ?? '', 30), 'grund' => self::zeile($x['grund'] ?? '', 20), 'ecm' => self::zeile($x['ecm'] ?? '', 5), 'rate' => (int)($x['rate'] ?? 0),
                'faxerror' => self::zeile($x['faxerror'] ?? '', 80), 'dialstatus' => self::zeile($x['dialstatus'] ?? '', 20), 'seiten' => (int)($x['seiten'] ?? 0)];
        }
        return $v ? (string)json_encode($v, JSON_UNESCAPED_UNICODE) : '';
    }

    /**
     * Stand aller Faxe, die unterwegs sind, von der Telefonanlage holen: fertige Berichte übernehmen (und dort löschen), sonst Stand und
     * Versuche des laufenden Auftrags. Liefert die Anzahl der fertig gewordenen Faxe.
     */
    public static function abgleichen(?int $jetzt = null): int {
        // Dienst und Seite gleichzeitig: nur einer übernimmt die Berichte (sonst stünde das Ergebnis zweimal am Dokument)
        $sperre = @fopen(Speicher::$data . '/.faxabgleich.lock', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) return 0;
        try {
            $n = self::abgleichenGesperrt($jetzt ?? time());
            Kim::abgleichen($jetzt ?? time());
            self::nachholen();
            return $n;
        } finally { flock($sperre, LOCK_UN); fclose($sperre); }
    }

    /** Ergebnisse ans Dokument schreiben, auch solche, bei denen es beim letzten Mal nicht so weit kam. */
    private static function nachholen(): void {
        foreach (Speicher::pdo()->query("SELECT id FROM faxe WHERE gemeldet != 1 AND status IN ('gesendet','fehler','abgebrochen')")->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            try { self::ergebnis((int)$id); } catch (\Throwable $e) { error_log('dokumente: Ergebnis eines Faxes noch nicht vermerkt: ' . get_class($e)); }
        }
        Akte::markeSetzen();
    }

    private static function abgleichenGesperrt(int $jetzt): int {
        $fertig = 0;
        foreach (Speicher::pdo()->query("SELECT * FROM faxe WHERE status = 'wartet' AND weg = 'fax'")->fetchAll() as $f) {
            $job = (string)$f['job'];
            if (!preg_match('/^JOB-[0-9]{8}-[0-9]{6}-[a-z0-9]{6}$/D', $job)) { self::setzen((int)$f['id'], ['status' => 'fehler', 'grund' => 'VERLOREN', 'fertig' => $jetzt, 'gemeldet' => 0]); continue; }
            $bericht = null;
            foreach (['sendeberichte' => 'OK', 'sendefehler/berichte' => 'FAILED'] as $o => $art) {
                foreach (@glob(self::$austausch . "/$o/*__$job.json") ?: [] as $p) $bericht = [$p, $art, $o];
            }
            if ($bericht) {
                [$p, $art, $o] = $bericht;
                $j = json_decode((string)@file_get_contents($p, false, null, 0, 200_000), true);
                if (!is_array($j) || is_link($p)) continue;
                $r = is_array($j['result'] ?? null) ? $j['result'] : [];
                $grund = self::zeile($r['reason'] ?? ($art === 'OK' ? 'OK' : 'OTHER'), 20);
                $status = $art === 'OK' ? 'gesendet' : ($grund === 'cancelled' ? 'abgebrochen' : 'fehler');
                $pdf = substr($p, 0, -5) . '__' . $art . '.pdf';
                if (is_file($pdf) && !is_link($pdf) && filesize($pdf) <= Dokumente::MAX_PDF + 2_000_000) self::berichtMerken($f, $pdf);
                self::setzen((int)$f['id'], ['status' => $status, 'grund' => $grund, 'fertig' => $jetzt, 'stand' => '', 'naechster' => 0, 'versuche' => self::versucheAus($j), 'gesendet_seiten' => (int)($r['faxpages_sent'] ?? 0),
                    'fehlertext' => self::zeile($r['faxerror'] ?? '', 120), 'gemeldet' => 0]);
                @unlink($pdf); @unlink($p);
                @unlink(self::$austausch . '/' . ($art === 'OK' ? 'sendeberichte/eingang/' : 'sendefehler/eingang/') . substr(basename($p), 0, -5) . '.pdf');
                $fertig++;
                continue;
            }
            $p = self::jobDatei($job);
            $j = $p !== '' ? json_decode((string)@file_get_contents($p, false, null, 0, 200_000), true) : null;
            if (is_array($j)) {
                $stand = $f['stand'] === 'abbruch' ? 'abbruch' : self::zeile($j['status'] ?? 'queued', 12);
                $wann = strtotime((string)(($j['retry'] ?? [])['next_try_at'] ?? '')) ?: 0;
                $versuche = self::versucheAus($j);
                if ($stand !== $f['stand'] || $versuche !== $f['versuche'] || $wann !== (int)$f['naechster']) self::setzen((int)$f['id'], ['stand' => $stand, 'versuche' => $versuche, 'naechster' => $stand === 'retry' ? $wann : 0]);
            } elseif ($jetzt - (int)$f['auftrag_zeit'] > self::VERLOREN_NACH) {
                foreach (glob(self::$austausch . '/staging/' . $job . '/{,.}*', GLOB_BRACE) ?: [] as $x) if (is_file($x)) @unlink($x);      // Übergabe abgebrochen
                @rmdir(self::$austausch . '/staging/' . $job);
                self::setzen((int)$f['id'], ['status' => 'fehler', 'grund' => 'VERLOREN', 'fertig' => $jetzt, 'stand' => '', 'gemeldet' => 0]);
                $fertig++;
            }
        }
        return $fertig;
    }

    // ---- Dienst (jede Minute) ------------------------------------------------------------------------------------
    /** Dateien aus den Ordnern „Fax-Ausgang“ (Weg Fax) und „Patienten-Ausgang“ (Weg E-Mail an Patienten) als Entwürfe übernehmen. */
    public static function ordnerHolen(): int {
        $n = 0;
        foreach (['faxablage' => ['ordner', 'fax'], 'patientenablage' => ['patientordner', 'mail']] as $ordner => [$quelle, $weg]) {
            foreach (glob(Speicher::ordner($ordner) . '/*') ?: [] as $d) {
                $name = basename($d);
                clearstatcache(true, $d);
                if (!is_file($d) || is_link($d) || str_starts_with($name, '.') || time() - (int)@filemtime($d) < 3) continue;
                try {
                    $roh = @file_get_contents($d, false, null, 0, Dokumente::MAX_PDF + 1);
                    if ($roh === false) continue;
                    self::entwurf(Verarbeitung::alsPdf($roh), $quelle, mb_check_encoding($name, 'UTF-8') ? $name : 'Dokument', '', [], false, '', $weg);
                    $n++;
                } catch (\Throwable $e) {
                    error_log('dokumente: Ausgang: eine Datei ließ sich nicht übernehmen: ' . $e->getMessage());
                }
                @unlink($d);
            }
        }
        return $n;
    }

    /** Entwürfe von Faxdruckern mit fester Nummer und „sofort senden“ losschicken. */
    public static function sofortSenden(): int {
        $n = 0;
        if (!self::bereit()) return 0;
        foreach (Speicher::pdo()->query("SELECT * FROM faxe WHERE status = 'entwurf' AND sofort = 1 AND nummer != ''")->fetchAll() as $f) {
            try {
                if (self::gesperrt((string)$f['nummer']) !== '') { self::setzen((int)$f['id'], ['sofort' => 0]); continue; }
                self::losschicken($f, ['login' => '', 'name' => (string)$f['von']], 'Vom Faxdrucker sofort gesendet');
                $n++;
            } catch (\Throwable $e) {
                error_log('dokumente: Fax vom Drucker nicht gesendet: ' . $e->getMessage());
                self::setzen((int)$f['id'], ['sofort' => 0]);
            }
        }
        return $n;
    }

    /** Satz unter einem Entwurf: wie lange er bleibt. */
    public static function entwurfSatz(): string {
        $f = dk_modul()->fristen();
        return $f->wert('entwuerfe') === null ? 'Entwürfe bleiben, bis jemand sie löscht.' : 'Entwürfe verschwinden nach ' . $f->text('entwuerfe', null, true) . '.';
    }

    private const FERTIG_SQL = "status IN ('gesendet','abgebrochen','fehler') AND fertig > 0 AND akte_stand NOT IN ('offen','laeuft','hand')";

    /** Was je Frist liegt, für den Platzbedarf in den Übersichten: [Zeit, Bytes, Anzahl] je Tag. $name = entwuerfe | faxe */
    public static function posten(string $name): iterable {
        $zeit = $name === 'faxe' ? 'fertig' : 'geaendert';
        return Speicher::pdo()->query("SELECT MIN($zeit), SUM(groesse + 1000 + (SELECT COALESCE(SUM(a.groesse), 0) FROM kim_anhaenge a WHERE a.fax = faxe.id)), COUNT(*) FROM faxe WHERE " . ($name === 'faxe' ? self::FERTIG_SQL : "status = 'entwurf'") . " GROUP BY $zeit / 86400", \PDO::FETCH_NUM);
    }

    /** Alte Entwürfe und fertige Faxe nach den Löschfristen der Basis löschen; eine Grenze null heißt: nichts löschen. */
    public static function aufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        $fristen = dk_modul()->fristen();
        $n = 0;
        if (($grenze = $fristen->grenze('entwuerfe', null, $jetzt)) !== null) {
            $s = Speicher::pdo()->prepare("SELECT * FROM faxe WHERE status = 'entwurf' AND geaendert < CAST(? AS INTEGER)");
            $s->execute([$grenze]);
            foreach ($s->fetchAll() as $f) { self::entfernen($f); $n++; }
        }
        // Gibt es das Dokument nicht mehr, ist auch nichts mehr in die Akte zu schreiben: Dann gilt die normale Frist
        Speicher::pdo()->exec("UPDATE faxe SET akte_stand = '', akte_fehler = '' WHERE akte_stand IN ('offen','laeuft','hand') AND NOT EXISTS (SELECT 1 FROM dokumente d WHERE d.id = faxe.dokument)");
        if (($grenze = $fristen->grenze('faxe', Speicher::fristBisher('fax_tage'), $jetzt)) !== null) {
            $s = Speicher::pdo()->prepare('SELECT * FROM faxe WHERE fertig < CAST(? AS INTEGER) AND ' . self::FERTIG_SQL);
            $s->execute([$grenze]);
            foreach ($s->fetchAll() as $f) { self::entfernen($f); $n++; }
        }
        return $n;
    }

    // ---- Faxdrucker ----------------------------------------------------------------------------------------------
    public static function druckerName(string $n): bool { return (bool)preg_match('/^' . self::VORSATZ . '[A-Za-z0-9_-]{0,' . (39 - strlen(self::VORSATZ)) . '}$/D', $n); }

    /** Faxdrucker mit Bezeichnung, fester Faxnummer und „sofort senden“. Ohne gespeicherte Liste: ein Drucker „vFax“. */
    public static function drucker(): array {
        $liste = [];
        foreach ((array)json_decode(Speicher::wert('fax_drucker'), true) as $x) {
            if (!is_array($x) || !self::druckerName((string)($x['name'] ?? '')) || isset($liste[strtolower((string)$x['name'])])) continue;
            $n = self::nummer((string)($x['nummer'] ?? ''));
            $liste[strtolower($x['name'])] = ['name' => (string)$x['name'], 'bezeichnung' => self::zeile($x['bezeichnung'] ?? '', 60), 'nummer' => $n, 'sofort' => $n !== '' && !empty($x['sofort'])];
        }
        return $liste ? array_slice(array_values($liste), 0, self::MAX_DRUCKER) : [['name' => self::VORSATZ, 'bezeichnung' => '', 'nummer' => '', 'sofort' => false]];
    }

    /** Liste aus dem Formular (drucker[i][name|bezeichnung|nummer|sofort]) speichern; schreibt auch drucker.json für die Basis. */
    public static function druckerSpeichern(array $roh): void {
        $liste = [];
        foreach (array_slice($roh, 0, 30) as $x) {
            if (!is_array($x)) continue;
            $name = trim((string)($x['name'] ?? ''));
            if ($name === '') continue;
            if (!self::druckerName($name)) throw new \InvalidArgumentException('Druckername „' . mb_substr($name, 0, 40) . '“: Er muss mit „' . self::VORSATZ . '“ beginnen; danach nur Buchstaben, Ziffern, _ und -.');
            if (isset($liste[strtolower($name)])) throw new \InvalidArgumentException('Der Druckername „' . $name . '“ ist doppelt.');
            $num = trim((string)($x['nummer'] ?? ''));
            $n = $num === '' ? '' : self::nummer($num);
            if ($num !== '' && $n === '') throw new \InvalidArgumentException($name . ': Die Faxnummer ist ungültig.');
            $liste[strtolower($name)] = ['name' => $name, 'bezeichnung' => self::zeile($x['bezeichnung'] ?? '', 60), 'nummer' => $n, 'sofort' => $n !== '' && !empty($x['sofort'])];
        }
        if (!$liste) throw new \InvalidArgumentException('Mindestens ein Faxdrucker ist nötig.');
        if (count($liste) > self::MAX_DRUCKER) throw new \InvalidArgumentException('Höchstens ' . self::MAX_DRUCKER . ' Faxdrucker.');
        Speicher::setzen('fax_drucker', (string)json_encode(array_values($liste), JSON_UNESCAPED_UNICODE));
        self::druckerDatei();
    }

    /** Namen der Faxdrucker für die Basis (sie legt die Drucker beim Abgleichen an: Einrichtung → Drucker). */
    public static function druckerDatei(): void {
        $json = (string)json_encode(['drucker' => array_map(fn($x) => ['name' => $x['name']], self::drucker())]);
        $pfad = Speicher::$data . '/drucker.json';
        if (@file_get_contents($pfad) === $json) return;
        file_put_contents($pfad . '.neu', $json);
        @chmod($pfad . '.neu', 0644);
        rename($pfad . '.neu', $pfad);
    }

    /** Druckauftrag eines Faxdruckers als Entwurf ablegen (lib/druckauftrag.php). */
    public static function druckAblegen(string $drucker, string $pdf, string $titel): int {
        if ($drucker === Patientenpost::DRUCKER) return self::entwurf($pdf, 'drucker', $titel, '', [], false, $drucker, 'mail');
        foreach (self::drucker() as $d) {
            if ($d['name'] !== $drucker) continue;
            return self::entwurf($pdf, 'drucker', $titel, '', $d['nummer'] !== '' ? ['name' => $d['bezeichnung'] !== '' ? $d['bezeichnung'] : self::anzeige($d['nummer']), 'nummer' => $d['nummer']] : [], $d['sofort'], $d['name']);
        }
        throw new \InvalidArgumentException('Unbekannter Faxdrucker.');
    }

    // ---- E-Mail bei neuem Fax ------------------------------------------------------------------------------------
    public static function mailAdressen(): array {
        return array_values(array_filter(array_map('trim', explode(',', Speicher::wert('fax_mail'))), fn($a) => $a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL) !== false));
    }

    public static function einstellungenSpeichern(array $p): void {
        $adressen = [];
        foreach (array_slice(preg_split('/[\s,;]+/', (string)($p['fax_mail'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $a) {
            if (filter_var($a, FILTER_VALIDATE_EMAIL) === false || strlen($a) > 120) throw new \InvalidArgumentException('E-Mail-Adresse ungültig: ' . mb_substr($a, 0, 60));
            $adressen[] = $a;
        }
        Speicher::setzen('fax_ausland', empty($p['fax_ausland']) ? '' : '1');
        Speicher::setzen('fax_mail', implode(',', $adressen));
    }

    /**
     * E-Mail „Neues Fax“ über den Nachrichten-Ausgang der Basis. Bewusst ohne Absender, Inhalt und Anhang (Faxe enthalten Gesundheitsdaten):
     * nur die Anzahl und der Hinweis, wo das Fax liegt.
     */
    public static function eingangMelden(\PraxisherzModul $k, int $anzahl): bool {
        $an = self::mailAdressen();
        if ($anzahl < 1 || !$an) return false;
        $datei = Speicher::$data . '/fax-mail.json';
        try {
            if (!$k->nachrichtenBereit()['mail']) throw new \RuntimeException('E-Mail ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).');
            $praxis = trim((string)($k->praxis()['name'] ?? ''));
            $text = ($anzahl === 1 ? 'Ein neues Fax ist eingegangen' : "$anzahl neue Faxe sind eingegangen") . ".\n\nÖffnen: Praxisherz → Dokumente → Posteingang.\n\n"
                . "Diese Nachricht enthält aus Datenschutzgründen weder Absender noch Inhalt.\n" . ($praxis !== '' ? "\n$praxis\n" : '');
            $k->nachrichtMerken($datei, $k->mailSenden($an, $anzahl === 1 ? 'Neues Fax eingegangen' : "$anzahl neue Faxe eingegangen", $text));
            return true;
        } catch (\Throwable $e) {
            error_log('dokumente: E-Mail bei neuem Fax nicht abgelegt: ' . $e->getMessage());
            $k->nachrichtMerken($datei, '', $e->getMessage());
            return false;
        }
    }

    public static function mailStand(\PraxisherzModul $k): ?array { return self::mailAdressen() ? $k->nachrichtGemerkt(Speicher::$data . '/fax-mail.json') : null; }

    /** Hinweise für Startseite und Seitenleiste: fehlgeschlagene Faxe und vergessene Entwürfe. */
    public static function hinweise(string $base): array {
        $z = self::zahlen();
        $n = $z['fehler'];
        $alt = $z['vergessen'];
        $h = $alt > 0 ? [['titel' => $alt === 1 ? '1 Entwurf wartet im Ausgang' : $alt . ' Entwürfe warten im Ausgang', 'text' => 'Seit mehr als zwei Stunden nicht gesendet', 'marke' => '', 'stufe' => 'warn', 'zahl' => $alt, 'link' => $base . '/ausgang']] : [];
        if (($l = $z['liegen']) > 0) array_unshift($h, ['titel' => $l === 1 ? '1 Dokument ging nicht von selbst an den Patienten' : $l . ' Dokumente gingen nicht von selbst an die Patienten', 'text' => 'Die Antwort des Patienten ist da, bitte im Ausgang ansehen', 'marke' => '', 'stufe' => 'err', 'zahl' => $l, 'link' => $base . '/ausgang']);
        // Kam auch etwas anderes als ein Fax nicht an (KIM, E-Mail), heißt es allgemein
        $fax = $n === 0 || !Speicher::pdo()->query("SELECT 1 FROM faxe WHERE status = 'fehler' AND weg != 'fax' LIMIT 1")->fetchColumn();
        return $n > 0 ? [['titel' => !$fax ? ($n === 1 ? '1 Sendung kam nicht an' : $n . ' Sendungen kamen nicht an') : ($n === 1 ? '1 Fax nicht gesendet' : $n . ' Faxe nicht gesendet'), 'text' => 'Im Ausgang erneut senden oder löschen', 'marke' => '', 'stufe' => 'err', 'zahl' => $n, 'link' => $base . '/ausgang'], ...$h] : $h;
    }
}
