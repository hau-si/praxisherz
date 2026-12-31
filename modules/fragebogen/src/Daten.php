<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * „Daten prüfen“ am Tablet (Knopf in der Patientenkarte der Basis, Wahl des Nutzers 22.12.2026: Entwurf A, Vergleich am PC aus Entwurf C). Wortlaut,
 * Vorbelegung, Prüfung und Meldung kommen aus \PraxisherzDaten; hier steht nur der Weg über den Briefkasten.
 *
 * Der Auftrag ist eine interne Einladung (Spalte „vertretung“ = MARKE, damit sie in keiner Liste und keinem Zähler steht) mit eigenem Schlüsselpaar.
 * Der Briefkasten bekommt davon nur Kennung, Schlüssel und „daten: true“. Die Angaben des Patienten stehen im verschlüsselten Auftrag des Tablets
 * (Tablets::auftrag) und darin noch einmal mit einem Schlüssel aus dem Geburtsdatum verschlüsselt. Spalte „daten“ (verschlüsselt, Zweck „daten“):
 * auftrag, nach der Antwort antwort, dazu meldung (noch nicht ans Verzeichnis gegangen) und t2 (wartet auf einen Zugang zu T2med). Ist nichts mehr offen, wird die Zeile gelöscht.
 */
final class Daten {
    public const MARKE = 'daten';
    /** So lange wartet eine übernommene Änderung auf einen Zugang zu T2med. */
    public const T2_TAGE = 7;
    /** So lange nennt die Patientenkarte, dass ein Auftrag ohne Antwort endete (ein neuer Auftrag oder „geprüft“ löst es ab). */
    private const ENDE_SICHTBAR = 7200;
    /** Frühestens so viele Sekunden nach dem letzten fragt die Karte wieder beim Briefkasten nach (nach einem Fehlschlag später). */
    private const TAKT = 5;
    private const TAKT_FEHLER = 45;

    // ---- Patientenkarte ------------------------------------------------------------------------------------------------------

    /** Kann der Briefkasten auf dem Webspace die Seite (meldet er mit jedem Abgleich, Briefkasten ab 0.1.0-beta.18)? */
    public static function moeglich(): bool { return Speicher::wert('bk_daten') === '1'; }

    /** Einwilligungstext der Verrechnungsstelle für das Tablet: nur, wenn der Briefkasten ihn zeigen kann (ab 0.1.0-beta.20). */
    private static function abrechnung(): ?array { return Speicher::wert('bk_abrechnung') === '1' ? Abrechnung::quelle()['text'] : null; }

    /** Feld „pruefen“ für die Patientenkarte; null = kein Tablet gekoppelt. */
    public static function stand(\PraxisherzModul $k, array $patient, string $praxis): ?array {
        if (!Postfach::eingerichtet()) return null;
        $lauf = self::laufend($patient);
        if ($lauf && self::nachsehen($k, $praxis)) $lauf = self::laufend($patient);
        $ziele = [];
        foreach (Tablets::liste() as $t) {
            $grund = !self::moeglich() ? 'Briefkasten aktualisieren' : (Einladungen::einstellungen()['pruefung_sperre'] && Pruefung::sperrt() ? 'Briefkasten verändert, gesperrt'
                : (self::bogenDort((string)$t['id']) ? 'dort steht noch ein Fragebogen' : ''));
            // Ist dort noch jemand anderes dran, bleibt der Knopf bedienbar: starten() fragt erst beim Briefkasten nach, ob er inzwischen fertig ist.
            $dort = $grund === '' ? self::dort((string)$t['id']) : null;
            // Ebenso ein Tablet, das vielleicht eben erst gekoppelt wurde.
            $hinweis = $dort && !self::gehoert($patient, $dort) ? 'dort prüft gerade jemand' : ($grund === '' && Tablets::wartet($t) ? 'noch nicht gekoppelt' : $grund);
            $ziele[] = ['id' => 'tablet:' . $t['id'], 'name' => (string)$t['name'], 'bereit' => $grund === ''] + ($hinweis !== '' ? ['hinweis' => $hinweis] : []);
        }
        $vergleich = self::vergleich($k, $patient);
        if (!$ziele && !$lauf && !$vergleich) return null;
        $ende = $lauf ? null : self::ende($patient);
        return ['ziele' => $ziele, 'laeuft' => $lauf ? ['wo' => self::wo($lauf), 'kennung' => (string)$lauf['id']] : null, 'vergleich' => $vergleich] + ($ende ? ['ende' => $ende] : []);
    }

    /** Name des Tablets, dazu der Grund, wenn dort gerade nichts ankommt. */
    private static function wo(array $lauf): string {
        $t = Tablets::eins((string)$lauf['tablet']);
        $s = Postfach::stand();
        $stoerung = $s && !$s['ok'] ? ' (Briefkasten gerade nicht erreichbar)' : ($t && !Tablets::verbunden($t) ? ' (meldet sich gerade nicht)' : '');
        return ($t['name'] ?? 'Tablet') . $stoerung;
    }

    /** Endete der letzte Auftrag dieses Patienten ohne Antwort: {text, zeit}. Am PC Abgebrochenes zählt nicht. */
    private static function ende(array $patient): ?array {
        $e = self::zeilen($patient, '1 = 1')[0] ?? null;
        if (!$e || !in_array($e['status'], ['offen', 'abgelaufen'], true) || (int)$e['erstellt'] < time() - self::ENDE_SICHTBAR) return null;
        $aus = $e['status'] === 'abgelaufen' || (int)$e['ablauf'] <= time();
        return ['text' => 'Am Tablet nicht beantwortet: ' . ($aus ? 'Zeit abgelaufen.' : 'falsches Geburtsdatum oder ein Fragebogen kam dazwischen.'), 'zeit' => (int)$e['erstellt']];
    }

