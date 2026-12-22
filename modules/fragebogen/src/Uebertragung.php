<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Übertragung ausgefüllter Fragebögen nach T2med (Wunsch des Nutzers, 02.12.2026): PDF und Akteneintrag gehen von selbst in die Akte, sobald ein
 * Weg dorthin offen ist (Kette der Basis: Aufruf aus T2med bis 4 Stunden, sonst Device Flow, sonst GDT). Weichen Telefonnummer oder E-Mail-Adresse von
 * T2med ab, entscheidet das Praxisteam: „Ja“ ersetzt sie in T2med (PUT Patient, nur telecom), „Zusätzlich“ trägt sie daneben ein, „Nein“ schreibt sie nur als Akteneintrag;
 * unter Einstellungen lässt sich je Angabe festlegen, dass das von selbst geschieht (`Einladungen::KONTAKT_REGELN`).
 * Die offene Entscheidung liegt verschlüsselt an der Einladung (kontakt_offen) und wird beim nächsten gültigen Zugang ausgeführt.
 */
final class Uebertragung {
    /** Nach einem Fehlschlag frühestens nach so vielen Sekunden erneut versuchen (automatisch). */
    public const PAUSE = 600;
    /** Nach einem ungeklärten Ausgang nicht mehr von selbst (zehn Jahre sind länger als jede Aufbewahrung). */
    private const NIE = 3650 * 86400;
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

