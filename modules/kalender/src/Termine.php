<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Termine vergeben, verlegen, absagen, zurückholen und ihren Stand führen. Alles läuft in einem Schritt mit Schreibsperre; die Kästchen (Tabelle zellen)
 * verhindern eine doppelte Vergabe auch dann, wenn zwei im selben Augenblick klicken. Name, Geburtsdatum, Handynummer, Anlasstext, AU und Notiz stehen nur
 * verschlüsselt in der Datenbank. $wer ist immer der Name der Person am Bildschirm.
 */
final class Termine {
    /** Stände, die den Platz belegen und noch offen sind. */
    public const OFFEN = ['halten', 'vorgemerkt', 'gebucht', 'da'];
    /** Verlegen und absagen geht nur, solange der Patient noch nicht da war. */
    private const AENDERBAR = ['vorgemerkt', 'gebucht'];
    /** Klick auf „Ist da“, „Fertig“, „Nicht erschienen“ und zurück: von → erlaubte Ziele. */
    private const WEGE = ['gebucht' => ['da', 'fertig', 'nicht_erschienen'], 'da' => ['fertig', 'gebucht'], 'fertig' => ['da', 'gebucht'], 'nicht_erschienen' => ['gebucht', 'da']];
    public const STAENDE = ['halten' => 'wird gehalten', 'vorgemerkt' => 'vorgemerkt', 'gebucht' => 'vergeben', 'da' => 'ist da', 'fertig' => 'fertig', 'nicht_erschienen' => 'nicht erschienen', 'abgesagt' => 'abgesagt', 'verlegt' => 'verlegt'];
    private const EINSCHIEBEN_TAGE = 366;

    // ---- Vergeben ---------------------------------------------------------------------------------------------------

