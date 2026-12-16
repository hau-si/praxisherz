<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Übertragung ausgefüllter Fragebögen nach T2med (Wunsch des Nutzers, 02.12.2026): PDF und Akteneintrag gehen von selbst in die Akte, sobald ein
 * gültiger T2med-Zugang für diesen Patienten vorliegt (Start aus T2med, höchstens 4 Stunden alt). Weichen Telefonnummer oder E-Mail-Adresse von
 * T2med ab, entscheidet das Praxisteam: „Ja“ ersetzt sie in T2med (PUT Patient, nur telecom), „Zusätzlich“ trägt sie daneben ein, „Nein“ schreibt sie nur als Akteneintrag;
 * unter Einstellungen lässt sich je Angabe festlegen, dass das von selbst geschieht (`Einladungen::KONTAKT_REGELN`).
 * Die offene Entscheidung liegt verschlüsselt an der Einladung (kontakt_offen) und wird beim nächsten gültigen Zugang ausgeführt.
 */
final class Uebertragung {
    /** Nach einem Fehlschlag frühestens nach so vielen Sekunden erneut versuchen (automatisch). */
    public const PAUSE = 600;
    /** Vermerk, solange ein Versuch läuft; bleibt nur stehen, wenn der Lauf an diesem Bogen abgebrochen ist. */
    public const UNTERBROCHEN = 'Die automatische Ablage wurde bei diesem Bogen unterbrochen. Sie wird später erneut versucht; sonst bitte von Hand ablegen.';