    /** Telefonnummer und E-Mail aus dem Bogen, die von T2med abweichen (leer = gleich oder nicht angegeben). */
    public static function abweichend(array $e, array $inhalt, array $patient): array {
        $neu = Einladungen::kontakt($e, $inhalt);
        $ziffern = static fn(string $t): string => substr((string)preg_replace('/\D/', '', (string)preg_replace('/^(\+|00)49/', '0', trim($t))), -9);
        $o = [];
        if ($neu['telefon'] !== '' && $ziffern($neu['telefon']) !== $ziffern((string)($patient['telefon'] ?? ''))) $o['telefon'] = $neu['telefon'];
        if ($neu['email'] !== '' && mb_strtolower(trim($neu['email'])) !== mb_strtolower(trim((string)($patient['email'] ?? '')))) $o['email'] = $neu['email'];
        if ($o) $o += ['t2_telefon' => (string)($patient['telefon'] ?? ''), 't2_email' => (string)($patient['email'] ?? ''), 'wahl' => ''];
        return $o;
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
     * @return array{extra:list<string>, nicht:list<string>, kontakt:bool, weg:string}
     */
    public static function ablegen(\PraxisherzModul $k, Fhir $fhir, array $e, ?array $p, string $praxis, string $wer, bool $akte = true, ?int $jetzt = null): array {
        if ($p !== null && !Start::passt($e, $p)) throw new \InvalidArgumentException('Der in T2med geöffnete Patient (' . $p['name'] . ') passt nicht zu diesem Fragebogen.');
        $inhalt = Einladungen::antworten($k, $e);
        $id = (string)$e['id'];
        $a = self::kette($k, $e, $p, $jetzt);
        $pdf = Pdf::fragebogen($e, $inhalt, $praxis);
        $steht = false; $benutzt = ['', ''];      // Kontext und Token des Weges, über den das PDF ging (für die Kontaktdaten)
        $extra = $nicht = [];
        $teile = [['name' => 'PDF', 'gdt' => ['pdf' => $pdf],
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
                'fhir' => static fn($f, string $kontext, string $token) => $f->eintragAblegen($kontext, $token, $kuerzel, $text, time(), $eigene),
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
        try {
            $r = \PraxisherzRueckweg::ablegen($k, $a + ['fhir' => $fhir, 'teile' => $teile]);
            [$weg, $anders] = [$r['weg'], $r['patient']];
            $nicht = array_merge($nicht, $r['hinweise']);
            $satz = $r['satz'] !== '' && ($weg !== 'fhir' || $r['grund'] !== '') ? 'In die Akte ' . $r['satz'] . '.' : '';
        } catch (\InvalidArgumentException | \RuntimeException $x) {
            if (!$steht) throw $x;
            $nicht[] = 'Akteneintrag: ' . $x->getMessage();      // das PDF liegt schon in der Akte und geht nicht noch einmal hinaus
        }
        $abw = [];
        if ($benutzt[0] !== '') {
            $t2 = $p !== null && $benutzt[0] === (string)$p['kontext'] ? $p : ($anders ? Start::ohneAkte($benutzt[0], $anders, $jetzt) : null);
            $abw = $t2 !== null ? self::abweichend($e, $inhalt, $t2) : [];
            if ($abw) $abw = self::kontaktRegeln($fhir, $e, $t2, $benutzt[1], $abw, $extra, $nicht);
        } elseif ($abw = self::abweichend($e, $inhalt, $p ?? [])) {
            // Nur GDT: Telefonnummer und E-Mail-Adresse kann GDT nicht ändern. Mit FHIR-Zugang zur Entscheidung merken (nächster Aufruf), sonst sagen.
            if (!(\PraxisherzGdt::haken($k)['fhir'] || $k->ohneAufruf())) {
                $satz .= ' Kontaktdaten aus dem Bogen (stehen im PDF) ändert GDT nicht: bitte in T2med vergleichen und von Hand eintragen.';
                $abw = [];
            }
        }
        if ($abw) self::kontaktSetzen($k, $id, $abw);
        Speicher::pdo()->prepare('UPDATE einladungen SET akte_weg = ? WHERE id = ?')->execute([mb_substr(trim($satz), 0, 400), $id]);
        if ($satz !== '') array_unshift($extra, trim($satz));
        return ['extra' => $extra, 'nicht' => $nicht, 'kontakt' => (bool)$abw, 'weg' => $weg];
    }

    /**
     * Einstellung „Neue Kontaktdaten“ anwenden (je Telefonnummer und E-Mail-Adresse): automatisch ersetzen, zusätzlich eintragen, nur als
     * Akteneintrag – oder Rückfrage. Liefert, was für die Rückfrage übrig bleibt (leer = nichts). Scheitert T2med, bleibt die Angabe zur Rückfrage.
     */
    private static function kontaktRegeln(Fhir $fhir, array $e, array $patient, string $token, array $abw, array &$extra, array &$nicht): array {
        $regeln = Einladungen::einstellungen();
        $namen = ['telefon' => 'Telefonnummer', 'email' => 'E-Mail-Adresse'];
        $schreiben = $zusatz = $nur = [];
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
                foreach ($schreiben as $art => $_) { $extra[] = $namen[$art] . ' in T2med ' . (in_array($art, $zusatz, true) && ($abw['t2_' . $art] ?? '') !== '' ? 'zusätzlich eingetragen.' : (($abw['t2_' . $art] ?? '') === '' ? 'eingetragen.' : 'ersetzt.')); unset($abw[$art]); }
            }
            if ($nur) {
                $fhir->eintragAblegen((string)$patient['kontext'], $token, (string)($e['bogen']['kuerzel'] ?? 'FB'), self::kontaktText($e, $nur['telefon'] ?? '', $nur['email'] ?? ''), time());
                foreach ($nur as $art => $_) unset($abw[$art]);
                $extra[] = 'Neue Kontaktdaten als Akteneintrag geschrieben.';
            }
        } catch (\InvalidArgumentException | \RuntimeException $x) {
            $nicht[] = 'Kontaktdaten: ' . $x->getMessage();
        }
        return ($abw['telefon'] ?? '') === '' && ($abw['email'] ?? '') === '' ? [] : $abw;
    }

    private static function kontaktText(array $e, string $tel, string $mail): string {
        $zeilen = ['Kontaktdaten laut Fragebogen „' . $e['titel'] . '“ vom ' . date('d.m.Y', (int)$e['ausgefuellt']) . ' (nicht in die Patientendaten übernommen):'];
        if ($tel !== '') $zeilen[] = 'Telefonnummer: ' . $tel;
        if ($mail !== '') $zeilen[] = 'E-Mail-Adresse: ' . $mail;
        return implode("\n", $zeilen);
    }

    /** Entscheidung des Praxisteams merken („ja“ = in T2med ersetzen, „nein“ = nur Akteneintrag); ausgeführt wird mit gültigem Zugang. */
    public static function waehlen(\PraxisherzModul $k, array $e, string $wahl): void {
        $d = self::kontaktOffen($k, $e);
        if (!$d) throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        if (!in_array($wahl, ['ja', 'zusatz', 'nein'], true)) throw new \InvalidArgumentException('Bitte „Ersetzen“, „Zusätzlich“ oder „Nein“ wählen.');
        self::kontaktSetzen($k, (string)$e['id'], ['wahl' => $wahl] + $d);
    }

    /** Gewählte Kontakt-Entscheidung ausführen; true = erledigt. Wirft mit verständlicher Meldung. */
    public static function kontaktAusfuehren(\PraxisherzModul $k, Fhir $fhir, array $e, array $patient, string $token): bool {
        $d = self::kontaktOffen($k, $e);
        if (!$d || !in_array($d['wahl'] ?? '', ['ja', 'zusatz', 'nein'], true)) return false;
        $tel = (string)($d['telefon'] ?? ''); $mail = (string)($d['email'] ?? '');
        if ($d['wahl'] === 'ja') $fhir->kontaktSchreiben((string)$patient['pid'], $token, $tel, $mail);
        elseif ($d['wahl'] === 'zusatz') $fhir->kontaktSchreiben((string)$patient['pid'], $token, $tel, $mail, ['telefon', 'email']);
        else $fhir->eintragAblegen((string)$patient['kontext'], $token, (string)($e['bogen']['kuerzel'] ?? 'FB'), self::kontaktText($e, $tel, $mail), time());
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
            $p = self::kontextFuer($e, $jetzt);
            $offen = $e['status'] === 'ausgefuellt';
            if ($offen && self::wege($k, $e, $p, $jetzt) === []) continue;
            if (!$offen && !in_array(self::kontaktOffen($k, $e)['wahl'] ?? '', ['ja', 'zusatz', 'nein'], true)) continue;
            $meldung = '';
            $spaeter = 0;
            // Vor dem Versuch vormerken: Bricht der Lauf an diesem Bogen ab (z. B. Speicher erschöpft – nicht abfangbar), überspringt ihn der
            // nächste Lauf für die Pause und kommt zu den anderen Bögen. Nach dem Versuch wird der Vermerk ersetzt bzw. gelöscht.
            $vorgemerkt = $offen;      // nur wenn gleich ein PDF entsteht (dort liegt die schwere Arbeit)
            if ($vorgemerkt) self::fehler((string)$id, self::UNTERBROCHEN, $jetzt);
            try {
                if ($offen) {
                    $r = self::ablegen($k, $fhir, $e, $p, $praxis, 'automatisch', true, $jetzt);
                    $o['abgelegt']++;
                    $meldung = implode(' ', $r['nicht']);       // PDF liegt; nur der Akteneintrag scheiterte (wird nicht wiederholt, steht als Hinweis da)
                } elseif (([$t2, $token] = self::zugang($k, $fhir, $e, $p, $jetzt)) && $t2 !== null && self::kontaktAusfuehren($k, $fhir, $e, $t2, $token)) $o['kontakt']++;
            } catch (\PraxisherzUnklar $x) {
                // Ausgang ungeklärt: nie von selbst wiederholen, sonst liegt der Bogen doppelt in der Akte. Von Hand geht es weiter.
                $o['fehler']++;
                $meldung = $x->getMessage();
                $spaeter = self::NIE;
            } catch (\InvalidArgumentException | \RuntimeException $x) {
                $o['fehler']++;
                $meldung = $x->getMessage();
            } catch (\Throwable $x) {
                // Unerwarteter Fehler an diesem einen Bogen: die übrigen trotzdem bearbeiten. Meldung ohne Inhalte (nur die Art des Fehlers).
                $o['fehler']++;
                $meldung = 'Dieser Bogen lässt sich nicht automatisch ablegen (' . (new \ReflectionClass($x))->getShortName() . '). Bitte öffnen und von Hand ablegen.';
            }
            if ($vorgemerkt || $meldung !== '' || $e['auto_fehler'] !== '') self::fehler((string)$id, $meldung, $meldung !== '' ? $jetzt + $spaeter : 0);
        }
        return $o;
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
