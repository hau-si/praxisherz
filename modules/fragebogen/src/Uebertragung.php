<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Übertragung ausgefüllter Fragebögen nach T2med (Wunsch des Nutzers, 02.12.2026): PDF und Akteneintrag gehen von selbst in die Akte, sobald ein
 * Weg dorthin offen ist (Kette der Basis: Aufruf aus T2med bis 4 Stunden, sonst Device Flow, sonst GDT). Weichen Telefonnummer oder E-Mail-Adresse von
 * T2med ab, entscheidet das Praxisteam: „Ja“ ersetzt sie in T2med (PUT Patient, nur telecom), „Zusätzlich“ trägt sie daneben ein, „Nein“ schreibt sie nur als Akteneintrag;
 * unter Einstellungen → Neue Kontaktdaten lässt sich je Angabe festlegen, dass das von selbst geschieht (`Einladungen::KONTAKT_REGELN`).
 * Die offene Entscheidung liegt verschlüsselt an der Einladung (kontakt_offen) und wird beim nächsten gültigen Zugang ausgeführt.
 */
final class Uebertragung {
    /** Nach einem Fehlschlag frühestens nach so vielen Sekunden erneut versuchen (automatisch). */
    public const PAUSE = 600;
    /** Neue Kontaktdaten fragt die Patientenkarte der Basis ab (in jedem Modul gleich). */
    public const KARTE = 'Was von Handynummer und E-Mail in T2med noch fehlt, steht an der Patientenkarte.';
    /** Vermerk, solange ein Versuch läuft; bleibt nur stehen, wenn der Lauf an diesem Bogen abgebrochen ist. */
    public const UNTERBROCHEN = 'Die automatische Ablage wurde bei diesem Bogen unterbrochen. Sie wird später erneut versucht; sonst bitte von Hand ablegen.';

    /**
     * Ablegen ohne geöffnete Akte (Device Flow, geschaltet in der Basis: Einrichtung → T2med → Zugang je Modul): Zugang der Basis, wenn
     * sie einen gibt und die Einladung die T2med-ID des Patienten (aus einem Aufruf aus der Akte) und ein Geburtsdatum hat; sonst null.
     */
    public static function ohneAkte(\PraxisherzModul $k, array $e): ?array {
        if (!method_exists(Fhir::class, 'kontextOhneAkte')) return null;
        if (($e['pid'] === '' && (string)($e['nummer'] ?? '') === '') || $e['geburtsdatum'] === '') return null;
        return $k->t2medZugang(60);
    }

    /**
     * Angaben für PraxisherzFhir::kontextOhneAkte: T2med-ID oder Patientennummer (Telefonbuch), Geburtsdatum; Nachname = letztes Wort des Namens
     * (gesucht wird nach Nachname und Geburtsdatum, die Patientennummer muss dann genau passen).
     */
    public static function patientFuerT2med(array $e): array {
        $teile = preg_split('/\s+/u', trim((string)$e['name'])) ?: [];
        return ['pid' => (string)$e['pid'], 'nummer' => (string)($e['nummer'] ?? ''), 'nachname' => (string)end($teile), 'vorname' => '', 'geburtsdatum' => (string)$e['geburtsdatum']];
    }