    /**
     * Termin vergeben. $in: terminart, beginn (Unix) oder tag + uhr („10:05“), patient {nummer, vorname, nachname, geburtsdatum}, handy, Angaben (siehe Angaben::pruefen),
     * einschieben (bewusst auch außerhalb der Terminzeiten oder doppelt), mehr (bewusst trotz Rückfrage: unterbesetzt, Luft oder Höchstzahl), kennung (32 Hex aus dem Formular: derselbe Klick zweimal
     * ergibt nur einen Termin), quelle (Vorgabe team), au_fragen (AU gewünscht, Tage nicht bekannt),
     * schon (die Seite hat seine anderen Termine gezeigt), angebot (true = hält nur eine Zeit für die Warteliste, siehe zugesagt()). Wirft Belegt oder InvalidArgumentException.
     * @return array{id:int, neu:bool, hinweise:list<string>}
     */
    public static function vergeben(\PraxisherzModul $k, array $in, string $wer): array {
        $kennung = is_string($in['kennung'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $in['kennung']) ? $in['kennung'] : bin2hex(random_bytes(16));
        $art = Terminarten::eine(is_string($in['terminart'] ?? null) ? $in['terminart'] : '');
        if (!$art || !(int)$art['aktiv']) throw new \InvalidArgumentException('Bitte eine Terminart wählen.');
        [$tag, $minute] = self::zeitpunkt($in);
        $patient = Angaben::patient(is_array($in['patient'] ?? null) ? $in['patient'] : []);
        $quelle = in_array($in['quelle'] ?? '', ['homepage', 'telefon'], true) ? $in['quelle'] : 'team';
        $a = Angaben::pruefen($in, (string)$art['kennung'], $tag);
        $art['dauer'] = Terminarten::dauer($art, $a['anliegen']);
        $daten = $a['daten'] + Kontakt::angabe($patient, $in['handy'] ?? '', $quelle) + Anruf::angabe($art, $in);
        if (!empty($in['au_fragen']) && $daten['au'] === null) $daten['au_fragen'] = true;             // AU gewünscht, aber ohne Tage: nie erfinden, das Team fragt nach
        $paket = Oeffnung::paket($k);
        // „Fragebogen schicken“ stand im Formular und ist aus: nicht von selbst
        $bogen = empty($in['bogen_frage']) || !empty($in['bogen']); $warten = $k->rueckWarten();
        $hinweise = [];
        if (empty($in['schon']) && ($schon = self::fuerPatient($k, $patient, true))) $hinweise[] = 'Dieser Patient hat schon ' . (count($schon) === 1 ? 'einen Termin' : count($schon) . ' andere Termine') . ': ' . implode(', ', array_map(static fn(array $t): string => Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . ' Uhr (' . $t['art_name'] . ')', $schon)) . '.';
        return Speicher::schreiben(static function () use ($k, $kennung, $art, $tag, $minute, $patient, $quelle, $a, $daten, $paket, $hinweise, $in, $wer, $bogen, $warten): array {
            if ($da = Speicher::zeile('SELECT id, person, tag, beginn, stand FROM termine WHERE kennung = ?', [$kennung])) {
                // Nur derselbe Klick zweimal ist nichts Neues. Wer mit „Zurück“ dasselbe Formular für jemand anderen oder eine andere Zeit abschickt, bekommt einen eigenen Termin.
                if ($da['stand'] !== 'abgesagt' && $da['tag'] === $tag && Zeit::minuteVon((int)$da['beginn']) === $minute && array_intersect_key(self::patientVon($k, (int)$da['person']), $patient) == $patient) return ['id' => (int)$da['id'], 'neu' => false, 'hinweise' => []];
                $kennung = bin2hex(random_bytes(16));
            }
            $platz = self::platz($art, $tag, $minute, $paket, !empty($in['einschieben']), !empty($in['mehr']), 0, self::beiWem($in));
            if ($platz['trotz'] !== '') { $daten['trotz'] = $platz['trotz']; $hinweise[] = 'Eingeschoben trotz: ' . $platz['trotz'] . '.'; }
            $person = self::person($k, $patient);
            $id = self::anlegen($k, $kennung, $art, $tag, $platz, $person, $quelle, $daten, $a['anliegen'], null, 1, ($in['angebot'] ?? null) === true);
            if ($bogen && ($in['angebot'] ?? null) !== true) Terminbogen::vormerken($id, 'team', $warten);
            Speicher::verlauf($k, $id, $person, $platz['eingeschoben'] ? 'eingeschoben' : 'vergeben', $wer);
            return ['id' => $id, 'neu' => true, 'hinweise' => $hinweise];
        });
    }

    /** Tag und Minute aus beginn (Unix) oder tag + uhr. @return array{0:string,1:int} */
    public static function zeitpunkt(array $in): array {
        $b = $in['beginn'] ?? '';
        if (is_int($b) || (is_string($b) && ctype_digit($b) && strlen($b) < 12)) return [Zeit::tagVon((int)$b), Zeit::minuteVon((int)$b)];
        $tag = Zeit::tag($in['tag'] ?? null);
        if ($tag === null || !is_string($in['uhr'] ?? null) || !preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/D', trim($in['uhr']), $m)) throw new \InvalidArgumentException('Bitte Tag und Uhrzeit angeben.');
        return [$tag, (int)$m[1] * 60 + (int)$m[2]];
    }

    /** Gewünschte Person aus dem Feld „bei“, 0 = egal */
    private static function beiWem(array $in): int { return is_scalar($in['bei'] ?? null) && ctype_digit((string)$in['bei']) ? (int)$in['bei'] : 0; }

    /**
     * Platz für einen Termin suchen (in der Schreibsperre). $ohne = eigener Termin beim Verlegen, $person = nur bei ihr (0 = egal). reserve = die Zeit gibt eine andere Terminart ab.
     * @return array{beginn:int, ende:int, eingeschoben:bool, fenster:int, ressourcen:list<array{0:int,1:int}>, trotz:string, reserve:bool}
     */
    private static function platz(array $art, string $tag, int $minute, array $paket, bool $einschieben, bool $mehr, int $ohne = 0, int $person = 0): array {
        $spanne = Frei::spanne($tag, $minute, (int)$art['dauer']);
        if ($spanne === null) throw new Belegt('Diese Uhrzeit gibt es wegen der Zeitumstellung nicht. Bitte eine andere wählen.', false);
        [$beginn, $ende] = $spanne;
        Menue::abgelaufen();
        $grund = 'Diese Zeit gehört nicht zu den Terminzeiten';
        foreach (Frei::tag((string)$art['kennung'], $tag, $paket, $ohne, $person, false, (int)$art['dauer'])['plaetze'] as $p) {
            if ($p['beginn'] !== $beginn) continue;
            if ($p['frei'] || ($p['mehr'] && $mehr)) return ['beginn' => $beginn, 'ende' => $ende, 'eingeschoben' => false, 'fenster' => $p['fenster'], 'ressourcen' => $p['ressourcen'], 'trotz' => '', 'reserve' => $p['geliehen'] !== ''];
            if (!$einschieben) throw new Belegt($p['mehr'] ? Frei::mehrText($p) : 'Diese Zeit ist nicht mehr frei (' . $p['grund'] . ').', !$p['mehr'], $p['mehr']);
            $grund = $p['grund'];
            break;
        }
        if (!$einschieben) throw new Belegt($grund . '.');
        $heute = Zeit::heute();
        if ($tag < $heute || $tag > Zeit::plus($heute, self::EINSCHIEBEN_TAGE)) throw new \InvalidArgumentException('Einschieben geht nur ab heute und höchstens ein Jahr voraus.');
        if ($minute % 5) throw new \InvalidArgumentException('Bitte eine Uhrzeit in 5-Minuten-Schritten.');
        // Eingeschoben: je Gruppe die erste Ressource; belegt werden dort alle Kästchen, die noch frei sind
        $bedarf = Ressourcen::einschieben(Frei::bedarf((string)$art['kennung']), $tag, $minute, $minute + (int)$art['dauer'], $person);
        $wo = Frei::ressourcen($bedarf, Frei::belegt($tag, $ohne), $beginn, $ende, $art) ?? array_map(static fn(array $w): array => [$w[0][0], 0], array_values($bedarf));
        if (!$wo) throw new \InvalidArgumentException('Für diese Terminart ist nichts eingerichtet.');
        $trotz = Oeffnung::grund(Oeffnung::tag($paket, $tag), $minute, $minute + (int)$art['dauer']);
        foreach (Ressourcen::weg(array_column($wo, 0), $tag) as $wer => $weg) if ($trotz === '' && Ressourcen::fehlt($weg, $minute, $minute + (int)$art['dauer'])) $trotz = Ressourcen::nichtDa([$wer]);
        $trotz = $trotz !== '' ? $trotz : Frei::unbesetzt(Frei::kapazitaet($bedarf, $tag), $beginn, $ende);
        return ['beginn' => $beginn, 'ende' => $ende, 'eingeschoben' => true, 'fenster' => 0, 'ressourcen' => $wo, 'trotz' => $trotz, 'reserve' => false];
    }

    /** Termin und Kästchen anlegen (in der Schreibsperre). @param list<int> $anliegen */
    private static function anlegen(\PraxisherzModul $k, string $kennung, array $art, string $tag, array $platz, int $person, string $quelle, array $daten, array $anliegen, ?int $ersetzt = null, int $fassung = 1, bool $angebot = false): int {
        // Bei wem? Das steht an den Kästchen; für „Zurückholen“ nach einer Absage merkt es sich auch der Termin
        $leute = Ressourcen::bedarf((string)$art['kennung'])['personen'];
        unset($daten['bei']);
        if (count($leute) > 1 && ($bei = array_values(array_intersect($leute, array_column($platz['ressourcen'], 0))))) $daten['bei'] = $bei[0];
        try {
            Speicher::tun("INSERT INTO termine(kennung, terminart, tag, beginn, ende, stand, eingeschoben, quelle, person, daten, ersetzt, fassung, vereinbart, fuehrt, reserve) VALUES(?, ?, ?, ?, ?, 'gebucht', ?, ?, ?, ?, ?, ?, ?, 'praxisherz', CAST(? AS INTEGER))",
                [$kennung, $art['kennung'], $tag, $platz['beginn'], $platz['ende'], (int)$platz['eingeschoben'], $quelle, $person, self::zu($k, $daten), $ersetzt, $fassung, Zeit::jetzt(), (int)$platz['reserve']]);
        } catch (\PDOException $e) {
            if (self::doppelt($e)) throw new Belegt('Dieser Termin wurde gerade schon verlegt. Bitte die Liste neu laden.', false);
            throw $e;
        }
        $id = (int)Speicher::pdo()->lastInsertId();
        self::belegen($id, $art, $platz);
        foreach ($anliegen as $a) Speicher::tun('INSERT INTO termin_anliegen(termin, anliegen) VALUES(?, ?)', [$id, $a]);
        if ($ersetzt === null && !$angebot) Terminlink::ueberholt($person, (string)$art['kennung']);
        if (!$angebot) Ausfall::neuerTermin($person, (string)$art['kennung'], $id);
        if ($ersetzt === null && !$angebot) Einladung::gebucht($k, $person, (string)$art['kennung'], $id);
        return $id;
    }

    /** Das Angebot der Warteliste ist zugesagt (in der Schreibsperre): Erst jetzt hat der Patient einen Termin, und ein offener Link oder ein Anruf in der Telefonliste erübrigt sich. */
    public static function zugesagt(int $id): void {
        if (!($t = Speicher::zeile('SELECT person, terminart FROM termine WHERE id = ?', [$id]))) return;
        Terminlink::ueberholt((int)$t['person'], (string)$t['terminart']);
        Ausfall::neuerTermin((int)$t['person'], (string)$t['terminart'], $id);
        Einladung::gebucht(\kal_modul(), (int)$t['person'], (string)$t['terminart'], $id);
        Einladung::zusammen(\kal_modul(), $id, 'Warteliste');
        Terminbogen::vormerken($id, 'team');
    }

    private static function doppelt(\PDOException $e): bool { return ($e->errorInfo[1] ?? 0) === 19; }

    /** Kästchen und Nummer im Zeitraum belegen. Ist ein Kästchen vergeben, scheitert alles – nur Eingeschobenes nimmt sich, was noch frei ist, und was gerade nur am Telefon gewählt wird: Sonst bekäme sie danach noch ein Anrufer. */
    private static function belegen(int $id, array $art, array $platz): void {
        $st = Speicher::pdo()->prepare('INSERT ' . ($platz['eingeschoben'] ? 'OR IGNORE ' : '') . 'INTO zellen(ressource, spur, zelle, art, termin) VALUES(?, ?, ?, ?, ?)');
        try {
            if ($platz['eingeschoben']) foreach ($platz['ressourcen'] as [$r, $s]) Menue::nehmen(array_map(static fn(array $x): array => [$r, $s, $x[0]], Frei::kaestchen($platz['beginn'], $platz['ende'], $art)));
            foreach ($platz['ressourcen'] as [$r, $s]) foreach (Frei::kaestchen($platz['beginn'], $platz['ende'], $art) as [$z, $was]) $st->execute([$r, $s, $z, $was, $id]);
        } catch (\PDOException $e) {
            if (self::doppelt($e)) throw new Belegt('Diese Zeit ist nicht mehr frei (belegt).');
            throw $e;
        }
        if (!$platz['fenster']) return;
        $tag = Zeit::tagVon($platz['beginn']);
        $grenze = Speicher::zeile('SELECT hoechstens FROM fenster_arten WHERE fenster = ? AND terminart = ?', [$platz['fenster'], $art['kennung']])['hoechstens'] ?? null;
        if ($grenze === null) return;
        $weg = array_map('intval', array_column(Speicher::zeilen('SELECT nr FROM kontingent WHERE fenster = ? AND tag = ? AND terminart = ?', [$platz['fenster'], $tag, $art['kennung']]), 'nr'));
        // Kleinste freie Nummer; ist keine mehr da, hat das Team bewusst mehr vergeben: ohne Nummer, die Kästchen schützen trotzdem
        for ($nr = 1; $nr <= (int)$grenze; $nr++) if (!in_array($nr, $weg, true)) { Speicher::tun('INSERT INTO kontingent(fenster, tag, terminart, nr, termin) VALUES(?, ?, ?, ?, ?)', [$platz['fenster'], $tag, $art['kennung'], $nr, $id]); return; }
    }

    /** Kam der Termin von der Homepage, darf auch sie die Zeit wieder vergeben (Feld „frei“ in soll.json); $frei = 2: erst mit den nächsten getauschten (OnlineSoll). */
    private static function freigeben(int $id, int $frei = 1): void {
        Speicher::tun("UPDATE online_eingang SET frei = ? WHERE termin = ? AND art = 'buchung' AND frei <> 1", [$frei, $id]);
        Speicher::tun('DELETE FROM zellen WHERE termin = ?', [$id]);
        Speicher::tun('DELETE FROM kontingent WHERE termin = ?', [$id]);
    }

    /** Person finden oder anlegen; wiedergefunden wird nur über Prüfwerte. */
    public static function person(\PraxisherzModul $k, array $p): int {
        [$n, $g] = self::pruefwerte($k, $p);
        $da = $n !== null ? Speicher::zeile('SELECT id FROM personen WHERE nummer_hash = ?', [$n]) : ($g !== null ? Speicher::zeile('SELECT id FROM personen WHERE name_hash = ? AND nummer_hash IS NULL ORDER BY id LIMIT 1', [$g]) : null);
        $daten = $k->verschluesseln((string)json_encode($p, JSON_UNESCAPED_UNICODE), 'termin');
        // Dieselbe Patientennummer mit anderem Geburtsdatum ist jemand anderes: Sein Name darf nicht an den schon vergebenen Terminen landen
        if ($da && $n !== null && $p['geburtsdatum'] !== '' && !in_array(self::patientVon($k, (int)$da['id'])['geburtsdatum'], ['', $p['geburtsdatum']], true)) {
            Speicher::tun('UPDATE personen SET nummer_hash = NULL WHERE id = ?', [$da['id']]);
            $da = null;
        }
        if ($da) { Speicher::tun('UPDATE personen SET name_hash = ?, daten = ?, zuletzt = ? WHERE id = ?', [$g, $daten, Zeit::heute(), $da['id']]); return (int)$da['id']; }
        Speicher::tun('INSERT INTO personen(nummer_hash, name_hash, daten, zuletzt) VALUES(?, ?, ?, ?)', [$n, $g, $daten, Zeit::heute()]);
        return (int)Speicher::pdo()->lastInsertId();
    }

    // ---- Selbst gebucht ---------------------------------------------------------------------------------------------

    /**
     * Hat der Patient selbst gebucht, auf der Homepage oder am Telefonmenü? Dann ist die Nummer ungeprüft, und Nachrichten gehen nie still an eine andere. Verlegt das Team den Termin, bleibt das so.
     * $t = Zeile aus termine oder Termine::eins()
     */
    public static function selbstGebucht(array $t): bool { return ($t['quelle'] ?? '') === 'homepage' || !empty($t['menue']); }

    /**
     * Am Telefonmenü gebuchter Termin (in der Schreibsperre von MenueAuftrag). $z = Zeile aus menue, deren Kästchen und Nummer diesem Anruf gerade gehören. Den Namen gibt es nur auf Band, das Team ordnet
     * ihn zu (MenuePatient); die Rufnummer ist ungeprüft. Fehlt ein Kästchen, wird nie eingeschoben: Belegt, und alles bleibt, wie es war.
     * @return array{id:int, sms:bool} sms = eine Bestätigung ist vorgemerkt
     */
    public static function menue(\PraxisherzModul $k, array $z, string $nummer, string $vorgang): array {
        $art = Terminarten::eine((string)$z['terminart']) ?? throw new Belegt('Terminart fehlt.');
        [$beginn, $ende, $tag] = [(int)$z['beginn'], (int)$z['ende'], (string)$z['tag']];
        $handy = \PraxisherzModul::handy($nummer);
        $daten = ['anlass' => '', 'beratung' => false, 'rezept' => false, 'au' => null, 'notiz' => '', 'handy' => $handy, 'handy_von' => $handy === '' ? '' : 'patient', 'rueckruf' => $handy === '' ? $nummer : ''];
        $viele = self::mitNummer($k, $handy) >= self::NUMMER_MAX;
        $person = self::person($k, self::OHNE);
        $kennung = bin2hex(random_bytes(16));
        $id = self::anlegen($k, $kennung, $art, $tag, ['beginn' => $beginn, 'ende' => $ende, 'eingeschoben' => false, 'fenster' => 0, 'ressourcen' => [], 'reserve' => (int)$z['fenster'] < 0], $person, 'telefon', $daten, []);
        Speicher::tun('UPDATE termine SET menue = 1, link_hash = ?, link_kennung = ? WHERE id = ?', [hash('sha256', self::absageCode($k, $kennung)), $kennung, $id]);
        if (!self::ausAngebot($id, $art, $z, $beginn, $ende, false)) throw new Belegt('Diese Zeit ist nicht mehr frei.');
        self::beiMerken($k, $id);
        Speicher::verlauf($k, $id, $person, self::AM_TELEFON, 'Patient');
        Anliegen::verbinden($vorgang, $id, '');
        foreach (['telefon', ...($viele ? ['viele'] : [])] as $g) Klaeren::melden($g, $id);
        $sms = $handy !== '' && $k->nachrichtenBereit()['sms'];
        if ($sms) Nachricht::vormerken($id, 'neu', 'Telefon');
        Terminbogen::vormerken($id, 'telefon');
        return ['id' => $id, 'sms' => $sms];
    }

    /** AU gewünscht, Tage nicht bekannt (in der Schreibsperre): Das Team fragt nach. Steht am Termin schon etwas dazu, bleibt es. */
    public static function auErfragen(\PraxisherzModul $k, int $id, string $was, string $wer): void {
        $t = Speicher::zeile("SELECT person, daten FROM termine WHERE id = ? AND stand = 'gebucht'", [$id]);
        $daten = $t ? self::auf($k, (string)$t['daten']) : [];
        if (!$daten || !empty($daten['au']) || !empty($daten['au_fragen'])) return;                    // nicht lesbar: nie überschreiben
        Speicher::tun('UPDATE termine SET daten = ?, fassung = fassung + 1 WHERE id = ?', [self::zu($k, ['au_fragen' => true] + $daten), $id]);
        Speicher::verlauf($k, $id, (int)$t['person'], $was, $wer);
    }

    /** Steht im Verlauf, wenn ein Anrufer am Telefonmenü gebucht hat. */
    public const AM_TELEFON = 'am Telefon gebucht';
    /** Patient eines Termins vom Telefonmenü, solange ihn niemand zugeordnet hat */
    private const OHNE = ['nummer' => '', 'vorname' => '', 'nachname' => Angaben::OHNE_NAMEN, 'geburtsdatum' => ''];

    /** Gehörte der Termin bisher jemand anderem als jetzt? Vorher ohne Patienten: nein. Mit Patientennummern entscheiden diese; sonst genügt gleicher Name oder gleiches Geburtsdatum als Berichtigung derselben Angaben. */
    private static function anderer(array $a, array $b): bool {
        if (in_array(Angaben::OHNE_NAMEN, [$a['nachname'], $b['nachname']], true)) return $a['nachname'] !== Angaben::OHNE_NAMEN;
        $n = static fn(array $p): string => ltrim((string)$p['nummer'], '0');
        if ($n($a) !== '' && $n($b) !== '') return $n($a) !== $n($b);
        $name = static fn(array $p): string => mb_strtolower(trim($p['vorname'] . ' ' . $p['nachname']));
        return $name($a) !== $name($b) && ($a['geburtsdatum'] === '' || $a['geburtsdatum'] !== $b['geburtsdatum']);
    }

    /**
     * Patienten eines Termins vom Telefonmenü zuordnen, null = Zuordnung aufgehoben (in der Schreibsperre von MenuePatient). Ins Verzeichnis geht nichts. Auch ein inzwischen abgesagter Termin bekommt den Namen.
     * @param array{nummer:string, vorname:string, nachname:string, geburtsdatum:string}|null $patient
     */
    public static function zuordnen(\PraxisherzModul $k, int $id, ?array $patient, string $wer): void {
        $t = Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$id]);
        if (!$t) return;
        $daten = self::auf($k, (string)$t['daten']);
        $handy = (string)($daten['handy'] ?? '');
        $sicher = $patient && $handy !== '' && \PraxisherzPatienten::seine(Kontakt::eintrag($patient), $handy);
        // Hat das Team die Nummer selbst geändert, bleibt sie seine
        if ($handy !== '' && ($daten['handy_von'] ?? '') !== 'team') $daten['handy_von'] = $sicher ? 'verzeichnis' : 'patient';
        $offen = in_array($t['stand'], self::OFFEN, true);
        Ausfall::neuZurueck($id);                                                                    // galt er bisher als neuer Termin eines anderen, stimmt das nicht mehr
        $doppelt = $patient && $offen && array_filter(self::fuerPatient($k, $patient, true), static fn(array $x): bool => $x['id'] !== $id);
        $person = self::person($k, $patient ?? self::OHNE);
        Speicher::tun('UPDATE termine SET person = ?, daten = ?, sicher = ?, fassung = fassung + 1 WHERE id = ?', [$person, self::zu($k, $daten), (int)$sicher, $id]);
        Speicher::tun('UPDATE verlauf SET person = ? WHERE termin = ?', [$person, $id]);
        Speicher::verlauf($k, $id, $person, $patient ? 'Patient zugeordnet' : 'Zuordnung aufgehoben', $wer);
        Klaeren::erledigtZu($id, ['telefon', 'doppelt', 'regel'], $wer);
        if (!$patient && $offen) Klaeren::melden('telefon', $id);
        if ($doppelt) Klaeren::melden('doppelt', $id);
        if ($patient && $offen) Regeln::gebucht($k, $id);
        $anderer = self::anderer(self::patientVon($k, (int)$t['person']), $patient ?? self::OHNE);
        $eingeladen = $anderer && Einladung::loesen($id);
        Laborwunsch::zugeordnet($id, self::patientVon($k, (int)$t['person']), $patient ?? self::OHNE);
        if ($anderer) Mehrere::trennen($id);
        if ($patient || $anderer) Terminbogen::zugeordnet($id, ($patient['nummer'] ?? '') !== '', $anderer, Terminbogen::quelle((string)$t['quelle']));
        if ($patient && $offen) { Terminlink::ueberholt($person, (string)$t['terminart']); Ausfall::neuerTermin($person, (string)$t['terminart'], $id); Einladung::gebucht($k, $person, (string)$t['terminart'], $id); Einladung::zusammen($k, $id, $wer); }
        if ($eingeladen && $offen) Terminbogen::vormerken($id, Terminbogen::quelle((string)$t['quelle']));      // für ihn gilt, was ohne die Einladung gegolten hätte
    }