    /**
     * Ablegen ohne geöffnete Akte (Device Flow der Basis, Einstellung „ohne_akte“, nur nach Freigabe durch T2med): Zugang der Basis, wenn
     * eingeschaltet und die Einladung die T2med-ID des Patienten (aus einem Aufruf aus der Akte) und ein Geburtsdatum hat; sonst null.
     */
    public static function ohneAkte(\PraxisherzModul $k, array $e): ?array {
        if (!Einladungen::einstellungen()['ohne_akte'] || !method_exists(Fhir::class, 'kontextOhneAkte')) return null;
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

    /** Ist der Zugang „GDT“ gewählt (Einrichtung → T2med → Zugang je Modul)? */
    public static function gdt(\PraxisherzModul $k): bool { return class_exists('PraxisherzGdt') && \PraxisherzGdt::aktiv($k); }

    /**
     * Zugang „GDT“: Kann dieser Bogen an T2med? An den Auftrag aus T2med ($p mit Kontext „gdt-…“, passender Patient) oder ohne Auftrag
     * nach Patientennummer (Einladung aus dem Telefonbuch bzw. aus einem früheren Aufruf). '' = ja, sonst der Grund.
     */
    public static function gdtHindernis(array $e, ?array $p): string {
        if ($p !== null && \PraxisherzGdt::istKontext((string)$p['kontext'])) return Start::passt($e, $p) ? '' : 'Der in T2med aufgerufene Patient (' . $p['name'] . ') passt nicht zu diesem Fragebogen.';
        return (string)($e['nummer'] ?? '') !== '' ? '' : 'Bitte in T2med beim Patienten das Gerät „Praxisherz Fragebogen“ aufrufen; danach hier erneut „In T2med ablegen“.';
    }

    /**
     * Zugang „GDT“: PDF mit dem Text des Akteneintrags (auch der Einträge mit eigenem Typ, als Zeilen) als Ergebnis des Geräts.
     * Kontaktdaten kann GDT nicht ändern; sie stehen im PDF.
     * @return array{extra:list<string>, nicht:list<string>, kontakt:bool}
     */
    public static function gdtAblegen(\PraxisherzModul $k, array $e, ?array $p, string $praxis, string $wer, bool $akte = true, ?int $jetzt = null): array {
        $grund = self::gdtHindernis($e, $p);
        if ($grund !== '') throw new \InvalidArgumentException($grund);
        $inhalt = Einladungen::antworten($k, $e);
        $text = '';
        if ($akte && ($e['bogen']['akte'] ?? true)) {
            $text = Boegen::akteText($e['bogen'], $inhalt, (string)$e['titel']);
            foreach (Boegen::akteEintraege($e['bogen'], $inhalt) as $ein) $text .= "\n" . (string)($ein['titel'] ?? '') . ': ' . (string)($ein['text'] ?? '');
            foreach (Boegen::akteEintraegeTyp($e['bogen'], $inhalt) as $ein) $text .= "\n" . $ein['kuerzel'] . ': ' . $ein['text'];
        }
        $teile = preg_split('/\s+/u', trim((string)$e['name'])) ?: [];
        $nach = (string)array_pop($teile);
        $patient = ['nummer' => (string)($e['nummer'] ?? ''), 'nachname' => $nach, 'vorname' => implode(' ', $teile), 'geburtsdatum' => (string)$e['geburtsdatum'],
            'geschlecht' => ['w' => 'female', 'm' => 'male', 'd' => 'other'][(string)($e['geschlecht'] ?? '')] ?? 'unknown'];
        \PraxisherzGdt::zurueck($k, Speicher::$data, $p !== null ? (string)$p['kontext'] : '', $patient, 'fragebogen', $text,
            Pdf::fragebogen($e, $inhalt, $praxis), (string)$e['titel'], '', $jetzt);
        Einladungen::abgelegt((string)$e['id'], $wer, '');
        return ['extra' => ['Per GDT an T2med übergeben.'], 'nicht' => [], 'kontakt' => false];
    }

    /**
     * PDF und (falls gewünscht) Akteneintrag ablegen; abweichende Kontaktdaten zur Entscheidung merken. Wirft bei Fehlern des PDFs.
     * @return array{extra:list<string>, nicht:list<string>, kontakt:bool}
     */
    public static function ablegen(\PraxisherzModul $k, Fhir $fhir, array $e, array $patient, string $token, string $praxis, string $wer, bool $akte = true): array {
        $inhalt = Einladungen::antworten($k, $e);
        $kontext = (string)$patient['kontext'];
        $fhir->dokumentAblegen($kontext, $token, Pdf::fragebogen($e, $inhalt, $praxis), (string)$e['titel'], time());
        Einladungen::abgelegt((string)$e['id'], $wer, (string)$patient['pid']);
        $extra = $nicht = [];
        if ($akte && ($e['bogen']['akte'] ?? true)) {
            try {
                $fhir->eintragAblegen($kontext, $token, (string)($e['bogen']['kuerzel'] ?? 'FB'), Boegen::akteText($e['bogen'], $inhalt, (string)$e['titel']), time(), $eigene = Boegen::akteEintraege($e['bogen'], $inhalt));
                $extra[] = $eigene ? 'Akteneinträge geschrieben (' . (count($eigene) + 1) . ').' : 'Akteneintrag geschrieben.';
            } catch (\InvalidArgumentException | \RuntimeException $x) {
                $nicht[] = 'Akteneintrag: ' . $x->getMessage();
            }
            // Antworten mit eigenem Eintragstyp (z. B. Familienanamnese): je Kürzel ein Eintrag; ein unbekanntes Kürzel hält die übrigen nicht auf.
            foreach (Boegen::akteEintraegeTyp($e['bogen'], $inhalt) as $ein) {
                try {
                    $fhir->eintragAblegen($kontext, $token, $ein['kuerzel'], $ein['text'], time());
                    $extra[] = 'Eintrag „' . $ein['kuerzel'] . '“ geschrieben.';
                } catch (\InvalidArgumentException | \RuntimeException $x) {
                    $nicht[] = 'Eintrag „' . $ein['kuerzel'] . '“: ' . $x->getMessage();
                }
            }
        }
        $abw = self::abweichend($e, $inhalt, $patient);
        if ($abw) $abw = self::kontaktRegeln($fhir, $e, $patient, $token, $abw, $extra, $nicht);
        if ($abw) self::kontaktSetzen($k, (string)$e['id'], $abw);
        return ['extra' => $extra, 'nicht' => $nicht, 'kontakt' => (bool)$abw];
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
            if (self::gdt($k)) {
                // Zugang „GDT“: nur ausgefüllte Bögen; Kontaktdaten kann GDT nicht ändern.
                if ($e['status'] !== 'ausgefuellt' || self::gdtHindernis($e, $p) !== '') continue;
                try {
                    self::gdtAblegen($k, $e, $p, $praxis, 'automatisch', true, $jetzt);
                    $o['abgelegt']++;
                    if ($e['auto_fehler'] !== '') self::fehler((string)$id, '', 0);
                } catch (\Throwable $x) {
                    $o['fehler']++;
                    self::fehler((string)$id, $x instanceof \RuntimeException || $x instanceof \InvalidArgumentException ? $x->getMessage() : 'Dieser Bogen lässt sich nicht automatisch ablegen.', $jetzt);
                }
                continue;
            }
            $token = $p ? Start::token($k, (string)$p['kontext']) : null;
            if (($p === null || $token === null) && ($zugang = self::ohneAkte($k, $e)) !== null) {
                // ohne geöffnete Akte (Device Flow der Basis): Kontext über die T2med-ID des Patienten, Geburtsdatum geprüft
                try {
                    if ($p === null) {
                        $r = $fhir->kontextOhneAkte($zugang, self::patientFuerT2med($e));
                        $p = Start::ohneAkte($r['kontext'], $r['patient'], $jetzt);
                    }
                    $token = (string)$zugang['token'];
                } catch (\InvalidArgumentException | \RuntimeException $x) {
                    $o['fehler']++;
                    self::fehler((string)$id, $x->getMessage(), $jetzt);
                    continue;
                }
            }
            if (!$p || $token === null) continue;
            $meldung = '';
            // Vor dem Versuch vormerken: Bricht der Lauf an diesem Bogen ab (z. B. Speicher erschöpft – nicht abfangbar), überspringt ihn der
            // nächste Lauf für die Pause und kommt zu den anderen Bögen. Nach dem Versuch wird der Vermerk ersetzt bzw. gelöscht.
            $vorgemerkt = $e['status'] === 'ausgefuellt';      // nur wenn gleich ein PDF entsteht (dort liegt die schwere Arbeit)
            if ($vorgemerkt) self::fehler((string)$id, self::UNTERBROCHEN, $jetzt);
            try {
                if ($e['status'] === 'ausgefuellt') {
                    $r = self::ablegen($k, $fhir, $e, $p, $token, $praxis, 'automatisch');
                    $o['abgelegt']++;
                    $meldung = implode(' ', $r['nicht']);       // PDF liegt; nur der Akteneintrag scheiterte (wird nicht wiederholt, steht als Hinweis da)
                    $e = Einladungen::eins((string)$id) ?? $e;
                }
                if (self::kontaktAusfuehren($k, $fhir, $e, $p, $token)) $o['kontakt']++;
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

    private static function fehler(string $id, string $text, int $zeit): void {
        Speicher::pdo()->prepare('UPDATE einladungen SET auto_fehler = ?, auto_versuch = ? WHERE id = ?')->execute([mb_substr($text, 0, 300), $zeit, $id]);
    }

    /** Anzahl offener Kontakt-Entscheidungen (für Hinweise; ohne Entschlüsseln: gewählte zählen mit, bis sie ausgeführt sind). */
    public static function offeneEntscheidungen(): int {
        return (int)Speicher::pdo()->query("SELECT COUNT(*) FROM einladungen WHERE kontakt_offen <> ''")->fetchColumn();
    }
}