    /** Gültiger T2med-Kontext für diese Einladung (neuester), sonst null. */
    public static function kontextFuer(array $e, ?int $jetzt = null): ?array {
        $s = Speicher::pdo()->prepare('SELECT kontext FROM kontexte WHERE bis >= ? ORDER BY bis DESC');
        $s->execute([$jetzt ?? time()]);
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $kontext) {
            $p = Start::patient((string)$kontext, $jetzt);
            if ($p && Start::passt($e, $p)) return $p;
        }
        return null;
    }

    /**
     * Telefonnummer und E-Mail aus dem Bogen, die von T2med abweichen (leer = gleich oder nicht angegeben). $patient = null: T2med wurde nicht
     * gefragt (Ablage per GDT) ⇒ alle Angaben mit „unbekannt“; verglichen wird beim nächsten FHIR-Zugang (vergleichen()).
     */
    public static function abweichend(array $e, array $inhalt, ?array $patient): array {
        $neu = Einladungen::kontakt($e, $inhalt);
        $ziffern = static fn(string $t): string => substr((string)preg_replace('/\D/', '', (string)preg_replace('/^(\+|00)49/', '0', trim($t))), -9);
        $o = [];
        // In T2med können mehrere Nummern und Adressen stehen: Eine davon genügt.
        $da = static fn(string $eine, string $alle): array => [(string)($patient[$eine] ?? ''), ...array_filter((array)($patient[$alle] ?? []), 'is_string')];
        if ($neu['telefon'] !== '' && !in_array($ziffern($neu['telefon']), array_map($ziffern, $da('telefon', 'telefone')), true)) $o['telefon'] = $neu['telefon'];
        if ($neu['email'] !== '' && !in_array(mb_strtolower(trim($neu['email'])), array_map(static fn(string $x): string => mb_strtolower(trim($x)), $da('email', 'emails')), true)) $o['email'] = $neu['email'];
        if ($o) $o += ['t2_telefon' => (string)($patient['telefon'] ?? ''), 't2_email' => (string)($patient['email'] ?? ''), 'wahl' => ''] + ($patient === null ? ['unbekannt' => true] : []);
        return $o;
    }

    /**
     * Gemeinsamer Merker der Basis (\PraxisherzT2medKontakt): was in T2med steht ($art = steht) oder dort nicht hin soll (nein), damit die Patientenkarte nicht
     * noch einmal danach fragt. $werte: telefon, email.
     */
    private static function merker(array $e, array $inhalt, string $art, array $werte): void {
        if (!class_exists('PraxisherzT2medKontakt') || !($p = Zentral::patient($e, $inhalt))) return;
        $o = [];
        foreach (['telefon' => 'handy', 'email' => 'email'] as $von => $feld) if (($werte[$von] ?? '') !== '') $o[$feld] = $art === 'steht' ? [(string)$werte[$von]] : (string)$werte[$von];
        if ($o) \PraxisherzT2medKontakt::melden($p, [$art => $o], 'Modul Fragebogen');
    }

    /** Angaben, nach denen die Patientenkarte in jedem Modul fragt, brauchen keine eigene Rückfrage am Bogen. Festnetznummern und nicht eindeutige Patienten bleiben hier. */
    private static function anKarte(array $e, array $inhalt, array $abw, array &$extra): array {
        if (!class_exists('PraxisherzT2medKontakt') || !empty($abw['unklar']) || !($p = Zentral::patient($e, $inhalt))) return $abw;
        $dort = \PraxisherzT2medKontakt::anKarte($p, ['handy' => (string)($abw['telefon'] ?? ''), 'email' => (string)($abw['email'] ?? '')], 'Modul Fragebogen', empty($abw['unbekannt']));
        foreach (['handy' => 'telefon', 'email' => 'email'] as $feld => $art) if (in_array($feld, $dort, true)) unset($abw[$art]);
        if ($dort) $extra[] = self::KARTE;
        return ($abw['telefon'] ?? '') === '' && ($abw['email'] ?? '') === '' ? [] : $abw;
    }

    /** Steht in T2med schon etwas derselben Art (Handy, Festnetz, E-Mail), das ein neuer Wert ersetzt? */
    private static function ersetzt(string $art, string $wert, array $patient): bool {
        if ($art === 'email') return (string)($patient['email'] ?? '') !== '';
        $handy = \PraxisherzModul::handy($wert) !== '';
        foreach ([(string)($patient['telefon'] ?? ''), ...array_filter((array)($patient['telefone'] ?? []), 'is_string')] as $t) if ($t !== '' && (\PraxisherzModul::handy($t) !== '') === $handy) return true;
        return false;
    }

    /** Offene Kontakt-Entscheidung (entschlüsselt) oder null. */
    public static function kontaktOffen(\PraxisherzModul $k, array $e): ?array {
        if (($e['kontakt_offen'] ?? '') === '') return null;
        try {
            $d = json_decode($k->entschluesseln((string)$e['kontakt_offen'], 'antworten'), true);
        } catch (\Throwable) {
            return null;
        }
        return is_array($d) ? $d : null;
    }

    private static function kontaktSetzen(\PraxisherzModul $k, string $id, ?array $d): void {
        Speicher::pdo()->prepare('UPDATE einladungen SET kontakt_offen = ? WHERE id = ?')
            ->execute([$d ? $k->verschluesseln((string)json_encode($d, JSON_UNESCAPED_UNICODE), 'antworten') : '', $id]);
    }

    /**
     * Angaben für die Kette der Basis (\PraxisherzRueckweg): Aufruf aus T2med ($p, wenn da und passend), sonst nur der Patient des Bogens.
     * Kam der Bogen aus einem Aufruf (T2med-ID bekannt) und gibt es keinen gültigen mehr, gilt er als abgelaufen (Anzeige „weil …“).
     */
    private static function kette(\PraxisherzModul $k, array $e, ?array $p, ?int $jetzt = null): array {
        $patient = self::patientFuerT2med($e);
        if ($p !== null) {
            if ($patient['pid'] === '') $patient['pid'] = (string)$p['pid'];
            if ($patient['nummer'] === '') $patient['nummer'] = (string)($p['nummer'] ?? '');
        }
        $patient += ['name' => (string)$e['name'], 'geschlecht' => ['w' => 'female', 'm' => 'male', 'd' => 'other'][(string)($e['geschlecht'] ?? '')] ?? 'unknown'];
        $aufruf = $p !== null && empty($p['ohne_akte']);      // ein Kontext aus einem früheren Device Flow ist kein Aufruf
        return ['kontext' => $aufruf ? (string)$p['kontext'] : ($e['pid'] !== '' ? 'abgelaufen' : ''), 'token' => $aufruf ? (string)Start::token($k, (string)$p['kontext'], $jetzt) : '',
            'bis' => $aufruf ? (int)$p['bis'] : 0, 'patient' => $patient, 'daten' => Speicher::$data, 'aktion' => 'fragebogen', 'titel' => (string)$e['titel'],
            'abgelaufen' => self::BITTE, 'kein_weg' => self::BITTE] + ($jetzt !== null ? ['jetzt' => $jetzt] : []);
    }

    public const BITTE = 'Bitte den Patienten in T2med öffnen und dort „Fragebogen“ klicken; danach hier erneut „In T2med ablegen“.';

    /** Welche Wege gehen gerade für diesen Bogen (fhir, geraet, gdt)? Leer = erst in T2med öffnen. Ohne Anfrage an T2med. @return list<string> */
    public static function wege(\PraxisherzModul $k, array $e, ?array $p, ?int $jetzt = null): array {
        return \PraxisherzRueckweg::moeglich($k, self::kette($k, $e, $p, $jetzt));
    }

    /**
     * PDF und (falls gewünscht) Akteneintrag ablegen, über die Kette der Basis (Aufruf aus T2med, sonst Device Flow, sonst GDT); abweichende
     * Kontaktdaten zur Entscheidung merken. Wirft, wenn das PDF nicht in die Akte ging. Steht das PDF, wird es nie ein zweites Mal geschickt.
     * Ist der Ausgang ungeklärt (PraxisherzUnklar), merkt der Bogen das (Spalte „unklar“): Der Hintergrunddienst fasst ihn nicht mehr an, egal ob
     * von Hand oder vom Dienst abgelegt wurde; von Hand geht es weiter.
     * $platz: null = von Hand (GDT-Datei an den PC dieses Browsers), sonst der gemerkte PC des Bogens (Hintergrund; leer = kein GDT).
     * @return array{extra:list<string>, nicht:list<string>, kontakt:bool, weg:string}
     */
    public static function ablegen(\PraxisherzModul $k, Fhir $fhir, array $e, ?array $p, string $praxis, string $wer, bool $akte = true, ?int $jetzt = null, ?string $platz = null): array {
        if ($p !== null && !Start::passt($e, $p)) throw new \InvalidArgumentException('Der in T2med geöffnete Patient (' . $p['name'] . ') passt nicht zu diesem Fragebogen.');
        $inhalt = Einladungen::antworten($k, $e);
        $id = (string)$e['id'];
        $a = self::kette($k, $e, $p, $jetzt) + ['platz' => $platz === null ? static fn(): string => \PraxisherzGdt::platzHier($k)
            : static fn(): string => $platz !== '' ? $platz : throw new \RuntimeException('Per GDT geht es nicht von selbst: Der PC zu diesem Bogen ist nicht bekannt. Bitte hier „In T2med ablegen“ klicken.')];
        $pdf = Pdf::fragebogen($e, $inhalt, $praxis);
        $steht = false; $benutzt = ['', ''];      // Kontext und Token des Weges, über den das PDF ging (für die Kontaktdaten)
        $extra = $nicht = [];
        $teile = [['name' => 'PDF', 'haupt' => true, 'gdt' => ['pdf' => $pdf],
            'fhir' => static function ($f, string $kontext, string $token) use ($pdf, $e, &$benutzt): void {
                $f->dokumentAblegen($kontext, $token, $pdf, (string)$e['titel'], time());
                $benutzt = [$kontext, $token];
            },
            'gesichert' => static function () use ($id, $wer, $a, &$steht): void { Einladungen::abgelegt($id, $wer, $a['patient']['pid']); $steht = true; }]];
        if ($akte && ($e['bogen']['akte'] ?? true)) {
            $kuerzel = (string)($e['bogen']['kuerzel'] ?? 'FB');
            $text = Boegen::akteText($e['bogen'], $inhalt, (string)$e['titel']);
            $eigene = Boegen::akteEintraege($e['bogen'], $inhalt);
            $zeilen = $text;
            foreach ($eigene as $ein) $zeilen .= "\n" . (string)($ein['titel'] ?? '') . ': ' . (string)($ein['text'] ?? '');
            $teile[] = ['name' => 'Akteneintrag', 'gdt' => ['text' => $zeilen],
                'fhir' => static function ($f, string $kontext, string $token) use ($kuerzel, $text, $eigene, &$benutzt): void {
                    $f->eintragAblegen($kontext, $token, $kuerzel, $text, time(), $eigene);
                    $benutzt = [$kontext, $token];
                },
                'gesichert' => static function (string $weg) use (&$extra, $eigene): void {
                    if ($weg !== 'gdt') $extra[] = $eigene ? 'Akteneinträge geschrieben (' . (count($eigene) + 1) . ').' : 'Akteneintrag geschrieben.';
                }];
            // Antworten mit eigenem Eintragstyp (z. B. Familienanamnese): je Kürzel ein Eintrag; ein unbekanntes Kürzel hält die übrigen nicht auf.
            foreach (Boegen::akteEintraegeTyp($e['bogen'], $inhalt) as $ein) {
                $teile[] = ['name' => 'Eintrag „' . $ein['kuerzel'] . '“', 'zusatz' => true, 'gdt' => ['text' => $ein['kuerzel'] . ': ' . $ein['text']],
                    'fhir' => static fn($f, string $kontext, string $token) => $f->eintragAblegen($kontext, $token, $ein['kuerzel'], $ein['text'], time()),
                    'gesichert' => static function (string $weg) use (&$extra, $ein): void { if ($weg !== 'gdt') $extra[] = 'Eintrag „' . $ein['kuerzel'] . '“ geschrieben.'; }];
            }
        }
        $weg = ''; $satz = ''; $anders = [];
        // Von Hand: solange es läuft (T2med antwortet manchmal erst nach vielen Sekunden), darf der Dienst denselben Bogen nicht auch abschicken.
        if ($platz === null) self::fehler($id, self::UNTERBROCHEN, $jetzt ?? time());
        try {
            $r = \PraxisherzRueckweg::ablegen($k, $a + ['fhir' => $fhir, 'teile' => $teile]);
            [$weg, $anders] = [$r['weg'], $r['patient']];
            $nicht = array_merge($nicht, $r['hinweise']);
            $satz = $r['satz'] !== '' && ($weg !== 'fhir' || $r['grund'] !== '') ? 'In die Akte ' . $r['satz'] . '.' : '';
        } catch (\Throwable $x) {
            if (!$steht) {
                if ($x instanceof \PraxisherzUnklar) {
                    Speicher::pdo()->prepare('UPDATE einladungen SET unklar = ? WHERE id = ?')->execute([$jetzt ?? time(), $id]);
                    self::fehler($id, $x->getMessage(), $jetzt ?? time());
                } elseif ($platz === null) self::fehler($id, (string)$e['auto_fehler'], (int)$e['auto_versuch']);
                throw $x;
            }
            if ($x instanceof \Error) throw $x;
            $nicht[] = 'Akteneintrag: ' . $x->getMessage();      // das PDF liegt schon in der Akte und geht nicht noch einmal hinaus
        }
        $abw = [];
        $lesen = false;      // am abgelegten Bogen steht noch etwas, das von Hand zu tun ist
        if ($benutzt[0] !== '') {
            $t2 = $p !== null && $benutzt[0] === (string)$p['kontext'] ? $p : ($anders ? Start::ohneAkte($benutzt[0], $anders, $jetzt) : null);
            $abw = $t2 !== null ? self::abweichend($e, $inhalt, $t2) : [];
            if ($t2 !== null) self::merker($e, $inhalt, 'steht', array_diff_key(Einladungen::kontakt($e, $inhalt), $abw));
            if ($abw) $abw = self::kontaktRegeln($fhir, $e, $inhalt, $t2, $benutzt[1], $abw, $extra, $nicht);
        } elseif ($abw = self::abweichend($e, $inhalt, $p !== null && !\PraxisherzGdt::istKontext((string)$p['kontext']) ? $p : null)) {
            $abw = self::ohneVergleich($k, $e, $inhalt, $abw, $extra);
            if ($abw === null) {
                $satz .= ' Kontaktdaten aus dem Bogen (stehen im PDF) ändert GDT nicht: bitte in T2med vergleichen und von Hand eintragen.';
                $abw = [];
                $lesen = true;
            }
        }
        if ($abw) self::kontaktSetzen($k, $id, $abw);
        Speicher::pdo()->prepare('UPDATE einladungen SET akte_weg = ? WHERE id = ?')->execute([mb_substr(trim($satz), 0, 400), $id]);
        if ($satz !== '') array_unshift($extra, trim($satz));
        return ['extra' => $extra, 'nicht' => $nicht, 'kontakt' => (bool)$abw, 'weg' => $weg, 'lesen' => $lesen];
    }

    /**
     * Abweichende Kontaktdaten ohne Vergleich mit T2med (Ablage per GDT, oder erst nach dem Ablegen bestätigt): Telefonnummer und E-Mail-Adresse kann GDT nicht ändern.
     * Fragen soll die Patientenkarte; der Rest wird mit FHIR-Zugang für den nächsten Aufruf gemerkt. Was die Einstellung von selbst erledigt, wartet nur auf den Zugang;
     * mit „nie“ fragt auch die Karte nicht. Liefert, was am Bogen offen bleibt; null = bleibt offen, aber ohne Zugang nur von Hand zu erledigen.
     */
    private static function ohneVergleich(\PraxisherzModul $k, array $e, array $inhalt, array $abw, array &$extra): ?array {
        $fhirDa = \PraxisherzGdt::haken($k)['fhir'] || $k->ohneAufruf();
        $regeln = Einladungen::einstellungen();
        $rest = array_diff_key($abw, ['telefon' => 1, 'email' => 1]);
        $werte = array_diff_key($abw, $rest);
        $nach = static fn(array $regel): array => array_filter($werte, static fn(string $art): bool => in_array($regeln['kontakt_' . $art], $regel, true), ARRAY_FILTER_USE_KEY);
        self::merker($e, $inhalt, 'nein', $nach(['nie']));
        $selbst = $fhirDa ? $nach(['ersetzen', 'zusatz', 'nie']) : [];
        $frage = array_diff_key($werte, $selbst, $nach(['nie']));      // „nie“ ohne Zugang: steht im PDF, mehr ist nicht zu tun
        if ($frage) $selbst += array_intersect_key(self::anKarte($e, $inhalt, $frage + $rest, $extra), $werte);
        if (!$selbst) return [];
        return $fhirDa ? $selbst + $rest : null;
    }

    /** Kontaktdaten eines schon abgelegten Bogens gelten erst jetzt (FesteLinks::bestaetigen): Beim Ablegen gingen sie nicht nach T2med, also nachholen. */
    public static function kontaktNachholen(\PraxisherzModul $k, array $e, array $inhalt): void {
        $extra = [];
        if ($e['status'] !== 'abgelegt' || ($e['kontakt_offen'] ?? '') !== '' || !($abw = self::abweichend($e, $inhalt, null))) return;
        if ($abw = self::ohneVergleich($k, $e, $inhalt, $abw, $extra)) self::kontaktSetzen($k, (string)$e['id'], $abw);
    }

    /**
     * Einstellung „Neue Kontaktdaten“ anwenden (je Telefonnummer und E-Mail-Adresse): automatisch ersetzen, zusätzlich eintragen, nur als
     * Akteneintrag – oder Rückfrage: Die stellt die gemeinsame Patientenkarte; liefert, was dafür nicht geht und am Bogen gefragt wird (leer = nichts).
     */
    private static function kontaktRegeln(Fhir $fhir, array $e, array $inhalt, array $patient, string $token, array $abw, array &$extra, array &$nicht): array {
        $regeln = Einladungen::einstellungen();
        $namen = ['telefon' => 'Telefonnummer', 'email' => 'E-Mail-Adresse'];
        $schreiben = $zusatz = $nur = [];
        $eintrag = false;
        foreach ($namen as $art => $_) {
            if (($abw[$art] ?? '') === '') continue;
            $regel = $regeln['kontakt_' . $art];
            if ($regel === 'leer') $regel = ($abw['t2_' . $art] ?? '') === '' ? 'ersetzen' : 'frage';
            if ($regel === 'ersetzen' || $regel === 'zusatz') { $schreiben[$art] = $abw[$art]; if ($regel === 'zusatz') $zusatz[] = $art; }
            elseif ($regel === 'nie') $nur[$art] = $abw[$art];
        }
        try {
            if ($schreiben) {
                $fhir->kontaktSchreiben((string)$patient['pid'], $token, $schreiben['telefon'] ?? '', $schreiben['email'] ?? '', $zusatz);
                self::merker($e, $inhalt, 'steht', $schreiben);
                foreach ($schreiben as $art => $wert) {
                    $extra[] = $namen[$art] . ' in T2med ' . (($abw['t2_' . $art] ?? '') === '' ? 'eingetragen.' : (in_array($art, $zusatz, true) || !self::ersetzt($art, $wert, $patient) ? 'zusätzlich eingetragen.' : 'ersetzt.'));
                    unset($abw[$art]);
                }
            }
            if ($nur) {
                $eintrag = true;
                $fhir->eintragAblegen((string)$patient['kontext'], $token, (string)($e['bogen']['kuerzel'] ?? 'FB'), self::kontaktText($e, $nur['telefon'] ?? '', $nur['email'] ?? ''), time());
                self::merker($e, $inhalt, 'nein', $nur);
                foreach ($nur as $art => $_) unset($abw[$art]);
                $extra[] = 'Neue Kontaktdaten als Akteneintrag geschrieben.';
            }
        } catch (\InvalidArgumentException | \RuntimeException $x) {
            $nicht[] = 'Kontaktdaten: ' . $x->getMessage();
            if ($eintrag && $x instanceof \PraxisherzUnklar) $abw['unklar'] = true;
        }
        if ($nur && (($abw['telefon'] ?? '') !== '' && isset($nur['telefon']) || ($abw['email'] ?? '') !== '' && isset($nur['email']))) return $abw;      // Akteneintrag gescheitert: Die Frage dazu bleibt hier
        return ($abw['telefon'] ?? '') === '' && ($abw['email'] ?? '') === '' ? [] : self::anKarte($e, $inhalt, $abw, $extra);
    }

    /** Akteneintrag mit Kontaktdaten; $e = Einladung oder die fertige erste Zeile (Daten prüfen). */
    public static function kontaktText(array|string $e, string $tel, string $mail): string {
        $zeilen = [is_string($e) ? $e : 'Kontaktdaten laut Fragebogen „' . $e['titel'] . '“ vom ' . date('d.m.Y', (int)$e['ausgefuellt']) . ' (nicht in die Patientendaten übernommen):'];
        if ($tel !== '') $zeilen[] = 'Telefonnummer: ' . $tel;
        if ($mail !== '') $zeilen[] = 'E-Mail-Adresse: ' . $mail;
        return implode("\n", $zeilen);
    }

    /** Entscheidung des Praxisteams merken („ja“ = in T2med ersetzen, „nein“ = nur Akteneintrag); ausgeführt wird mit gültigem Zugang. */
    public static function waehlen(\PraxisherzModul $k, array $e, string $wahl): void {
        $d = self::kontaktOffen($k, $e);
        if (!$d) throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        if (!in_array($wahl, ['ja', 'zusatz', 'nein'], true)) throw new \InvalidArgumentException('Bitte „Ersetzen“, „Zusätzlich“ oder „Nein“ wählen.');
        unset($d['unklar']);
        self::kontaktSetzen($k, (string)$e['id'], ['wahl' => $wahl] + $d);
    }

    /** Ungeklärter Akteneintrag mit Kontaktdaten: Er steht schon in der Akte, die Frage ist erledigt. */
    public static function kontaktErledigt(\PraxisherzModul $k, array $e): void {
        if (empty(self::kontaktOffen($k, $e)['unklar'])) throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        self::kontaktSetzen($k, (string)$e['id'], null);
    }

    /**
     * Angaben, die bei der Ablage per GDT nicht mit T2med verglichen werden konnten, jetzt vergleichen: gleich ⇒ erledigt (true), sonst gilt die
     * Einstellung „Neue Kontaktdaten“ bzw. bleibt die (schon getroffene) Entscheidung. Meldungen in $nicht.
     */
    private static function vergleichen(\PraxisherzModul $k, Fhir $fhir, array $e, array $patient, string $token, array &$nicht = []): bool {
        $d = self::kontaktOffen($k, $e);
        if (empty($d['unbekannt'])) return $d === null;
        $inhalt = Einladungen::antworten($k, $e);
        $neu = self::abweichend($e, $inhalt, $patient);
        self::merker($e, $inhalt, 'steht', array_diff_key(Einladungen::kontakt($e, $inhalt), $neu));
        $neu = array_diff_key($neu, array_diff_key(['telefon' => 1, 'email' => 1], $d));      // was schon an der Patientenkarte steht, nicht noch einmal
        if (($neu['telefon'] ?? '') === '' && ($neu['email'] ?? '') === '') $neu = [];
        $extra = [];
        if ($neu && ($d['wahl'] ?? '') === '') $neu = self::kontaktRegeln($fhir, $e, $inhalt, $patient, $token, $neu, $extra, $nicht);
        elseif ($neu) $neu['wahl'] = $d['wahl'];
        self::kontaktSetzen($k, (string)$e['id'], $neu ?: null);
        return !$neu;
    }

    /** Gewählte Kontakt-Entscheidung ausführen; true = erledigt. Wirft mit verständlicher Meldung. */
    public static function kontaktAusfuehren(\PraxisherzModul $k, Fhir $fhir, array $e, array $patient, string $token): bool {
        if (!empty(self::kontaktOffen($k, $e)['unbekannt'])) {
            if (self::vergleichen($k, $fhir, $e, $patient, $token)) return true;
            $e = Einladungen::eins((string)$e['id']) ?? $e;
        }
        $d = self::kontaktOffen($k, $e);
        if (!$d || !in_array($d['wahl'] ?? '', ['ja', 'zusatz', 'nein'], true)) return false;
        $tel = (string)($d['telefon'] ?? ''); $mail = (string)($d['email'] ?? '');
        if ($d['wahl'] === 'ja') $fhir->kontaktSchreiben((string)$patient['pid'], $token, $tel, $mail);
        elseif ($d['wahl'] === 'zusatz') $fhir->kontaktSchreiben((string)$patient['pid'], $token, $tel, $mail, ['telefon', 'email']);
        else {
            try { $fhir->eintragAblegen((string)$patient['kontext'], $token, (string)($e['bogen']['kuerzel'] ?? 'FB'), self::kontaktText($e, $tel, $mail), time()); }
            catch (\PraxisherzUnklar $x) {
                // Der Eintrag kann schon in der Akte stehen: nicht von selbst wiederholen, die Frage erscheint wieder (mit „Steht schon in der Akte“).
                self::kontaktSetzen($k, (string)$e['id'], ['wahl' => '', 'unklar' => true] + $d);
                throw $x;
            }
        }
        self::merker($e, Einladungen::antworten($k, $e), $d['wahl'] === 'nein' ? 'nein' : 'steht', ['telefon' => $tel, 'email' => $mail]);
        self::kontaktSetzen($k, (string)$e['id'], null);
        return true;
    }

    /**
     * Hintergrund (Dienst jede Minute): ausgefüllte, geprüfte Bögen ablegen und gewählte Kontakt-Entscheidungen ausführen, sobald ein gültiger
     * T2med-Zugang da ist. Liefert nur Zahlen (für das Protokoll, ohne Namen).
     */
    public static function automatisch(\PraxisherzModul $k, Fhir $fhir, string $praxis, ?int $jetzt = null): array {
        $jetzt ??= time();
        $o = ['abgelegt' => 0, 'kontakt' => 0, 'fehler' => 0];
        $pdo = Speicher::pdo();
        $ids = [];
        if (Einladungen::einstellungen()['automatisch']) {
            $ids = $pdo->query("SELECT id FROM einladungen WHERE status = 'ausgefuellt' AND geb_ok = 1")->fetchAll(\PDO::FETCH_COLUMN);
        }
        $ids = array_merge($ids, $pdo->query("SELECT id FROM einladungen WHERE status = 'abgelegt' AND kontakt_offen <> ''")->fetchAll(\PDO::FETCH_COLUMN));
        foreach (array_unique($ids) as $id) {
            $e = Einladungen::eins((string)$id);
            if (!$e || $jetzt - (int)$e['auto_versuch'] < self::PAUSE && $e['auto_fehler'] !== '') continue;
            $offen = $e['status'] === 'ausgefuellt';
            // Ausgang der letzten Ablage ungeklärt (von Hand oder hier): nie von selbst wiederholen, sonst liegt der Bogen doppelt in der Akte.
            if ($offen && (int)$e['unklar'] > 0) continue;
            $p = self::kontextFuer($e, $jetzt);
            if ($offen && (($wege = self::wege($k, $e, $p, $jetzt)) === [] || ($wege === ['gdt'] && !self::platzBekannt($e, $p)))) continue;
            $kontakt = $offen ? null : self::kontaktOffen($k, $e);
            $gewaehlt = in_array($kontakt['wahl'] ?? '', ['ja', 'zusatz', 'nein'], true);
            // Noch nicht mit T2med verglichene Angaben: bei gültigem Aufruf gleich vergleichen, über den Device Flow nur einmal versuchen
            $vergleichen = !$offen && !$gewaehlt && !empty($kontakt['unbekannt'])
                && ($p !== null && Start::token($k, (string)$p['kontext'], $jetzt) !== null || empty($kontakt['versucht']) && self::ohneAkte($k, $e) !== null);
            if (!$offen && !$gewaehlt && !$vergleichen) continue;
            if ($vergleichen) self::kontaktSetzen($k, (string)$id, ['versucht' => true] + $kontakt);
            $meldung = '';
            // Vor dem Versuch vormerken: Bricht der Lauf an diesem Bogen ab (z. B. Speicher erschöpft – nicht abfangbar), überspringt ihn der
            // nächste Lauf für die Pause und kommt zu den anderen Bögen. Nach dem Versuch wird der Vermerk ersetzt bzw. gelöscht.
            $vorgemerkt = $offen;      // nur wenn gleich ein PDF entsteht (dort liegt die schwere Arbeit)
            if ($vorgemerkt) self::fehler((string)$id, self::UNTERBROCHEN, $jetzt);
            try {
                if ($offen) {
                    $r = self::ablegen($k, $fhir, $e, $p, $praxis, 'automatisch', true, $jetzt, (string)$e['platz']);
                    $o['abgelegt']++;
                    $meldung = implode(' ', $r['nicht']);       // PDF liegt; nur der Akteneintrag scheiterte (wird nicht wiederholt, steht als Hinweis da)
                } elseif (([$t2, $token] = self::zugang($k, $fhir, $e, $p, $jetzt)) && $t2 !== null) {
                    $nicht = [];
                    if ($vergleichen ? self::vergleichen($k, $fhir, Einladungen::eins((string)$id) ?? $e, $t2, $token, $nicht) : self::kontaktAusfuehren($k, $fhir, $e, $t2, $token)) $o['kontakt']++;
                    $meldung = implode(' ', $nicht);
                }
            } catch (\InvalidArgumentException | \RuntimeException $x) {
                $o['fehler']++;
                $meldung = $x->getMessage();
            } catch (\Throwable $x) {
                // Unerwarteter Fehler an diesem einen Bogen: die übrigen trotzdem bearbeiten. Meldung ohne Inhalte (nur die Art des Fehlers).
                $o['fehler']++;
                $meldung = 'Dieser Bogen lässt sich nicht automatisch ablegen (' . (new \ReflectionClass($x))->getShortName() . '). Bitte öffnen und von Hand ablegen.';
            }
            if ($vorgemerkt || $meldung !== '' || $e['auto_fehler'] !== '') self::fehler((string)$id, $meldung, $meldung !== '' ? $jetzt : 0);
        }
        return $o;
    }

    /** Weiß Praxisherz, an welchen PC die GDT-Datei dieses Bogens geht (PC des GDT-Auftrags oder der, an dem er verschickt wurde)? */
    public static function platzBekannt(array $e, ?array $p = null): bool {
        return (string)($e['platz'] ?? '') !== '' || ($p !== null && \PraxisherzGdt::istKontext((string)$p['kontext']));
    }

    /** Gültiger FHIR-Zugang für Kontaktdaten: Aufruf aus T2med, sonst Device Flow; [null, ''] = gerade keiner (GDT kann das nicht). */
    public static function zugang(\PraxisherzModul $k, Fhir $fhir, array $e, ?array $p, ?int $jetzt = null): array {
        $token = $p !== null ? Start::token($k, (string)$p['kontext'], $jetzt) : null;
        if ($token !== null) return [$p, $token];
        if (($zugang = self::ohneAkte($k, $e)) === null) return [null, ''];
        if ($p === null || empty($p['ohne_akte'])) {
            $r = $fhir->kontextOhneAkte($zugang, self::patientFuerT2med($e));
            $p = Start::ohneAkte($r['kontext'], $r['patient'], $jetzt);
        }
        return [$p, (string)$zugang['token']];
    }

    private static function fehler(string $id, string $text, int $zeit): void {
        Speicher::pdo()->prepare('UPDATE einladungen SET auto_fehler = ?, auto_versuch = ? WHERE id = ?')->execute([mb_substr($text, 0, 300), $zeit, $id]);
    }

    /** Anzahl offener Kontakt-Entscheidungen (für Hinweise; ohne Entschlüsseln: gewählte zählen mit, bis sie ausgeführt sind). */
    public static function offeneEntscheidungen(): int {
        return (int)Speicher::pdo()->query("SELECT COUNT(*) FROM einladungen WHERE kontakt_offen <> ''")->fetchColumn();
    }
}