    // ---- Von der Homepage -------------------------------------------------------------------------------------------

    /**
     * Online gebuchter Termin (in der Schreibsperre von OnlineEingang::annehmen). Er wird nie abgewiesen: Ungültige Einzelangaben fallen weg, Auffälliges steht unter „Bitte klären“,
     * nach außen ist alles gleich. $z = Zeile aus online mit den Kästchen der Zeit, null = die Zeit gehört der Homepage nicht mehr (dann eingeschoben).
     * $link = Zeile aus terminlinks, wenn über einen Terminlink gebucht wurde: Dann steht der Patient fest, und seine Angaben kommen von dort statt aus $d. Ins Verzeichnis geht nichts. @param array<string,mixed> $d Klartext der Buchung @return int Nummer des Termins
     */
    public static function online(\PraxisherzModul $k, array $d, string $buchung, ?array $z, int $beginn, ?array $link = null, int $eingang = 0): int {
        $art = Terminarten::eine((string)($z['terminart'] ?? $link['terminart'] ?? Online::art())) ?? throw new \RuntimeException('Terminart fehlt.');
        $beginn = $z ? (int)$z['beginn'] : $beginn; $ende = $z ? (int)$z['ende'] : $beginn + (int)$art['dauer'] * 60;
        $tag = Zeit::tagVon($beginn);
        [$patient, $daten, $anliegen] = $link ? Terminlink::angaben($k, $link) : Angaben::online($d, (string)$art['kennung'], $tag);
        if (!$link && ($laut = Besuch::angabe($d, Zeit::tagVon($eingang ?: Zeit::jetzt())))) $daten['laut'] = $laut;
        $e = Kontakt::eintrag($patient);
        $n = ltrim((string)($e['nummer'] ?? ''), '0');
        // Nur wer Name, Geburtsdatum und die hinterlegte Nummer kennt, gilt als dieser Patient
        $sicher = $e !== null && $daten['handy'] !== '' && \PraxisherzPatienten::seine($e, $daten['handy']);
        if ($sicher && preg_match('/^[1-9][0-9]{0,11}$/D', $n)) $patient['nummer'] = $n;
        $daten['handy_von'] = $daten['handy'] === '' ? '' : ($sicher ? 'verzeichnis' : ($link ? 'team' : 'patient'));
        $gruende = array_keys(array_filter(['angaben' => $patient['nachname'] === Angaben::OHNE_NAMEN, // Bei der Erstvorstellung ist das der gewöhnliche Fall: Am Termin steht dann ruhig „Neuer Patient“
            'unbekannt' => !$link && !(int)$art['neu'] && $e === null && $patient['nachname'] !== Angaben::OHNE_NAMEN && \PraxisherzPatienten::verzeichnis() !== null,
            'doppelt' => $doppelt = (bool)self::seitAbsage(array_filter(self::fuerPatient($k, $patient, true), static fn(array $t): bool => !$link || $t['terminart'] === $art['kennung']), $link ? self::absageZum((int)$link['id']) : 0), 'viele' => !$link && !$doppelt && self::mitNummer($k, $daten['handy']) >= self::NUMMER_MAX, 'link' => !$doppelt && ($link['galt'] ?? true) === false, 'ohne_sms' => $daten['handy'] === '', 'spaet' => $beginn <= Zeit::jetzt()]));
        $person = self::person($k, $patient);
        $id = self::anlegen($k, $buchung, $art, $tag, ['beginn' => $beginn, 'ende' => $ende, 'eingeschoben' => false, 'fenster' => 0, 'ressourcen' => [], 'reserve' => (int)($z['fenster'] ?? 0) < 0], $person, 'homepage', $daten, $anliegen);
        Speicher::tun('UPDATE termine SET sicher = ?, link_hash = ?, link_kennung = ? WHERE id = ?', [(int)$sicher, hash('sha256', self::absageCode($k, $buchung)), $buchung, $id]);
        if (!self::ausAngebot($id, $art, $z, $beginn, $ende)) $gruende[] = 'platz';
        self::beiMerken($k, $id);
        Speicher::verlauf($k, $id, $person, 'online gebucht', 'Patient');
        // Eine Nummer, die nicht zum Patienten gehört, bekommt nur wenige Bestätigungen am Tag: Eingetippt haben kann sie jeder. Nach außen ist die Antwort gleich, das Team sieht es.
        $nummer = $daten['handy'] !== '' ? Nachricht::nummer($k, $daten['handy']) : '';
        if ($oft = $nummer !== '' && !$sicher && !$link && Nachricht::anNummer($nummer) >= Nachricht::JE_NUMMER) $gruende[] = 'oft';
        foreach ($gruende as $g) Klaeren::melden($g, $id);
        Regeln::gebucht($k, $id);
        if ($nummer !== '' && !$oft) Nachricht::vormerken($id, 'neu', nummer: $nummer);
        Einladung::zusammen($k, $id, 'Patient');                                                      // die Voruntersuchung hat das Team vielleicht schon vergeben
        Terminbogen::vormerken($id, 'online');                                                        // geht erst nach dieser Schreibsperre hinaus
        return $id;
    }