    /** Schritte der Patientenkarte: Name → fn(Patient, Eingabe): Meldung. */
    public static function aktionen(\PraxisherzModul $k, string $wer, string $praxis): array {
        $eine = static fn(array $in): string => is_string($in['kennung'] ?? null) ? $in['kennung'] : '';
        return ['pruefen' => static fn(array $p, array $in): string => self::starten($k, $p, is_string($in['ziel'] ?? null) ? $in['ziel'] : '', $wer, $praxis),
            'pruefen-weg' => static fn(array $p, array $in): string => self::abbrechen($k, $p, $eine($in), $praxis),
            'pruefen-uebernehmen' => static fn(array $p, array $in): string => self::uebernehmen($k, fb_fhir(), $p, $eine($in), $wer),
            'pruefen-verwerfen' => static fn(array $p, array $in): string => self::verwerfen($k, $p, $eine($in))];
    }

    /** Tablets für „Daten prüfen an“ (Einrichtung → Arbeitsplätze → PCs) melden. */
    public static function geraeteMelden(\PraxisherzModul $k): bool {
        return class_exists('PraxisherzDaten') && \PraxisherzDaten::geraeteMelden($k, Postfach::eingerichtet() ? array_map(static fn($t) => ['id' => 'tablet:' . $t['id'], 'name' => (string)$t['name']], Tablets::liste()) : []);
    }