    /** Die Kästchen einer online angebotenen oder am Telefon gehaltenen Zeit gehen auf den Termin über. false = eines fehlte: Jetzt ist er eingeschoben und nimmt, was noch frei ist (ohne $einschieben geschieht nichts weiter). */
    private static function ausAngebot(int $id, array $art, ?array $z, int $beginn, int $ende, bool $einschieben = true): bool {
        $tag = Zeit::tagVon($beginn);
        $zellen = $z ? (array)json_decode((string)$z['zellen'], true) : [];
        $ganz = $zellen !== [];
        foreach ($zellen as [$r, $s, $nr, $was]) if (!Speicher::tun('UPDATE zellen SET art = ?, termin = ? WHERE ressource = ? AND spur = ? AND zelle = ? AND termin IS NULL', [$was, $id, $r, $s, $nr])) $ganz = false;
        if ($z && (int)$z['kontingent']) Speicher::tun('UPDATE kontingent SET termin = ? WHERE fenster = ? AND tag = ? AND terminart = ? AND nr = ? AND termin IS NULL', [$id, $z['fenster'], $tag, $z['terminart'], $z['kontingent']]);
        if ($ganz || !$einschieben) return $ganz;
        Speicher::tun('UPDATE termine SET eingeschoben = 1 WHERE id = ?', [$id]);
        $bedarf = Ressourcen::einschieben(Frei::bedarf((string)$art['kennung']), $tag, $m = Zeit::minuteVon($beginn), $m + intdiv($ende - $beginn, 60));
        self::belegen($id, $art, ['beginn' => $beginn, 'ende' => $ende, 'eingeschoben' => true, 'fenster' => 0, 'ressourcen' => Frei::ressourcen($bedarf, Frei::belegt($tag, $id), $beginn, $ende, $art) ?? array_map(static fn(array $w): array => [$w[0][0], 0], array_values($bedarf))]);
        return false;
    }

    /** Bei wem ist dieser Termin? Angelegt ohne Kästchen (von der Homepage), merkt er es sich erst jetzt, für „Zurückholen“ nach einer Absage. */
    private static function beiMerken(\PraxisherzModul $k, int $id): void {
        $t = (array)Speicher::zeile('SELECT terminart, tag, daten FROM termine WHERE id = ?', [$id]);
        $wer = count(Ressourcen::bedarf((string)$t['terminart'])['personen']) > 1 ? Ressourcen::jeTermin((string)$t['tag'])[$id]['id'] ?? 0 : 0;
        if ($wer) Speicher::tun('UPDATE termine SET daten = ? WHERE id = ?', [self::zu($k, ['bei' => $wer] + self::auf($k, (string)$t['daten'])), $id]);
    }

    /**
     * Verschiebt ein Patient über den Link, bleibt er bei derselben Person, wenn sie zur neuen Zeit auch da und frei ist: Ihre Kästchen kommen an die Stelle der angebotenen.
     * @param array<string,mixed> $z Zeile aus online @return array<string,mixed> dieselbe Zeile, zellen = was der Termin belegen soll
     */
    private static function beiDerselben(\PraxisherzModul $k, array $art, array $z, int $person): array {
        $alt = (array)json_decode((string)$z['zellen'], true);
        [$beginn, $ende, $tag] = [(int)$z['beginn'], (int)$z['ende'], (string)$z['tag']];
        if (!$alt || in_array($person, array_column($alt, 0), true) || !in_array($person, Ressourcen::bedarf((string)$art['kennung'])['personen'], true)) return $z;
        if (!array_filter(Frei::tag((string)$art['kennung'], $tag, Oeffnung::paket($k), 0, $person)['plaetze'], static fn(array $p): bool => $p['beginn'] === $beginn && $p['ende'] === $ende && $p['offen'])) return $z;
        $belegt = Frei::belegt($tag);
        foreach ($alt as [$r, $s, $nr]) unset($belegt["$r.$s.$nr"]);
        $wo = Frei::ressourcen(Frei::nur(Frei::bedarf((string)$art['kennung']), [$person]), $belegt, $beginn, $ende, $art);
        if (!$wo) return $z;
        foreach ($alt as [$r, $s, $nr]) if (!Speicher::tun('DELETE FROM zellen WHERE ressource = ? AND spur = ? AND zelle = ? AND termin IS NULL', [$r, $s, $nr])) return $z;
        $neu = [];
        foreach ($wo as [$r, $s]) foreach (Frei::kaestchen($beginn, $ende, $art) as [$nr, $was]) { Speicher::tun("INSERT INTO zellen(ressource, spur, zelle, art) VALUES(?, ?, ?, 'homepage')", [$r, $s, $nr]); $neu[] = [$r, $s, $nr, $was]; }
        return ['zellen' => json_encode($neu)] + $z;
    }

    /** So viele offene, selbst gebuchte Termine mit derselben Handynummer sind noch normal (Eltern mit Kindern); ab dem nächsten schaut das Team nach. Nach außen ändert sich nichts. */
    private const NUMMER_MAX = 2;

    private static function mitNummer(\PraxisherzModul $k, string $handy): int {
        if ($handy === '') return 0;
        return count(array_filter(Speicher::zeilen("SELECT daten FROM termine WHERE (quelle = 'homepage' OR menue = 1) AND stand IN ('vorgemerkt', 'gebucht') AND ende > ?", [Zeit::jetzt()]), static fn(array $t): bool => (self::auf($k, (string)$t['daten'])['handy'] ?? '') === $handy));
    }

    /** Code im Absagelink der SMS (22 Zeichen); er steht nirgends, in der Datenbank liegt nur sein Prüfwert. */
    public static function absageCode(\PraxisherzModul $k, string $kennung): string { return rtrim(strtr(base64_encode(substr(hash_hmac('sha256', 'absage|' . $kennung, Speicher::geheim($k, 'absage_schluessel'), true), 0, 16)), '+/', '-_'), '='); }

    /** Link für eine SMS des Teams (in der Schreibsperre): Hat der Termin noch keinen, entsteht er aus seiner Kennung; ein vorhandener bleibt, damit auch frühere SMS gelten. $neu = nach einer Absage der Praxis. */
    public static function linkGeben(\PraxisherzModul $k, int $id, bool $neu = false): void {
        $t = Speicher::zeile('SELECT kennung FROM termine WHERE id = ? AND link_hash IS NULL AND stand IN ' . ($neu ? "('abgesagt')" : "('vorgemerkt', 'gebucht')"), [$id]);
        if ($t) Speicher::tun('UPDATE termine SET link_hash = ?, link_kennung = ? WHERE id = ?', [hash('sha256', self::absageCode($k, (string)$t['kennung'])), $t['kennung'], $id]);
    }

    /**
     * Absage über den Link der SMS (in der Schreibsperre); $eingang = wann sie auf dem Webspace ankam. Passt der Code nicht oder war der Termin da schon vorbei, geschieht nichts.
     * War der Praxisserver aus, zählt sie auch nachträglich: Der Patient hat rechtzeitig abgesagt und ist nicht „nicht erschienen“. @return int|null abgesagter Termin
     */
    public static function absagenPerLink(\PraxisherzModul $k, string $code, int $eingang = 0): ?int {
        $eingang = $eingang ?: Zeit::jetzt();
        $t = preg_match('/^[A-Za-z0-9_-]{22}$/D', $code) ? Speicher::zeile("SELECT * FROM termine WHERE link_hash = ? AND stand IN ('vorgemerkt', 'gebucht', 'nicht_erschienen') AND beginn > CAST(? AS INTEGER)", [hash('sha256', $code), $eingang]) : null;
        if (!$t) return null;
        $id = (int)$t['id'];
        if ($t['stand'] === 'nicht_erschienen') { Speicher::tun("UPDATE termine SET stand = 'gebucht' WHERE id = ?", [$id]); Zaehler::weg((string)$t['kennung'], 'nicht_erschienen'); }
        $davor = Mehrere::mitDavor($id);
        foreach ([$id, ...$davor] as $x) self::absagen($k, $x, 'Patient', null, 'per Link abgesagt');      // die Blutabnahme vor dem Termin entfällt mit ihm
        // Ohne Zusatz im Link (älteres Plugin, E-Mail an jemanden ohne SMS) stand dort keine Warnung: Dann zählt es nicht
        if (Aenderlink::lang() && Kontakt::antwort((array)self::eins($k, $id)) !== '') Zaehler::eintragen($t, 'abgesagt_kurz', $eingang);
        if ((int)$t['ende'] > Zeit::jetzt()) self::bestaetigen($k, $id, 'absage');
        return $id;
    }

    /** Steht im Verlauf, wenn der Patient in der Praxis abgesagt hat, zum Beispiel am Telefon */
    public const WUNSCH = 'auf Wunsch abgesagt';

    /** Hat der Patient diesen Termin selbst abgesagt, am Telefon oder über den Link? Dann ruft ihn niemand an, und keine Nachricht bittet ihn um eine neue Zeit. */
    public static function aufWunsch(int $id): bool {
        return in_array(Speicher::zeile("SELECT was FROM verlauf WHERE termin = ? AND was IN ('abgesagt', 'allen abgesagt', 'per Link abgesagt', '" . self::WUNSCH . "', 'zurückgenommen') ORDER BY id DESC LIMIT 1", [$id])['was'] ?? '', [self::WUNSCH, 'per Link abgesagt'], true);
    }

    /**
     * Termin, für den dieser Code gerade gilt: vergeben oder von der PRAXIS abgesagt. null = Code unbekannt, der Patient hat selbst abgesagt, die Vergabe wurde gleich zurückgenommen
     * oder er war schon da. @return array<string,mixed>|null Zeile aus termine
     */
    public static function zumLink(string $code): ?array {
        $t = preg_match('/^[A-Za-z0-9_-]{22}$/D', $code) ? Speicher::zeile("SELECT * FROM termine WHERE link_hash = ? AND stand IN ('vorgemerkt', 'gebucht', 'abgesagt')", [hash('sha256', $code)]) : null;
        if (!$t || $t['stand'] !== 'abgesagt') return $t;
        $was = Speicher::zeile("SELECT was FROM verlauf WHERE termin = ? AND was IN ('abgesagt', 'allen abgesagt', 'per Link abgesagt', '" . self::WUNSCH . "', 'zurückgenommen') ORDER BY id DESC LIMIT 1", [$t['id']])['was'] ?? '';
        return in_array($was, ['abgesagt', 'allen abgesagt'], true) ? $t : null;
    }

    /**
     * Der Patient hat über seinen Link eine andere Zeit gewählt (in der Schreibsperre von OnlineEingang::annehmen; ob er darf, prüft Verschieben). $alt = Zeile aus termine, $z = Zeile
     * aus online mit den Kästchen der neuen Zeit. $neu = Die Praxis hatte abgesagt: Der Termin entsteht neu, auch wenn die Zeit der Homepage nicht mehr gehört (dann eingeschoben).
     * Person, Anlass, Angaben, das Anliegen im Telefon und der Link gehen mit. @return int Nummer des neuen Termins
     */
    public static function verschiebenPerLink(\PraxisherzModul $k, array $alt, ?array $z, int $beginn, string $buchung, bool $neu = false): int {
        $id = (int)$alt['id'];
        $art = Terminarten::eine((string)$alt['terminart']) ?? throw new \RuntimeException('Terminart fehlt.');
        $ende = $z ? (int)$z['ende'] : $beginn + (int)$art['dauer'] * 60;
        $daten = Angaben::auNeu(self::auf($k, (string)$alt['daten']), $tag = Zeit::tagVon($beginn));
        unset($daten['trotz']);
        $wer = $neu ? (int)($daten['bei'] ?? 0) : (int)(Ressourcen::jeTermin((string)$alt['tag'])[$id]['id'] ?? 0);
        if (!$neu) {
            // Bis zur nächsten Viertelstunde sieht die Homepage auch die alte Zeit wie eine gebuchte (OnlineSoll::getauscht)
            Speicher::tun("UPDATE online SET bleibt = 1 WHERE stand = 'gebucht' AND platz IN (SELECT platz FROM online_eingang WHERE termin = ? AND art = 'buchung')", [$id]);
            self::freigeben($id, 2);
        }
        // Hat er nach der Absage schon einen anderen bekommen, zum Beispiel am Telefon, sieht das Team nach
        if ($z && $wer) $z = self::beiDerselben($k, $art, $z, $wer);
        $doppelt = $neu && self::seitAbsage(self::fuerPatient($k, self::patientVon($k, (int)$alt['person']), true), $id);
        Speicher::tun("UPDATE termine SET stand = 'verlegt' WHERE id = ?", [$id]);
        $nach = self::anlegen($k, $buchung, $art, $tag, ['beginn' => $beginn, 'ende' => $ende, 'eingeschoben' => false, 'fenster' => 0, 'ressourcen' => [], 'reserve' => (int)($z['fenster'] ?? 0) < 0], (int)$alt['person'], (string)$alt['quelle'], $daten, self::anliegenVon($id), $id, (int)$alt['fassung'] + 1);
        Speicher::tun('UPDATE termine SET sicher = ?, menue = ?, geaendert = ? WHERE id = ?', [(int)$alt['sicher'], (int)$alt['menue'], (int)$alt['geaendert'] + ($neu ? 0 : 1), $nach]);
        self::nachziehen($alt, $nach, $tag);
        if ($alt['verbund'] !== null && Mehrere::hinweise($nach)) Klaeren::melden('abstand', $nach);
        Nachricht::anhalten($k, $id);
        if ($neu) Terminlink::ueberholt((int)$alt['person'], (string)$alt['terminart']);             // stand in der Absage, die nicht mehr hinausgeht, ein Terminlink, gilt auch er nicht mehr
        if ($doppelt) Klaeren::melden('doppelt', $nach);
        if (!self::ausAngebot($nach, $art, $z, $beginn, $ende)) Klaeren::melden('platz', $nach);
        self::beiMerken($k, $nach);
        $anders = $wer && (Ressourcen::jeTermin($tag)[$nach]['id'] ?? $wer) !== $wer ? ' bei ' . implode('', Ressourcen::namen([$wer])) : '';
        Speicher::verlauf($k, $nach, (int)$alt['person'], 'verlegt', 'Patient', ($neu ? 'per Link neu gewählt' : 'per Link verschoben') . ', vorher ' . Zeit::kurz((string)$alt['tag']) . ' ' . Zeit::uhrVon((int)$alt['beginn']) . $anders);
        self::bestaetigen($k, $nach, $neu ? 'neu' : 'verlegt');
        return $nach;
    }