    /** Zeilen dieses Patienten, Neueste zuerst. @return list<array> */
    private static function zeilen(array $patient, string $wo): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM einladungen WHERE vertretung = ? AND ' . $wo . ' ORDER BY erstellt DESC, rowid DESC');
        $s->execute([self::MARKE]);
        return array_values(array_filter($s->fetchAll(), static fn($e) => self::gehoert($patient, $e)));
    }

    private static function gehoert(array $patient, array $e): bool { return \PraxisherzKarte::passt($patient, ['nummer' => $e['nummer'], 'nachname' => $e['name'], 'geburtsdatum' => $e['geburtsdatum']]); }

    private static function laufend(array $patient): ?array { return self::zeilen($patient, "status IN ('neu', 'offen') AND tablet <> ''")[0] ?? null; }

    private static function eine(array $patient, string $kennung, string $wo): ?array {
        foreach (self::zeilen($patient, $wo) as $e) if ($kennung !== '' && hash_equals((string)$e['id'], $kennung)) return $e;
        return null;
    }

    /** Steht auf diesem Tablet gerade ein Fragebogen eines Patienten? Den nimmt „Daten prüfen“ nicht still weg. */
    private static function bogenDort(string $tablet): bool {
        $s = Speicher::pdo()->prepare("SELECT 1 FROM einladungen WHERE tablet = ? AND vertretung <> ? AND status IN ('neu', 'offen') LIMIT 1");
        $s->execute([$tablet, self::MARKE]);
        return $s->fetchColumn() !== false;
    }

    /** Laufender Auftrag „Daten prüfen“ an diesem Tablet, gleich für welchen Patienten. */
    private static function dort(string $tablet): ?array {
        $s = Speicher::pdo()->prepare("SELECT * FROM einladungen WHERE tablet = ? AND vertretung = ? AND status IN ('neu', 'offen') LIMIT 1");
        $s->execute([$tablet, self::MARKE]);
        return $s->fetch() ?: null;
    }

    /**
     * Vor dem Zurückziehen beim Briefkasten nachfragen: Eine schon abgeschickte Antwort zählt, sie darf nie mit dem Auftrag gelöscht werden.
     * @return string offen | fertig (Antwort übernommen) | weg (abgelaufen, zurückgezogen)
     */
    private static function nachfragen(\PraxisherzModul $k, string $id, string $praxis): string {
        $ok = Einladungen::abgleichen($k, $praxis)['ok'];
        $status = (string)(Einladungen::eins($id)['status'] ?? '');
        if (!$ok && $status === 'offen') throw new \InvalidArgumentException('Der Briefkasten ist gerade nicht erreichbar. Vielleicht hat der Patient schon geantwortet – bitte gleich noch einmal versuchen.');
        return match ($status) { 'neu', 'offen' => 'offen', '', 'abgelegt' => 'fertig', default => 'weg' };       // Erledigtes ohne offenen Rest ist schon gelöscht
    }

    /** Während etwas läuft, holt schon die Nachfrage der Karte die Antwort ab (sonst käme sie erst mit dem Dienst, jede Minute). */
    public static function nachsehen(\PraxisherzModul $k, string $praxis): bool {
        $s = Postfach::stand();
        if (time() - (int)Speicher::wert('daten_abgleich', '0') < ($s && !$s['ok'] ? self::TAKT_FEHLER : self::TAKT)) return false;
        Speicher::setzen('daten_abgleich', (string)time());
        try { return Einladungen::abgleichen($k, $praxis)['ok']; } catch (\Throwable $x) { error_log('fragebogen daten: ' . get_class($x)); return false; }
    }

    // ---- Auftrag ans Tablet ----------------------------------------------------------------------------------------------------

    public static function starten(\PraxisherzModul $k, array $patient, string $ziel, string $wer, string $praxis, ?int $jetzt = null): string {
        $jetzt ??= time();
        $t = str_starts_with($ziel, 'tablet:') ? Tablets::eins(substr($ziel, 7)) : null;
        if (!$t) throw new \InvalidArgumentException('Dieses Tablet gibt es nicht mehr.');
        if (Tablets::wartet($t) && self::nachsehen($k, $praxis)) $t = Tablets::eins((string)$t['id']) ?? $t;       // vielleicht eben erst gekoppelt
        if (Tablets::wartet($t)) throw new \InvalidArgumentException('Das Tablet „' . $t['name'] . '“ ist noch nicht gekoppelt (Fragebogen → Einstellungen → Tablets).');
        if (!self::moeglich()) throw new \InvalidArgumentException('Dafür braucht der Briefkasten auf dem Webspace die neue Fassung (Fragebogen → Einstellungen → Briefkasten).');
        if (Einladungen::einstellungen()['pruefung_sperre'] && Pruefung::sperrt()) throw new \InvalidArgumentException('Gesperrt: Der Briefkasten auf dem Webspace wurde verändert oder lässt sich nicht prüfen (Fragebogen → Einstellungen → Briefkasten).');
        if (self::bogenDort((string)$t['id'])) throw new \InvalidArgumentException('Am Tablet „' . $t['name'] . '“ steht noch ein Fragebogen. Bitte erst ausfüllen lassen oder im Fragebogen vom Tablet nehmen.');
        $a = \PraxisherzDaten::auftrag($patient, self::abrechnung(), Speicher::wert('bk_versicherung') === '1');
        if (!$a) throw new \InvalidArgumentException('Der Patient steht nicht eindeutig im Verzeichnis (Praxis → Verzeichnis).');
        if ($a['unterschrift'] && Stiftdaten::an()) $a['stift'] = true;       // Strichverlauf ohne Hinweis auf der Seite (steht in der Datenschutzinformation der Praxis); ein älterer Briefkasten übergeht es
        $p = $a['patient'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $p['geburtsdatum'])) throw new \InvalidArgumentException('Im Verzeichnis fehlt das Geburtsdatum; der Patient muss es am Tablet eingeben.');
        [$schluessel, $geheim] = Einladungen::schluesselPaar();
        $id = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        $pc = (string)($k->arbeitsplatz()['id'] ?? '');
        // Ist an diesem Tablet noch jemand anderes dran, nimmt ihm niemand die Seite weg. Ein früherer Auftrag dieses Patienten gilt nicht mehr – außer er ist schon beantwortet.
        $dort = self::dort((string)$t['id']);
        if ($dort && !self::gehoert($patient, $dort) && self::nachfragen($k, (string)$dort['id'], $praxis) === 'offen') throw new \InvalidArgumentException(self::besetzt($t, $dort));
        foreach (self::zeilen($patient, "status IN ('neu', 'offen')") as $alt) {
            $stand = self::nachfragen($k, (string)$alt['id'], $praxis);
            if ($stand === 'fertig') return self::FERTIG;
            if ($stand === 'offen') self::zurueck((string)$alt['id']);
        }
        $pdo = Speicher::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO einladungen (id, bogen_id, titel, bogen, pid, name, geburtsdatum, telefon, email, schluessel, geheim, sms_hash, status, ablauf, erstellt, erstellt_von, geaendert, geschlecht, teile, nummer, platz, vertretung, daten)
                VALUES (?, 0, ?, ?, \'\', ?, ?, \'\', \'\', ?, ?, \'\', \'neu\', ?, ?, ?, ?, \'\', \'\', ?, ?, ?, ?)')->execute([$id, \PraxisherzDaten::TITEL, (string)json_encode(['daten' => true, 'einleitung' => '', 'bausteine' => []]),
                $a['name'], $p['geburtsdatum'], $schluessel, $k->verschluesseln($geheim, 'einladung'), $jetzt + Tablets::AUFTRAG_MINUTEN * 60, $jetzt, $wer, $jetzt, ltrim($p['nummer'], '0'),
                preg_match('/^[0-9a-f]{16}$/D', $pc) ? $pc : '', self::MARKE, self::zu($k, ['auftrag' => $a])]);
            // Im selben Augenblick von einem anderen PC aus gestartet? (Die Schreibsperre gilt seit dem Eintrag oben.)
            $dort = self::dort((string)$t['id']);
            if ($dort) throw new \InvalidArgumentException(self::besetzt($t, $dort));
            Tablets::schicken($k, (string)$t['id'], ['daten_tablet' => self::fuerTablet($a)] + (array)Einladungen::eins($id), $jetzt);
            $pdo->commit();
        } catch (\Throwable $x) {
            $pdo->rollBack();
            throw $x;
        }
        Speicher::setzen('daten_abgleich', (string)time());
        $s = Einladungen::abgleichen($k, $praxis);
        $ohne = \PraxisherzDaten::hinweisOhne($a, ['versicherung' => 'dafür den Briefkasten auf dem Webspace aktualisieren', 'abrechnung' => Speicher::wert('bk_abrechnung') === '1' ? 'Einwilligungstext fehlt' : 'dafür den Briefkasten auf dem Webspace aktualisieren']);
        return ($s['ok'] ? 'Liegt am Tablet „' . $t['name'] . '“ bereit.' : 'Der Briefkasten ist gerade nicht erreichbar. Die Seite erscheint am Tablet, sobald die Verbindung wieder steht.') . $ohne;
    }

    private const FERTIG = 'Der Patient war schon fertig, seine Antwort ist übernommen.';

    private static function besetzt(array $t, array $dort): string {
        return 'Am Tablet „' . $t['name'] . '“ ist noch ' . $dort['name'] . ' dran. Bitte warten oder dort in der Patientenkarte „Abbrechen“.';
    }

    /** Was das Tablet anzeigt (ohne Patientennummer und Geburtsdatum); Fehlertexte wörtlich aus \PraxisherzDaten. */
    public static function fuerTablet(array $a): array {
        $f = \PraxisherzDaten::pruefen([], ['handy' => 'x', 'email' => 'x'])['fehler'];
        return ['titel' => $a['titel'], 'gruss' => $a['gruss'], 'handy' => $a['handy_anzeige'], 'email' => $a['email'], 'fragen' => (object)$a['fragen'], 'email_stand' => $a['email_stand'],
            'versicherung' => is_array($a['versicherung'] ?? null) ? ['frage' => \PraxisherzDaten::VERSICHERUNG_FRAGE, 'wahl' => $a['versicherung']] : null,
            'rechnung' => $a['rechnung'], 'unterschrift' => $a['unterschrift'], 'knopf' => $a['knopf'], 'hinweis' => $a['hinweis'],
            'abrechnung' => is_array($a['abrechnung'] ?? null) ? ['name' => \PraxisherzDaten::ABRECHNUNG] + $a['abrechnung'] : null,
            'texte' => ['handy' => $f['handy'], 'email' => $f['email']] + ($a['rechnung'] !== null ? ['rechnung_adresse' => \PraxisherzDaten::RECHNUNG_ADRESSE, 'rechnung_nein' => \PraxisherzDaten::RECHNUNG_NEIN] : [])]
            + (($a['stift'] ?? false) === true ? ['stift' => true] : []);
    }

    /** Angaben so verschlüsseln, dass sie erst mit dem Geburtsdatum (JJJJ-MM-TT) lesbar sind; Gegenstück: lesen() in briefkasten/public/daten.js. */
    public static function paket(array $klar, string $tabletId, string $id, string $geb): array {
        $salz = random_bytes(16);
        $iv = random_bytes(12);
        $ct = openssl_encrypt((string)json_encode($klar, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'aes-256-gcm', hash_pbkdf2('sha256', $geb, $salz, Tablets::RUNDEN, 32, true), OPENSSL_RAW_DATA, $iv, $marke,
            'praxisherz-tablet-daten-v1|' . $tabletId . '|' . $id);
        if ($ct === false) throw new \RuntimeException('Der Auftrag ließ sich nicht verschlüsseln.');
        return ['salz' => base64_encode($salz), 'runden' => Tablets::RUNDEN, 'iv' => base64_encode($iv), 'ct' => base64_encode($ct . $marke)];
    }

    public static function abbrechen(\PraxisherzModul $k, array $patient, string $kennung, string $praxis): string {
        $e = self::eine($patient, $kennung, "status IN ('neu', 'offen')");
        if (!$e) throw new \InvalidArgumentException('Am Tablet steht dazu nichts mehr.');
        $stand = self::nachfragen($k, (string)$e['id'], $praxis);
        if ($stand === 'fertig') return self::FERTIG;
        if ($stand === 'offen') self::zurueck((string)$e['id']);
        Einladungen::abgleichen($k, $praxis);
        return 'Vom Tablet genommen.';
    }

    private static function zurueck(string $id): void {
        Einladungen::zurueckziehen($id);
        Speicher::pdo()->prepare("UPDATE einladungen SET daten = '' WHERE id = ?")->execute([$id]);
    }

    // ---- Antwort ---------------------------------------------------------------------------------------------------------------

    /**
     * Antwort vom Tablet (Einladungen::abgleichen): „geprüft“ und die Einwilligungen gehen gleich ans Verzeichnis; geänderte Angaben warten auf die
     * MFA (vergleich). Mit Unterschrift entsteht dazu ein ausgefüllter Bogen als Nachweis, der wie jeder andere als PDF in die Akte geht.
     */
    public static function antwort(\PraxisherzModul $k, array $e, array $d, int $zeit): void {
        $z = self::lesen($k, $e);
        $pdo = Speicher::pdo();
        if (!isset($z['auftrag']) || ($d['geburtsdatum'] ?? '') !== $e['geburtsdatum']) {
            $pdo->prepare("UPDATE einladungen SET status = 'zurueckgezogen', geheim = '', tablet = '', daten = '', geaendert = ? WHERE id = ?")->execute([time(), $e['id']]);
            throw new \InvalidArgumentException('Antwort passt nicht zum Auftrag.');
        }
        $auftrag = $z['auftrag'];
        $roh = is_array($d['daten'] ?? null) ? $d['daten'] : [];
        $antwort = \PraxisherzDaten::pruefen($auftrag, $roh)['antwort'];
        $bild = $auftrag['unterschrift'] && is_string($roh['unterschrift'] ?? null) && Boegen::png($roh['unterschrift']) !== null ? $roh['unterschrift'] : '';
        $pdo->beginTransaction();
        try {
            // Nur einmal je Auftrag, auch wenn Dienst und Patientenkarte gleichzeitig abholen
            $s = $pdo->prepare("UPDATE einladungen SET status = 'abgelegt', geheim = '', tablet = '', ausgefuellt = ?, abgelegt = ?, geaendert = ?, daten = ? WHERE id = ? AND status IN ('offen', 'abgelaufen')");
            $s->execute([$zeit, time(), time(), self::zu($k, ['auftrag' => $auftrag, 'antwort' => $antwort, 'meldung' => \PraxisherzDaten::meldung($auftrag, $antwort, $bild !== '', 'Patient (Tablet)', $zeit)]), $e['id']]);
            if ($s->rowCount() !== 1) { $pdo->rollBack(); return; }
            // Ein älterer, noch nicht entschiedener Vergleich dieses Patienten ist überholt.
            foreach (self::zeilen($auftrag['patient'], "status = 'abgelegt'") as $alt) {
                if ((string)$alt['id'] === (string)$e['id']) continue;
                $x = self::lesen($k, $alt);
                unset($x['antwort']);
                self::merken($k, (string)$alt['id'], $x);
            }
            if ($bild !== '' && ($antwort['fragen'] || ($antwort['abrechnung'] ?? '') !== '')) self::nachweis($k, $e, $auftrag, $antwort, $bild, $zeit, ($auftrag['stift'] ?? false) === true ? $d['stift'] ?? null : null);
            $pdo->commit();
        } catch (\Throwable $x) {
            $pdo->rollBack();
            throw $x;
        }
        self::erledigen($k, (string)$e['id']);
    }

    /** Unterschriebene Einwilligungen als ausgefüllter Bogen „Einwilligungen“ (Liste „Ausgefüllt“, bis er in der Akte liegt; automatisch wie die anderen). */
    private static function nachweis(\PraxisherzModul $k, array $e, array $auftrag, array $antwort, string $bild, int $zeit, mixed $stift = null): void {
        $b = []; $w = [];
        foreach (['handy' => ['Handynummer', $antwort['handy'] !== '' ? $antwort['handy'] : $auftrag['handy']], 'email' => ['E-Mail-Adresse', $antwort['email'] !== '' ? $antwort['email'] : $auftrag['email']]] as $f => [$name, $wert]) {
            if ($wert === '') continue;
            $b[] = ['id' => $f, 'typ' => 'text', 'frage' => $name, 'akte' => false];
            $w[$f] = $f === 'handy' ? \PraxisherzDaten::handyAnzeige($wert) : $wert;
        }
        if ($antwort['fragen']) $b[] = ['id' => 'hinweis', 'typ' => 'info', 'text' => $auftrag['hinweis'] !== '' ? $auftrag['hinweis'] : \PraxisherzDaten::HINWEIS];
        foreach ($auftrag['fragen'] as $art => $text) {
            if (!isset($antwort['fragen'][$art])) continue;
            $b[] = ['id' => 'einw' . substr($art, 0, 5), 'typ' => 'janein', 'frage' => $text, 'kurz' => 'Einwilligung ' . ['email' => 'E-Mail', 'sms' => 'SMS', 'erinnerung' => 'Erinnerungen'][$art]];
            $w['einw' . substr($art, 0, 5)] = $antwort['fragen'][$art];
        }
        // Abrechnung über die Verrechnungsstelle: Text und Frage wörtlich, wie der Patient sie gelesen hat (Pdf druckt den Text zum „Ja“ mit)
        if (($antwort['abrechnung'] ?? '') !== '' && is_array($auftrag['abrechnung'] ?? null)) {
            foreach (self::stuecke($auftrag['abrechnung']['text']) as $n => $t) $b[] = ['id' => 'pvsinfo' . ($n ?: ''), 'typ' => 'info', 'frage' => $n ? '' : mb_substr($auftrag['abrechnung']['titel'], 0, 300), 'text' => $t];
            $b[] = ['id' => 'pvs', 'typ' => 'janein', 'frage' => mb_substr($auftrag['abrechnung']['frage'], 0, 300), 'kurz' => \PraxisherzDaten::ABRECHNUNG, Abrechnung::FELD => true];
            $w['pvs'] = $antwort['abrechnung'];
        }
        // Wofür die Unterschrift gilt, wie am Tablet darüber stand (daten.js, zugestimmt)
        $ja = array_values(array_filter(array_map(static fn(array $x): string => ($w[$x['id']] ?? '') === 'ja' ? (string)$x['kurz'] : '', array_filter($b, static fn($x) => $x['typ'] === 'janein'))));
        $b[] = ['id' => 'unterschrift', 'typ' => 'unterschrift', 'frage' => 'Unterschrift' . ($ja ? ' – sie gilt für: ' . implode(', ', $ja) : '')];
        $w['unterschrift'] = $bild;
        $bogen = Boegen::pruefen(['einleitung' => '', 'bausteine' => $b, 'kuerzel' => 'FB', 'akte' => true, 'symbol' => 'unterschrift']);
        foreach ($bogen['bausteine'] as $n => $x) {
            if (str_starts_with($x['id'], 'pvsinfo')) $bogen['bausteine'][$n]['zu'] = 'pvs';
            if ($x['id'] === 'pvs') $bogen['bausteine'][$n]['frage'] = $auftrag['abrechnung']['frage'];     // ungekürzt, auch wenn sie samt Antworttext länger ist als sonst erlaubt
        }
        $inhalt = ['antworten' => Boegen::antwortenPruefen($bogen, $w), 'geburtsdatum' => $e['geburtsdatum'], 'sprache' => 'de'];
        $inhalt['stift'] = Stiftdaten::pruefen($bogen, $inhalt['antworten'], $stift);
        $inhalt = Stiftdaten::versiegeln($inhalt, $bogen, 'Einwilligungen', (string)$e['name'], (string)$e['geburtsdatum'], $zeit);
        Speicher::pdo()->prepare('INSERT INTO einladungen (id, bogen_id, titel, bogen, pid, name, geburtsdatum, telefon, email, schluessel, geheim, sms_hash, status, wege, ablauf, erstellt, erstellt_von, ausgefuellt, antworten, geb_ok, geaendert, geschlecht, nummer, platz)
            VALUES (?, 0, \'Einwilligungen\', ?, \'\', ?, ?, \'\', \'\', \'\', \'\', \'\', \'ausgefuellt\', \'tablet\', ?, ?, \'Daten prüfen\', ?, ?, 1, ?, \'\', ?, ?)')->execute([rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
            (string)json_encode($bogen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $e['name'], $e['geburtsdatum'], (int)$e['ablauf'], (int)$e['erstellt'], $zeit,
            $k->verschluesseln((string)json_encode($inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'antworten'), time(), (string)$e['nummer'], (string)$e['platz']]);
    }

    /** Langen Text ungekürzt auf mehrere Hinweise verteilen (je höchstens 6000 Zeichen), möglichst zwischen Absätzen. @return list<string> */
    private static function stuecke(string $text): array {
        $o = [''];
        foreach (explode("\n\n", $text) as $abs) {
            foreach (mb_str_split($abs, 5900) as $n => $t) {
                $i = count($o) - 1;
                if ($o[$i] !== '' && ($n > 0 || mb_strlen($o[$i] . $t) > 5900)) $o[] = $t; else $o[$i] .= ($o[$i] !== '' ? "\n\n" : '') . $t;
            }
        }
        return array_values(array_filter($o, static fn($x) => trim($x) !== ''));
    }

    /** Offene Meldung abschicken und die Zeile löschen, wenn nichts mehr zu tun ist. */
    private static function erledigen(\PraxisherzModul $k, string $id): void {
        $e = Einladungen::eins($id);
        if (!$e) return;
        $z = self::lesen($k, $e);
        if (isset($z['meldung'])) {
            try { $ok = \PraxisherzPatienten::melden($z['meldung']); } catch (\Throwable) { $ok = false; }
            if ($ok) unset($z['meldung']);
        }
        if (isset($z['antwort'])) {
            $a = \PraxisherzDaten::auftrag($z['auftrag']['patient']) ?? $z['auftrag'];
            if (!\PraxisherzDaten::vergleich($a, $z['antwort'])) unset($z['antwort']);
        }
        self::merken($k, $id, $z, (string)$e['daten']);
    }

    // ---- Vergleich am PC ---------------------------------------------------------------------------------------------------------

    /** Geänderte Angaben des Patienten, solange niemand entschieden hat: {kennung, zeilen}. */
    private static function vergleich(\PraxisherzModul $k, array $patient): ?array {
        foreach (self::zeilen($patient, "status = 'abgelegt' AND daten <> ''") as $e) {
            $z = self::lesen($k, $e);
            if (!isset($z['antwort'])) continue;
            $zeilen = \PraxisherzDaten::vergleich(\PraxisherzDaten::auftrag($patient) ?? $z['auftrag'], $z['antwort']);
            if ($zeilen) return ['kennung' => (string)$e['id'], 'zeilen' => $zeilen];
            unset($z['antwort']);       // inzwischen steht alles so im Verzeichnis
            self::merken($k, (string)$e['id'], $z);
        }
        return null;
    }

    public static function uebernehmen(\PraxisherzModul $k, Fhir $fhir, array $patient, string $kennung, string $wer, ?int $jetzt = null): string {
        $e = self::eine($patient, $kennung, "status = 'abgelegt' AND daten <> ''");
        $z = $e ? self::lesen($k, $e) : [];
        if (!isset($z['antwort'])) throw new \InvalidArgumentException('Hier ist nichts mehr zu übernehmen.');
        $m = \PraxisherzDaten::meldungAenderungen(\PraxisherzDaten::auftrag($patient) ?? $z['auftrag'], $z['antwort'], $wer);
        if ($m) {
            try { $ok = \PraxisherzPatienten::melden($m); } catch (\Throwable) { $ok = false; }
            if (!$ok) throw new \RuntimeException('Das Verzeichnis ist gerade nicht erreichbar. Bitte gleich noch einmal „Übernehmen“.');
        }
        unset($z['antwort']);          // die Basis trägt die Angaben einen Augenblick später ein; der Vergleich ist damit erledigt
        $t2 = array_filter(['telefon' => \PraxisherzDaten::handyAnzeige((string)($m['handy'] ?? '')), 'email' => (string)($m['email'] ?? '')], static fn($x) => $x !== '');
        if (!$t2) { self::merken($k, $kennung, $z); return 'Übernommen.'; }
        $z['t2'] = $t2 + ['zeit' => $jetzt ?? time()];
        if (!self::merken($k, $kennung, $z, (string)$e['daten'])) throw new \InvalidArgumentException('Hier ist nichts mehr zu übernehmen.');      // zweiter Klick
        return 'Übernommen. ' . self::nachT2med($k, $fhir, $kennung, $jetzt);
    }

    public static function verwerfen(\PraxisherzModul $k, array $patient, string $kennung): string {
        $e = self::eine($patient, $kennung, "status = 'abgelegt' AND daten <> ''");
        if (!$e) throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        $z = self::lesen($k, $e);
        unset($z['antwort']);
        self::merken($k, $kennung, $z);
        return 'Verworfen: Die bisherigen Angaben bleiben.';
    }

    // ---- T2med -------------------------------------------------------------------------------------------------------------------

    /**
     * Übernommene Handynummer und E-Mail nach T2med, wenn dort etwas anderes steht. Es gilt „Neue Kontaktdaten“ der Einstellungen (zusätzlich, nie …);
     * eine Rückfrage gibt es dann nicht noch einmal – „Übernehmen“ war die Antwort. Ohne Zugang fragt die Patientenkarte beim nächsten Aufruf aus T2med; nur was
     * die Einstellung von selbst erledigt, wartet T2_TAGE auf den nächsten Zugang ($spaeter = aus dem Dienst). @return string Satz für die Meldung
     */
    private static function nachT2med(\PraxisherzModul $k, Fhir $fhir, string $id, ?int $jetzt = null, bool $spaeter = false): string {
        $e = Einladungen::eins($id);
        $z = $e ? self::lesen($k, $e) : [];
        if (!isset($z['t2'])) return '';
        if (isset($z['t2']['schreibt'])) return \PraxisherzMarke::LAEUFT;
        $wer = $z['auftrag']['patient'] ?? Zentral::patient($e);
        $merker = class_exists('PraxisherzT2medKontakt') && $wer;
        $regeln = Einladungen::einstellungen();
        $fertig = static function (string $satz) use ($k, $id, $z): string { unset($z['t2']); self::merken($k, $id, $z); return $satz; };
        if ($spaeter && $merker) {
            // Inzwischen an der Patientenkarte beantwortet („Nein“ oder „Übernehmen“): nicht noch einmal
            foreach (['telefon' => 'handy', 'email' => 'email'] as $art => $feld) if (isset($z['t2'][$art]) && \PraxisherzT2medKontakt::erledigt($wer, $feld, (string)$z['t2'][$art])) unset($z['t2'][$art]);
            if (!isset($z['t2']['telefon']) && !isset($z['t2']['email'])) return $fertig('');
        }
        try {
            [$p, $token] = Uebertragung::zugang($k, $fhir, $e, Uebertragung::kontextFuer($e, $jetzt), $jetzt);
            if ($p === null) {
                $frage = array_filter(['telefon', 'email'], static fn(string $art): bool => isset($z['t2'][$art]) && in_array($regeln['kontakt_' . $art], ['frage', 'leer'], true));
                $dort = $merker && $frage ? \PraxisherzT2medKontakt::anKarte($wer, ['handy' => in_array('telefon', $frage, true) ? (string)$z['t2']['telefon'] : '', 'email' => in_array('email', $frage, true) ? (string)$z['t2']['email'] : ''], 'Modul Fragebogen', false) : [];
                foreach (['handy' => 'telefon', 'email' => 'email'] as $feld => $art) if (in_array($feld, $dort, true)) unset($z['t2'][$art]);
                if (!isset($z['t2']['telefon']) && !isset($z['t2']['email'])) return $fertig(Uebertragung::KARTE);
                if ($dort) self::merken($k, $id, $z);
                if ($k->ohneAufruf() || \PraxisherzGdt::haken($k)['fhir']) return 'In T2med wird es eingetragen, sobald der Patient dort mit „Fragebogen“ geöffnet wird.';
                return $fertig('In T2med bitte von Hand eintragen.');
            }
            $b = [['id' => 'telefon', 'typ' => 'telefon'], ['id' => 'email', 'typ' => 'email']];
            $neu = Uebertragung::abweichend(['bogen' => ['bausteine' => $b]], ['antworten' => $z['t2']], $p);
            if ($merker) \PraxisherzT2medKontakt::melden($wer, ['steht' => array_map(static fn(string $x): array => [$x], array_filter(['handy' => isset($neu['telefon']) ? '' : (string)($z['t2']['telefon'] ?? ''), 'email' => isset($neu['email']) ? '' : (string)($z['t2']['email'] ?? '')]))], 'Modul Fragebogen');
            $schreiben = $nur = $zusatz = [];
            foreach (['telefon', 'email'] as $art) {
                if (($neu[$art] ?? '') === '') continue;
                if ($regeln['kontakt_' . $art] === 'nie') { $nur[$art] = $neu[$art]; continue; }
                $schreiben[$art] = $neu[$art];
                if ($regeln['kontakt_' . $art] === 'zusatz') $zusatz[] = $art;
            }
            if ($schreiben) $fhir->kontaktSchreiben((string)$p['pid'], $token, $schreiben['telefon'] ?? '', $schreiben['email'] ?? '', $zusatz);
            if ($schreiben && $merker) \PraxisherzT2medKontakt::melden($wer, ['steht' => array_filter(['handy' => array_filter([$schreiben['telefon'] ?? '']), 'email' => array_filter([$schreiben['email'] ?? ''])])], 'Modul Fragebogen');
            if ($nur) {
                // Vorher festhalten, und nur einer schreibt: Der Akteneintrag geht nie ein zweites Mal hinaus, auch wenn unklar bleibt, ob er ankam
                if (!self::merken($k, $id, ['t2' => ['schreibt' => $jetzt ?? time()] + $z['t2']] + $z, (string)$e['daten'])) return \PraxisherzMarke::LAEUFT;
                $unklar = false;
                try { $fhir->eintragAblegen((string)$p['kontext'], $token, 'FB', Uebertragung::kontaktText('Kontaktdaten vom Patienten am ' . date('d.m.Y', (int)$e['ausgefuellt']) . ' geprüft (nicht in die Patientendaten übernommen):', $nur['telefon'] ?? '', $nur['email'] ?? ''), $jetzt ?? time()); }
                catch (\PraxisherzUnklar) { $unklar = true; }
                catch (\InvalidArgumentException | \RuntimeException $x) {      // sicher nicht geschrieben: der Dienst versucht nur das noch einmal
                    foreach (array_keys($schreiben) as $art) unset($z['t2'][$art]);
                    self::merken($k, $id, $z);
                    throw $x;
                }
                if ($merker) \PraxisherzT2medKontakt::melden($wer, ['nein' => array_filter(['handy' => $nur['telefon'] ?? '', 'email' => $nur['email'] ?? ''])], 'Modul Fragebogen');
                if ($unklar) return $fertig(\PraxisherzMarke::FRAGE . ' ' . \PraxisherzMarke::HINWEIS);
            }
            return $fertig($schreiben ? 'Auch in T2med eingetragen.' : ($nur ? 'In T2med als Akteneintrag vermerkt.' : 'In T2med stand es schon so.'));
        } catch (\PraxisherzKontaktFrage $x) {
            // Ohne Versionsnummer oder nach einer Änderung in T2med entscheidet das Praxisteam: an der Patientenkarte, sonst von Hand
            $dort = $merker ? \PraxisherzT2medKontakt::anKarte($wer, ['handy' => (string)($x->offen['telefon']['neu'] ?? ''), 'email' => (string)($x->offen['email']['neu'] ?? '')], 'Modul Fragebogen', false) : [];
            $satz = count($dort) === count($x->offen) ? Uebertragung::KARTE : $x->getMessage() . ' Bitte in T2med von Hand entscheiden.';
            foreach (array_keys($x->offen) as $art) unset($z['t2'][$art]);
            if (!isset($z['t2']['telefon']) && !isset($z['t2']['email'])) return $fertig($satz);
            self::merken($k, $id, $z);       // der andere Wert geht beim nächsten Lauf nach seiner Regel hinaus
            return $satz;
        } catch (\InvalidArgumentException | \RuntimeException $x) {
            return 'In T2med noch nicht: ' . $x->getMessage();
        }
    }

    /** Im Abgleich-Dienst (jede Minute): liegengebliebene Meldungen und Änderungen für T2med. @return int erledigt */
    public static function nachholen(\PraxisherzModul $k, Fhir $fhir, ?int $jetzt = null): int {
        $jetzt ??= time();
        $n = 0;
        $s = Speicher::pdo()->prepare("SELECT * FROM einladungen WHERE vertretung = ? AND status = 'abgelegt' AND daten <> '' LIMIT 200");
        $s->execute([self::MARKE]);
        foreach ($s->fetchAll() as $e) {
            $z = self::lesen($k, $e);
            if (isset($z['meldung'])) {
                self::erledigen($k, (string)$e['id']);
                if (($e = Einladungen::eins((string)$e['id'])) === null) continue;
                $z = self::lesen($k, $e);
            }
            if (!isset($z['t2'])) continue;
            // Mitten im Akteneintrag abgebrochen: Er kann schon in der Akte stehen, also nicht noch einmal
            if (isset($z['t2']['schreibt']) && $jetzt - (int)$z['t2']['schreibt'] < \PraxisherzMarke::FRIST) continue;
            if (isset($z['t2']['schreibt']) || $jetzt - (int)$z['t2']['zeit'] > self::T2_TAGE * 86400) { unset($z['t2']); self::merken($k, (string)$e['id'], $z); continue; }
            // Mit einem Aufruf aus der Akte gleich, sonst höchstens alle 30 Minuten (T2med nicht mit Fehlversuchen bedrängen)
            if (Uebertragung::kontextFuer($e, $jetzt) === null && $jetzt - (int)($z['t2']['versuch'] ?? 0) < 1800) continue;
            // Höchstens so oft wie jede andere Ablage; danach steht die Angabe weiter im Verzeichnis, in T2med trägt sie das Praxisteam ein
            $z['t2']['versuche'] = (int)($z['t2']['versuche'] ?? 0) + (Uebertragung::kontextFuer($e, $jetzt) !== null || Uebertragung::ohneAkte($k, $e) !== null ? 1 : 0);
            if ($z['t2']['versuche'] > \PraxisherzMarke::VERSUCHE) { unset($z['t2']); self::merken($k, (string)$e['id'], $z); continue; }
            $z['t2']['versuch'] = $jetzt;
            if (!self::merken($k, (string)$e['id'], $z, (string)$e['daten'])) continue;      // gerade am Knopf
            self::nachT2med($k, $fhir, (string)$e['id'], $jetzt, true);
            $da = Einladungen::eins((string)$e['id']);
            if (!$da || !isset(self::lesen($k, $da)['t2'])) $n++;
        }
        return $n;
    }

    // ---- Speicher ----------------------------------------------------------------------------------------------------------------

    private static function zu(\PraxisherzModul $k, array $z): string { return $k->verschluesseln((string)json_encode($z, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'daten'); }

    private static function lesen(\PraxisherzModul $k, array $e): array {
        if ((string)($e['daten'] ?? '') === '') return [];
        $d = json_decode($k->entschluesseln((string)$e['daten'], 'daten'), true);
        return is_array($d) ? $d : [];
    }

    /** Zustand einer beantworteten Zeile speichern; ohne antwort, meldung und t2 ist sie erledigt und verschwindet. $alt = nur, wenn noch dieser Stand dort steht. */
    private static function merken(\PraxisherzModul $k, string $id, array $z, ?string $alt = null): bool {
        $weg = !isset($z['antwort']) && !isset($z['meldung']) && !isset($z['t2']);
        $s = Speicher::pdo()->prepare(($weg ? 'DELETE FROM einladungen WHERE id = ? AND vertretung = ?' : 'UPDATE einladungen SET daten = ? WHERE id = ?') . ($alt !== null ? ' AND daten = ?' : ''));
        $s->execute([...($weg ? [$id, self::MARKE] : [self::zu($k, $z), $id]), ...($alt !== null ? [$alt] : [])]);
        return $s->rowCount() === 1;
    }

    /** Nicht beantwortete Aufträge zwei Tage nach dem Ablauf löschen (Einladungen::aufraeumen). */
    public static function aufraeumen(int $jetzt): void {
        Speicher::pdo()->prepare("DELETE FROM einladungen WHERE vertretung = ? AND status IN ('abgelaufen', 'zurueckgezogen') AND weg_offen = 0 AND geaendert < ?")->execute([self::MARKE, $jetzt - 2 * 86400]);
    }
}