    /** SMS nach einem Wunsch von der Homepage vormerken, wenn es eine Nummer dafür gibt. Wartet für denselben Stand schon eine, genügt sie: Zwei Fenster ergeben eine SMS. */
    public static function bestaetigen(\PraxisherzModul $k, int $id, string $art): void {
        $t = self::eins($k, $id);
        if ($t && Kontakt::antwort($t) !== '' && !Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND fassung = CAST(? AS INTEGER) AND stand = 'wartet' AND job = '' AND ab > 0 AND takt = 'online' AND klaerung = 0", [$id, $t['fassung']])) Nachricht::vormerken($id, $art);
    }

    /** Termin, in dessen Absage dieser Terminlink stand; 0 = keiner */
    private static function absageZum(int $link): int { return (int)(Speicher::zeile('SELECT x.termin FROM ausfall_termine x JOIN nachrichten n ON n.id = x.nachricht WHERE n.link = ? AND x.behalten = 0 ORDER BY n.id DESC LIMIT 1', [$link])['termin'] ?? 0); }

    /**
     * Nur die Termine, die der Patient erst nach dieser Absage bekam: Was er vorher schon hatte (die übrigen einer Reihe, ein Telefontermin nächste Woche), ist kein doppelter. Verlegt zählt nicht als neu,
     * der Ersatz für einen anderen abgesagten auch nicht. $abgesagt = 0: alle. @param array<array<string,mixed>> $termine Termine::eins() @return list<array<string,mixed>>
     */
    private static function seitAbsage(array $termine, int $abgesagt): array {
        if (!$abgesagt) return array_values($termine);
        $ab = Speicher::zahl("SELECT COALESCE(MAX(id), 0) FROM verlauf WHERE termin = ? AND was IN ('abgesagt', 'allen abgesagt')", [$abgesagt]);
        return array_values(array_filter($termine, static fn(array $t): bool => Speicher::zahl('SELECT COUNT(*) FROM ausfall_termine WHERE neu = ? AND termin <> ?', [$t['id'], $abgesagt]) === 0
            && Speicher::zahl('WITH RECURSIVE vor(id) AS (SELECT CAST(? AS INTEGER) UNION SELECT t.ersetzt FROM vor JOIN termine t ON t.id = vor.id WHERE t.ersetzt IS NOT NULL) SELECT MIN(v.id) FROM verlauf v JOIN vor ON vor.id = v.termin', [$t['id']]) > $ab));
    }

    /** @return list<int> Anlässe eines Termins */
    public static function anliegenVon(int $id): array { return array_map('intval', array_column(Speicher::zeilen('SELECT anliegen FROM termin_anliegen WHERE termin = ?', [$id]), 'anliegen')); }

    /** Was am Termin hängt, folgt ihm: Anliegen im Telefon, Link, offene Klärfälle, zugehörige Termine; am selben Tag weiß der Patient vom Verzug schon. */
    private static function nachziehen(array $alt, int $neu, string $tag): void {
        Speicher::tun('UPDATE vorgaenge SET termin = ? WHERE termin = ?', [$neu, $alt['id']]);
        Speicher::tun('UPDATE menue SET termin = ? WHERE termin = ?', [$neu, $alt['id']]);
        self::linkUmziehen((int)$alt['id'], $neu);
        Klaeren::umziehen((int)$alt['id'], $neu);
        Mehrere::umziehen((int)$alt['id'], $neu);
        Terminbogen::umziehen((int)$alt['id'], $neu);
        Akte::umziehen((int)$alt['id'], $neu);
        Speicher::tun('DELETE FROM klaeren_lassen WHERE termin = ?', [$alt['id']]);                  // „So lassen“ galt der alten Zeit
        if ($tag === $alt['tag']) Speicher::tun('UPDATE OR REPLACE verzug_info SET termin = ? WHERE termin = ?', [$neu, $alt['id']]);
    }

    /** Prüfwerte für Patientennummer und für Name + Geburtsdatum (null = Angabe fehlt). @return array{0:?string,1:?string} */
    private static function pruefwerte(\PraxisherzModul $k, array $p): array {
        \PraxisherzPatienten::verzeichnis();
        $teile = class_exists('Praxisherz\\Core\\Verzeichnis', false) ? \Praxisherz\Core\Verzeichnis::namensTeile((string)$p['vorname'], (string)$p['nachname']) : [mb_strtolower($p['vorname'] . ' ' . $p['nachname'])];
        return [$p['nummer'] !== '' ? Speicher::pruefwert($k, 'nummer|' . ltrim((string)$p['nummer'], '0')) : null,
            $p['geburtsdatum'] !== '' && $teile ? Speicher::pruefwert($k, 'name|' . implode(' ', $teile) . '|' . $p['geburtsdatum']) : null];
    }

    /** Nummern der Personen zu diesem Patienten: über die Patientennummer, ohne sie über Name und Geburtsdatum. @return list<int> */
    public static function personenVon(\PraxisherzModul $k, array $patient): array {
        [$n, $g] = self::pruefwerte($k, $patient + ['nummer' => '', 'vorname' => '', 'nachname' => '', 'geburtsdatum' => '']);
        return array_map('intval', array_column($n !== null ? Speicher::zeilen('SELECT id FROM personen WHERE nummer_hash = ?', [$n]) : ($g !== null ? Speicher::zeilen('SELECT id FROM personen WHERE name_hash = ?', [$g]) : []), 'id'));
    }

    // ---- Verlegen, absagen, zurückholen -----------------------------------------------------------------------------

    /**
     * Auf eine andere Zeit verlegen, auch überlappend mit der alten: alte Kästchen frei und neue belegt in einem Schritt; klappt es nicht, bleibt alles beim Alten.
     * $in: beginn oder tag + uhr, einschieben, mehr, fassung (Stand der Anzeige; hat inzwischen jemand geändert, geschieht nichts), reihe (einer von mehreren, Mehrere::verlegen).
     * Es gilt die heutige Dauer der Terminart oder des Anlasses. Ein AU-Wunsch, der zum neuen Tag nicht mehr passt, fällt weg und wird als Hinweis genannt.
     * @return array{id:int, hinweise:list<string>} id = neuer Termin
     */
    public static function verlegen(\PraxisherzModul $k, int $id, array $in, string $wer): array {
        [$tag, $minute] = self::zeitpunkt($in);
        $paket = Oeffnung::paket($k);
        return Speicher::schreiben(static function () use ($k, $id, $in, $tag, $minute, $paket, $wer): array {
            $t = self::zumAendern($id, $in['fassung'] ?? null);
            $art = Terminarten::eine((string)$t['terminart']) ?? [];
            $art['dauer'] = Terminarten::dauer($art, self::anliegenVon($id));
            if ($tag === $t['tag'] && $minute === Zeit::minuteVon((int)$t['beginn'])) throw new \InvalidArgumentException('Der Termin liegt schon auf dieser Zeit.');
            $platz = self::platz($art, $tag, $minute, $paket, !empty($in['einschieben']), !empty($in['mehr']), $id, self::beiWem($in));
            $alt = self::auf($k, (string)$t['daten']);
            $daten = Angaben::auNeu($alt, $tag);
            unset($daten['trotz']);
            $hinweise = !empty($daten['au_fragen']) && empty($alt['au_fragen']) ? ['Der AU-Wunsch passt nicht zum neuen Tag und wurde entfernt. Bitte erfragen.'] : [];
            if ($platz['trotz'] !== '') { $daten['trotz'] = $platz['trotz']; $hinweise[] = 'Eingeschoben trotz: ' . $platz['trotz'] . '.'; }
            self::freigeben($id);
            Speicher::tun("UPDATE termine SET stand = 'verlegt' WHERE id = ?", [$id]);
            $neu = self::anlegen($k, bin2hex(random_bytes(16)), $art, $tag, $platz, (int)$t['person'], (string)$t['quelle'], $daten, self::anliegenVon($id), $id, (int)$t['fassung'] + 1);
            if ((int)$t['menue']) Speicher::tun('UPDATE termine SET menue = 1 WHERE id = ?', [$neu]);
            self::nachziehen($t, $neu, $tag);
            if (empty($in['reihe'])) array_push($hinweise, ...Mehrere::hinweise($neu));                  // ganze Reihe: Mehrere::verlegen prüft erst am Ende
            Speicher::verlauf($k, $neu, (int)$t['person'], 'verlegt', $wer, Zeit::kurz((string)$t['tag']) . ' ' . Zeit::uhrVon((int)$t['beginn']));
            if (Nachricht::anhalten($k, $id)) $hinweise[] = 'Die SMS mit der alten Zeit wurde noch angehalten.';
            return ['id' => $neu, 'hinweise' => $hinweise];
        });
    }

    /** Der Absagelink in der Hand des Patienten gilt für den Termin, der jetzt gilt. */
    private static function linkUmziehen(int $von, int $nach): void {
        $l = Speicher::zeile('SELECT link_hash, link_kennung FROM termine WHERE id = ? AND link_hash IS NOT NULL', [$von]);
        if (!$l) return;
        Speicher::tun("UPDATE termine SET link_hash = NULL, link_kennung = '' WHERE id = ?", [$von]);
        Speicher::tun('UPDATE termine SET link_hash = ?, link_kennung = ? WHERE id = ?', [$l['link_hash'], $l['link_kennung'], $nach]);
    }

    /** Verlegung rückgängig machen: Der alte Termin gilt wieder, wenn seine Zeit noch frei ist. @return int Nummer des alten Termins */
    public static function verlegenZurueck(\PraxisherzModul $k, int $neu, string $wer): int {
        return Speicher::schreiben(static function () use ($k, $neu, $wer): int {
            $t = self::zumAendern($neu);
            $alt = $t['ersetzt'] !== null ? Speicher::zeile("SELECT * FROM termine WHERE id = ? AND stand = 'verlegt'", [$t['ersetzt']]) : null;
            if (!$alt) throw new \InvalidArgumentException('Diese Verlegung lässt sich nicht mehr zurücknehmen.');
            self::freigeben($neu);
            self::linkUmziehen($neu, (int)$alt['id']);
            Klaeren::umziehen($neu, (int)$alt['id'], true);
            Mehrere::umziehen($neu, (int)$alt['id']);
            Terminbogen::umziehen($neu, (int)$alt['id']);
            Akte::umziehen($neu, (int)$alt['id']);
            foreach (['UPDATE nachrichten SET termin = ? WHERE termin = ?', 'UPDATE verlauf SET termin = ? WHERE termin = ?', 'UPDATE vorgaenge SET termin = ? WHERE termin = ?', 'UPDATE menue SET termin = ? WHERE termin = ?', 'UPDATE anrufe SET termin = ? WHERE termin = ?', 'UPDATE online_eingang SET termin = ? WHERE termin = ?', 'UPDATE OR REPLACE verzug_info SET termin = ? WHERE termin = ?'] as $sql) Speicher::tun($sql, [$alt['id'], $neu]);
            foreach (['termin_anliegen', 'erinnerungen', 'klaeren_lassen'] as $tabelle) Speicher::tun("DELETE FROM $tabelle WHERE termin = ?", [$neu]);      // „So lassen“ galt der neuen Zeit
            Ausfall::loesen($neu);                                                                    // „Behalten“ in der Zeit eines Ausfalls ebenso
            Speicher::tun('UPDATE ausfall_termine SET neu = ? WHERE neu = ? AND termin <> ?', [$alt['id'], $neu, $alt['id']]);
            Speicher::tun('DELETE FROM termine WHERE id = ?', [$neu]);
            self::wiederBelegen($k, $alt);
            Speicher::tun("UPDATE termine SET stand = 'gebucht', fassung = ? WHERE id = ?", [(int)$t['fassung'] + 1, $alt['id']]);
            Speicher::verlauf($k, (int)$alt['id'], (int)$alt['person'], 'verlegen zurückgenommen', $wer);
            return (int)$alt['id'];
        });
    }

    /** Absagen; die Zeit ist sofort wieder frei. */
    public static function absagen(\PraxisherzModul $k, int $id, string $wer, ?int $fassung = null, string $was = 'abgesagt'): void {
        Speicher::schreiben(static function () use ($k, $id, $wer, $fassung, $was): void {
            $t = self::zumAendern($id, $fassung);
            self::freigeben($id);
            Speicher::tun("UPDATE termine SET stand = 'abgesagt', fassung = fassung + 1 WHERE id = ?", [$id]);
            Speicher::verlauf($k, $id, (int)$t['person'], $was, $wer);
            if ($was === 'zurückgenommen') { Ausfall::neuZurueck($id); Einladung::zurueckgeben($id); }
            Terminbogen::anhalten($id, $k->rueckWarten());
            Telefonliste::sagenEndet($id, true);
            Nachricht::anhalten($k, $id);                                                             // sonst käme noch „Ihr Termin …“ für einen abgesagten Termin
        });
    }

    /** Abgesagten Termin zurückholen, wenn seine Zeit noch frei ist (sonst Belegt; $einschieben = trotzdem). $neu = gilt als gerade neu vereinbart; nach „Rückgängig“ war er nie abgesagt. */
    public static function zurueckholen(\PraxisherzModul $k, int $id, string $wer, bool $einschieben = false, bool $neu = true): void {
        Speicher::schreiben(static function () use ($k, $id, $wer, $einschieben, $neu): void {
            $t = Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$id]);
            if (!$t || $t['stand'] !== 'abgesagt') throw new \InvalidArgumentException('Dieser Termin ist nicht abgesagt.');
            if ((int)$t['ende'] <= Zeit::jetzt() && $t['tag'] < Zeit::heute()) throw new \InvalidArgumentException('Dieser Termin ist schon vorbei.');
            self::wiederBelegen($k, $t, $einschieben);
            Speicher::tun("UPDATE termine SET stand = 'gebucht', eingeschoben = MAX(eingeschoben, CAST(? AS INTEGER)), fassung = fassung + 1, vereinbart = CASE WHEN CAST(? AS INTEGER) THEN CAST(? AS INTEGER) ELSE vereinbart END WHERE id = ?", [(int)$einschieben, (int)$neu, Zeit::jetzt(), $id]);
            Speicher::verlauf($k, $id, (int)$t['person'], 'zurückgeholt', $wer);
            Zaehler::weg((string)$t['kennung'], 'abgesagt_kurz');
            Ausfall::behalten($id);
            Telefonliste::sagenEndet($id, false);
            Terminbogen::wieder($id);
            Nachricht::doch($id);
        });
    }

    /** Einen früheren Termin wieder auf genau seine Zeit und Länge legen (auch wenn sich die Dauer der Terminart inzwischen geändert hat). */
    private static function wiederBelegen(\PraxisherzModul $k, array $t, bool $einschieben = false): void {
        $art = Terminarten::eine((string)$t['terminart']) ?? [];
        $einschieben = $einschieben || (int)$t['eingeschoben'] === 1;
        $m = Zeit::minuteVon((int)$t['beginn']);
        Menue::abgelaufen();
        // Wieder bei derselben Person, sonst bei einer, die da ist
        $alle = Frei::bedarf((string)$t['terminart']);
        $bei = (int)(self::auf($k, (string)$t['daten'])['bei'] ?? 0);
        $bedarf = Ressourcen::einschieben($alle, (string)$t['tag'], $m, $m + intdiv((int)$t['ende'] - (int)$t['beginn'], 60), $bei);
        $belegt = Frei::belegt((string)$t['tag']);
        $wo = Frei::ressourcen($bedarf, $belegt, (int)$t['beginn'], (int)$t['ende'], $art) ?? ($einschieben ? array_map(static fn(array $w): array => [$w[0][0], 0], array_values($bedarf)) : null);
        if (!$wo) throw new Belegt('Die Zeit ' . Zeit::kurz((string)$t['tag']) . ', ' . Zeit::uhrVon((int)$t['beginn']) . ' Uhr ist inzwischen '
            . (Frei::ressourcen($bedarf, array_diff($belegt, ['homepage', 'wird_geholt']), (int)$t['beginn'], (int)$t['ende'], $art) ? 'online angeboten.' : (Frei::ressourcen($bedarf, array_diff_key($belegt, array_flip(array_merge([], ...array_column(Menue::gehalten((string)$t['tag']), 'kaestchen')))), (int)$t['beginn'], (int)$t['ende'], $art) ? 'gerade am Telefon in der Wahl. Bitte in fünf Minuten noch einmal versuchen.' : 'vergeben.')));
        $fenster = $einschieben ? 0 : Zeitplan::fensterAn((string)$t['terminart'], (string)$t['tag'], Zeit::minuteVon((int)$t['beginn']), Oeffnung::paket($k));
        self::belegen((int)$t['id'], $art, ['beginn' => (int)$t['beginn'], 'ende' => (int)$t['ende'], 'eingeschoben' => $einschieben, 'fenster' => $fenster, 'ressourcen' => $wo]);
    }

    private static function zumAendern(int $id, mixed $fassung = null): array {
        $t = Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$id]);
        if (!$t) throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
        if (is_numeric($fassung) && (int)$fassung !== (int)$t['fassung']) throw new \InvalidArgumentException('Dieser Termin wurde gerade geändert. Bitte die Liste neu laden.');
        if (!in_array($t['stand'], self::AENDERBAR, true)) throw new \InvalidArgumentException('Das geht nicht mehr: Der Termin ist ' . self::STAENDE[$t['stand']] . '.');
        return $t;
    }

    // ---- Stand ------------------------------------------------------------------------------------------------------

    /** „Ist da“, „Fertig“, „Nicht erschienen“ (nur vermerkt) oder zurück auf „vergeben“. Der Platz bleibt dabei belegt. */
    public static function stand(\PraxisherzModul $k, int $id, string $neu, string $wer): void {
        Speicher::schreiben(static function () use ($k, $id, $neu, $wer): void {
            $t = Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$id]);
            if (!$t) throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
            if ($t['stand'] === $neu) return;                                                        // zwei klicken dasselbe
            $anruf = Anruf::istAnruf((array)Terminarten::eine((string)$t['terminart']));
            if (!in_array($neu, self::WEGE[$t['stand']] ?? [], true)) throw new \InvalidArgumentException('Das geht nicht: Der Termin ist ' . ($anruf ? Anruf::stand((string)$t['stand']) : self::STAENDE[$t['stand']]) . '.');
            if ($t['tag'] > Zeit::heute()) throw new \InvalidArgumentException('Der Termin ist erst am ' . Zeit::datum((string)$t['tag']));
            if ($neu === 'nicht_erschienen' && (int)$t['beginn'] > Zeit::jetzt()) throw new \InvalidArgumentException('„' . ($anruf ? 'Nicht erreicht' : 'Nicht erschienen') . '“ geht erst nach der Uhrzeit des Termins.');
            $daten = self::auf($k, (string)$t['daten']);
            if ($neu === 'gebucht' || $neu === 'nicht_erschienen') unset($daten['da'], $daten['fertig']);
            if ($neu === 'da') { $daten['da'] ??= Zeit::jetzt(); unset($daten['fertig']); }
            if ($neu === 'fertig') $daten['fertig'] = Zeit::jetzt();
            Speicher::tun('UPDATE termine SET stand = ?, daten = ?, fassung = fassung + 1 WHERE id = ?', [$neu, self::zu($k, $daten), $id]);
            Speicher::verlauf($k, $id, (int)$t['person'], $anruf ? Anruf::stand($neu) : self::STAENDE[$neu], $wer);
            if ($neu === 'nicht_erschienen') Zaehler::eintragen($t, 'nicht_erschienen'); else Zaehler::weg((string)$t['kennung'], 'nicht_erschienen');
        });
    }

    /** Pfeil neben „fertig“ oder „nicht erschienen“: einen Schritt zurück („ist da“, wenn das vermerkt war). */
    public static function standZurueck(\PraxisherzModul $k, int $id, string $wer): void {
        $t = self::eins($k, $id);
        if (!$t) throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
        self::stand($k, $id, $t['stand'] === 'fertig' && $t['da'] ? 'da' : 'gebucht', $wer);
    }

    /** Anlass, Beratung, Rezept, AU, Notiz und Handynummer nachträglich ändern (Felder wie bei vergeben; fassung = Stand der Anzeige; au_offen_da + au_offen = Haken „AU-Wunsch noch offen“). @return list<string> Hinweise */
    public static function angabenAendern(\PraxisherzModul $k, int $id, array $in, string $wer): array {
        return Speicher::schreiben(static function () use ($k, $id, $in, $wer): array {
            $t = Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$id]);
            if (!$t || !in_array($t['stand'], self::OFFEN, true)) throw new \InvalidArgumentException('Dieser Termin ist nicht mehr offen.');
            if (is_numeric($in['fassung'] ?? null) && (int)$in['fassung'] !== (int)$t['fassung']) throw new \InvalidArgumentException('Diesen Termin hat gerade jemand geändert. Bitte die Angaben prüfen und noch einmal speichern.');
            $a = Angaben::pruefen($in, (string)$t['terminart'], (string)$t['tag']);
            $alt = self::auf($k, (string)$t['daten']);
            $daten = $a['daten'] + (array_key_exists('handy', $in) ? Kontakt::angabe(self::patientVon($k, (int)$t['person']), $in['handy'], 'team') : []) + Anruf::angabe((array)Terminarten::eine((string)$t['terminart']), $in) + $alt;
            if ($daten['au'] || (isset($in['au_offen_da']) && empty($in['au_offen']))) unset($daten['au_fragen']);      // offen, bis Tage dastehen oder jemand den Haken „AU-Wunsch noch offen“ herausnimmt
            Speicher::tun('UPDATE termine SET daten = ?, fassung = fassung + 1 WHERE id = ?', [self::zu($k, $daten), $id]);
            Speicher::tun('DELETE FROM termin_anliegen WHERE termin = ?', [$id]);
            foreach ($a['anliegen'] as $x) Speicher::tun('INSERT INTO termin_anliegen(termin, anliegen) VALUES(?, ?)', [$id, $x]);
            Speicher::verlauf($k, $id, (int)$t['person'], 'Angaben geändert', $wer);
            Terminbogen::nochmal($id);
            return ($daten['handy'] ?? '') !== ($alt['handy'] ?? '') && Nachricht::anhalten($k, $id, true) ? ['Die SMS an die alte Nummer wurde noch angehalten. Bitte neu schicken.'] : [];
        });
    }

    // ---- Lesen ------------------------------------------------------------------------------------------------------

    private static function zu(\PraxisherzModul $k, array $daten): string { return $k->verschluesseln((string)json_encode($daten, JSON_UNESCAPED_UNICODE), 'termin'); }
    private static function auf(\PraxisherzModul $k, string $wert): array {
        if ($wert === '') return [];
        try { $d = json_decode($k->entschluesseln($wert, 'termin'), true); } catch (\Throwable) { $d = null; }
        return is_array($d) ? $d : [];
    }

    /** @return array{nummer:string, vorname:string, nachname:string, geburtsdatum:string} */
    public static function patientVon(\PraxisherzModul $k, int $person): array {
        $z = Speicher::zeile('SELECT daten FROM personen WHERE id = ?', [$person]);
        return ($z ? self::auf($k, (string)$z['daten']) : []) + ['nummer' => '', 'vorname' => '', 'nachname' => '(nicht lesbar)', 'geburtsdatum' => ''];
    }

    private const ABFRAGE = 'SELECT t.*, p.daten AS person_daten, a.name AS art_name, a.farbe, a.symbol, a.hinweis, a.anruf FROM termine t JOIN terminarten a ON a.kennung = t.terminart LEFT JOIN personen p ON p.id = t.person';

    /** Zeile für Anzeige und Druck: alle Angaben lesbar. */
    private static function lesen(\PraxisherzModul $k, array $z): array {
        $d = self::auf($k, (string)$z['daten']);
        $p = self::auf($k, (string)$z['person_daten']) + ['nummer' => '', 'vorname' => '', 'nachname' => '(nicht lesbar)', 'geburtsdatum' => ''];
        $sms = Speicher::zeile('SELECT id, art, stand, meldung, zeit, ab, weg FROM nachrichten WHERE termin = ? AND art <> \'verzug\' ORDER BY id DESC LIMIT 1', [$z['id']]);
        return ['id' => (int)$z['id'], 'terminart' => (string)$z['terminart'], 'art_name' => (string)$z['art_name'], 'farbe' => (int)$z['farbe'], 'symbol' => (string)$z['symbol'], 'hinweis' => (string)$z['hinweis'],
            'tag' => (string)$z['tag'], 'beginn' => (int)$z['beginn'], 'ende' => (int)$z['ende'], 'uhr' => Zeit::uhrVon((int)$z['beginn']), 'dauer' => intdiv((int)$z['ende'] - (int)$z['beginn'], 60),
            'stand' => (string)$z['stand'], 'eingeschoben' => (int)$z['eingeschoben'] === 1, 'quelle' => (string)$z['quelle'], 'menue' => (int)$z['menue'] === 1, 'fassung' => (int)$z['fassung'], 'ersetzt' => $z['ersetzt'] !== null ? (int)$z['ersetzt'] : null,
            'patient' => $p, 'name' => trim($p['nachname'] . ', ' . $p['vorname'], ', '), 'handy' => (string)($d['handy'] ?? ''), 'handy_von' => (string)($d['handy_von'] ?? ''),
            'anliegen' => Speicher::zeilen('SELECT a.id, a.name, a.symbol FROM termin_anliegen x JOIN anliegen a ON a.id = x.anliegen WHERE x.termin = ? ORDER BY a.pos, a.id', [$z['id']]),
            'anlass' => (string)($d['anlass'] ?? ''), 'beratung' => !empty($d['beratung']), 'rezept' => !empty($d['rezept']), 'au' => is_array($d['au'] ?? null) ? $d['au'] : null, 'au_fragen' => !empty($d['au_fragen']),
            'notiz' => (string)($d['notiz'] ?? ''), 'trotz' => (string)($d['trotz'] ?? ''), 'da' => (int)($d['da'] ?? 0), 'fertig' => (int)($d['fertig'] ?? 0), 'sms' => $sms, 'link' => (string)$z['link_kennung'], 'fuer' => (string)($d['fuer'] ?? ''), 'laut' => is_array($d['laut'] ?? null) ? $d['laut'] : [], 'erinnern' => (string)($d['erinnern'] ?? ''),
            'anruf' => (int)$z['anruf'] === 1, 'rueckruf' => (string)($d['rueckruf'] ?? ''), 'versuche' => (int)$z['versuche'], 'versuch_zeit' => (int)$z['versuch_zeit'], 'verbund' => (int)$z['verbund'], 'verbund_nr' => (int)$z['verbund_nr']];
    }

    public static function eins(\PraxisherzModul $k, int $id): ?array { $z = Speicher::zeile(self::ABFRAGE . ' WHERE t.id = ?', [$id]); return $z ? self::lesen($k, $z) : null; }

    /** Termine eines Tages nach Uhrzeit; ohne $auchWeg fehlen abgesagte und verlegte. @return list<array<string,mixed>> */
    public static function amTag(\PraxisherzModul $k, string $tag, bool $auchWeg = false): array {
        return array_map(static fn(array $z): array => self::lesen($k, $z), Speicher::zeilen(self::ABFRAGE . ' WHERE t.tag = ?' . ($auchWeg ? '' : " AND t.stand NOT IN ('abgesagt', 'verlegt')") . ' ORDER BY t.beginn, t.id', [$tag]));
    }

    /** Termine genau dieses Patienten (Patientennummer, sonst Name + Geburtsdatum). $nurOffen = heute und später, nicht abgesagt. @return list<array<string,mixed>> */
    public static function fuerPatient(\PraxisherzModul $k, array $patient, bool $nurOffen = false): array {
        [$n, $g] = self::pruefwerte($k, $patient + ['nummer' => '', 'vorname' => '', 'nachname' => '', 'geburtsdatum' => '']);
        if ($n === null && $g === null) return [];
        $z = Speicher::zeilen(self::ABFRAGE . ' WHERE (p.nummer_hash = ? OR p.name_hash = ?)' . ($nurOffen ? " AND t.stand IN ('halten', 'vorgemerkt', 'gebucht', 'da') AND t.tag >= ?" : " AND t.stand <> 'verlegt'") . ' ORDER BY t.beginn, t.id', [$n ?? '-', $g ?? '-', ...($nurOffen ? [Zeit::heute()] : [])]);
        return array_values(array_filter(array_map(static fn(array $x): array => self::lesen($k, $x), $z), static fn(array $t): bool => \PraxisherzKarte::passt($patient, $t['patient'])));
    }

    /**
     * Vergebene Termine, um die sich jemand kümmern muss: Die Praxis hat dann inzwischen geschlossen, die Terminzeiten wurden geändert, jemand fehlt, oder am Arbeitsplatz ist niemand mehr eingeteilt. Von selbst wird
     * nie abgesagt. Je Termin der erste Grund, über den noch niemand entschieden hat; wer = Person, die fehlt, platz = Arbeitsplatz (Nummern aus ressourcen, sonst 0). Ohne Angaben zum Patienten.
     * @return list<array{id:int, tag:string, uhr:string, grund:string, art:string, grad:int, wer:int, platz:int}>
     */
    public static function klaeren(\PraxisherzModul $k): array {
        $paket = Oeffnung::paket($k);
        $o = $schon = [];
        foreach (Speicher::zeilen("SELECT id, terminart, tag, beginn, ende, eingeschoben, reserve, daten FROM termine WHERE stand IN ('vorgemerkt', 'gebucht') AND ende > ? ORDER BY beginn", [Zeit::jetzt()]) as $t)
            if ($g = self::ersteOffene($k, $t, $paket, $schon)) $o[] = ['id' => (int)$t['id'], 'tag' => (string)$t['tag'], 'uhr' => Zeit::uhrVon((int)$t['beginn']), 'grund' => $g['text'], 'art' => $g['art'], 'grad' => $g['grad'], 'wer' => $g['wer'], 'platz' => $g['platz']];
        return $o;
    }

    /** Muss sich um diesen Termin jemand kümmern? Dieselbe Prüfung wie klaeren(), für einen: '' = nein, 'zu' = die Praxis hat dann geschlossen, sonst 'zeiten', 'weg' oder 'platz'. */
    public static function offeneFrage(\PraxisherzModul $k, int $id): string {
        $t = Speicher::zeile('SELECT id, terminart, tag, beginn, ende, eingeschoben, reserve, daten FROM termine WHERE id = ?', [$id]);
        $schon = [];
        return $t ? self::ersteOffene($k, $t, Oeffnung::paket($k), $schon)['art'] ?? '' : '';
    }

    /** Welche Gründe aus „So lassen“ (klaeren_lassen) bestehen an offenen Terminen noch? @return array<int, array<string,true>> Termin → Grund */
    public static function gelassen(\PraxisherzModul $k): array {
        $paket = Oeffnung::paket($k);
        $o = $schon = [];
        foreach (Speicher::zeilen("SELECT id, terminart, tag, beginn, ende, eingeschoben, reserve, daten FROM termine WHERE stand IN ('vorgemerkt', 'gebucht') AND ende > ? AND id IN (SELECT termin FROM klaeren_lassen)", [Zeit::jetzt()]) as $t)
            foreach (self::gruende($k, $t, $paket, $schon) as $g) $o[(int)$t['id']][$g['art']] = true;
        return $o;
    }

    /**
     * Der erste Grund, über den noch niemand entschieden hat, null = keiner. „Behalten“ bei einem Ausfall gilt für alles, was vom Ausfall kommen kann, nicht für den Arbeitsplatz; „So lassen“ (klaeren_lassen) für
     * diesen einen Grund, solange er nicht schwerer wird. @param array<string,mixed> $t Zeile aus termine @return array{art:string, text:string, grad:int, wer:int, platz:int}|null
     */
    private static function ersteOffene(\PraxisherzModul $k, array $t, array $paket, array &$schon): ?array {
        if (!isset($schon['lassen'])) {
            $schon['lassen'] = []; $schon['geklaert'] = array_flip(Ausfall::geklaert());
            foreach (Speicher::zeilen('SELECT termin, art, grad FROM klaeren_lassen') as $z) $schon['lassen'][(int)$z['termin']][(string)$z['art']] = (int)$z['grad'];
        }
        $id = (int)$t['id'];
        foreach (self::gruende($k, $t, $paket, $schon) as $g) if (($g['art'] === 'platz' || !isset($schon['geklaert'][$id])) && ($schon['lassen'][$id][$g['art']] ?? 0) < $g['grad']) return $g;
        return null;
    }

    /**
     * Alles, was an diesem Termin nicht mehr zu Öffnungszeiten, Terminzeiten, Anwesenheit und Dienstplan passt, in fester Reihenfolge: zu, zeiten, weg, platz. grad 1 = teilweise, 2 = ganz: der ganze Tag oder niemand am
     * Arbeitsplatz. $schon = was davon schon nachgesehen ist. @param array<string,mixed> $t Zeile aus termine @return list<array{art:string, text:string, grad:int, wer:int, platz:int}>
     */
    private static function gruende(\PraxisherzModul $k, array $t, array $paket, array &$schon): array {
        $o = [];
        $grund = static function (string $art, string $text, int $grad, int $wer = 0, int $platz = 0) use (&$o): void { $o[] = compact('art', 'text', 'grad', 'wer', 'platz'); };
        $tag = (string)$t['tag'];
        $von = Zeit::minuteVon((int)$t['beginn']); $bis = $von + intdiv((int)$t['ende'] - (int)$t['beginn'], 60);
        // Bewusst trotzdem eingeschoben?
        $trotz = (int)$t['eingeschoben'] ? (string)(self::auf($k, (string)$t['daten'])['trotz'] ?? '') : '';
        $lage = $schon['lage'][$tag] ??= Oeffnung::tag($paket, $tag);
        $zu = Oeffnung::grund($lage, $von, $bis);
        if ($zu !== '' && $zu !== $trotz) $grund('zu', $zu, $lage['zu'] !== '' ? 2 : 1);
        $schon['liste'] ??= array_column(Ressourcen::liste(true), null, 'id');
        $schon['genau'] ??= count(array_filter($schon['liste'], static fn(array $r): bool => $r['person'])) > 1 || array_filter(array_column($schon['liste'], 'login'));
        $wer = $schon['genau'] ? ($schon['bei'][$tag] ??= Ressourcen::jeTermin($tag))[(int)$t['id']] ?? null : null;
        if (!(int)$t['eingeschoben'] && !(int)$t['reserve'] && !Zeitplan::erlaubt($t, $paket, $wer['id'] ?? 0, $schon)) $grund('zeiten', 'Nicht mehr in den Terminzeiten', 1);
        // Fällt jemand aus, stehen auch seine eingeschobenen Termine da
        $weg = $wer ? $schon['weg'][$tag . '.' . $wer['id']] ??= Ressourcen::weg([$wer['id']], $tag)[$wer['id']] ?? '' : '';
        if ($wer && Ressourcen::fehlt($weg, $von, $bis) && $trotz !== Ressourcen::nichtDa([$wer['id']])) $grund('weg', $wer['name'] . ' ist nicht da', $weg === 'ganz' ? 2 : 1, $wer['id']);
        // Am Arbeitsplatz zu wenige eingeteilt: nur so viele Termine, wie wirklich zu viel sind. Wer trotz eines Hinweises eingeschoben wurde, wird nicht gefragt
        $schon['plaetze'] ??= array_filter($schon['liste'], static fn(array $r): bool => $r['bereich'] > 0);
        if (!$schon['plaetze']) return $o;
        $schon['braucht'] ??= array_column(Speicher::zeilen('SELECT b.terminart, b.ressource FROM bedarf b JOIN ressourcen r ON r.id = b.ressource WHERE r.bereich > 0'), 'ressource', 'terminart');
        $platz = $schon['plaetze'][$schon['braucht'][$t['terminart']] ?? 0] ?? null;
        if (!$platz) return $o;
        $schon['ueber'][$platz['id'] . '.' . $tag] ??= Dienstplan::ueber($platz['bereich'], $platz['spuren'], array_map('strval', array_keys($schon['braucht'], $platz['id'])), $tag);
        $grad = $trotz === '' ? $schon['ueber'][$platz['id'] . '.' . $tag][(int)$t['id']] ?? 0 : 0;
        if ($grad) $grund('platz', $platz['name'] . ($grad === 2 ? ' nicht besetzt' : ': zu wenige eingeteilt'), $grad, 0, $platz['id']);
        return $o;
    }
}
