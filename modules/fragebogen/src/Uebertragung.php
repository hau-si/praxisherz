<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Übertragung ausgefüllter Fragebögen nach T2med (Wunsch des Nutzers, 02.12.2026): PDF und Akteneintrag gehen von selbst in die Akte, sobald ein
 * Weg dorthin offen ist (Kette der Basis: Aufruf aus T2med bis 4 Stunden, sonst Device Flow, sonst GDT). Weichen Telefonnummer oder E-Mail-Adresse von
 * T2med ab, entscheidet das Praxisteam: „Ja“ ersetzt sie in T2med (PUT Patient, nur telecom), „Zusätzlich“ trägt sie daneben ein, „Nein“ schreibt sie nur als Akteneintrag;
 * unter Einstellungen → Neue Kontaktdaten lässt sich je Angabe festlegen, dass das von selbst geschieht (`Einladungen::KONTAKT_REGELN`).
 * Die offene Entscheidung liegt verschlüsselt an der Einladung (kontakt_offen) und wird beim nächsten gültigen Zugang ausgeführt.
 *
 * Die Spalte „marke“ hält vor jedem Schreiben fest, welcher Teil gerade hinausgeht (\PraxisherzMarke: PDF, Akteneintrag, eigene Einträge, Kontaktdaten). Bricht der Dienst ab oder
 * bleibt die Antwort aus, schreibt niemand von selbst noch einmal: Am Bogen steht „Steht der Eintrag in T2med?“. Sicher Abgelehntes wiederholt der Dienst höchstens \PraxisherzMarke::VERSUCHE-mal.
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
        // Bisheriger Wert = der, den „Ersetzen“ ersetzt (Handy nur Handy, Festnetz nur Festnetz)
        if ($o) $o += ['t2_telefon' => \PraxisherzFhir::kontaktAlt('telefon', $o['telefon'] ?? '', $patient ?? []), 't2_email' => \PraxisherzFhir::kontaktAlt('email', $o['email'] ?? '', $patient ?? []), 'wahl' => ''] + ($patient === null ? ['unbekannt' => true] : []);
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

    /** Wie kontaktSetzen(), aber nur auf dem Stand, den $e zeigt: Knopf und Dienst (oder zwei Klicks) schreiben so nie beide denselben Akteneintrag. */
    private static function kontaktBelegen(\PraxisherzModul $k, array $e, array $d): void {
        $s = Speicher::pdo()->prepare('UPDATE einladungen SET kontakt_offen = ? WHERE id = ? AND kontakt_offen = ? AND marke = ?');
        $s->execute([$k->verschluesseln((string)json_encode($d, JSON_UNESCAPED_UNICODE), 'antworten'), (string)$e['id'], (string)($e['kontakt_offen'] ?? ''), (string)($e['marke'] ?? '')]);
        if ($s->rowCount() !== 1) throw new \RuntimeException(\PraxisherzMarke::LAEUFT);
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
     * Ist der Ausgang ungeklärt, merkt der Bogen das (Spalten „marke“ und „unklar“): Weder der Dienst noch der Knopf schreiben noch einmal, erst sieht jemand nach (nachgesehen()).
     * An einem schon abgelegten Bogen geht nur hinaus, was noch fehlt.
     * $platz: null = von Hand (GDT-Datei an den PC dieses Browsers), sonst der gemerkte PC des Bogens (Hintergrund; leer = kein GDT).
     * @return array{extra:list<string>, nicht:list<string>, kontakt:bool, weg:string}
     */
    public static function ablegen(\PraxisherzModul $k, Fhir $fhir, array $e, ?array $p, string $praxis, string $wer, bool $akte = true, ?int $jetzt = null, ?string $platz = null): array {
        if ($p !== null && !Start::passt($e, $p)) throw new \InvalidArgumentException('Der in T2med geöffnete Patient (' . $p['name'] . ') passt nicht zu diesem Fragebogen.');
        $inhalt = Einladungen::antworten($k, $e);
        $id = (string)$e['id'];
        $marke = self::marke($e);
        $weiter = $e['status'] === 'abgelegt';
        // Von Hand ohne Akteneintrag: Was früher angemeldet war, bleibt weg
        if (!$akte && ($weg = array_values(array_diff($marke->fehlt(), ['PDF', self::KONTAKT])))) $marke->setzen($weg, 'aus', $jetzt ?? time());
        if ($platz === null) $marke->vonVorn();
        $marke->anmelden([self::KONTAKT]);
        $a = self::kette($k, $e, $p, $jetzt) + ['marke' => $marke, 'platz' => $platz === null ? static fn(): string => \PraxisherzGdt::platzHier($k)
            : static fn(): string => $platz !== '' ? $platz : throw new \RuntimeException('Per GDT geht es nicht von selbst: Der PC zu diesem Bogen ist nicht bekannt. Bitte hier „In T2med ablegen“ klicken.')];
        $pdf = Pdf::fragebogen($e, $inhalt, $praxis);
        $steht = false; $benutzt = ['', ''];      // Kontext und Token des Weges, über den das PDF ging (für die Kontaktdaten)
        $extra = $nicht = [];
        $teile = [['name' => 'PDF', 'haupt' => true, 'gdt' => ['pdf' => $pdf],
            'fhir' => static function ($f, string $kontext, string $token) use ($pdf, $e, &$benutzt): void {
                $f->dokumentAblegen($kontext, $token, $pdf, (string)$e['titel'], time());
                $benutzt = [$kontext, $token];
            },
            'gesichert' => static function () use ($id, $wer, $a, $weiter, &$steht): void { if (!$weiter) Einladungen::abgelegt($id, $wer, $a['patient']['pid']); $steht = true; }]];
        if ($akte && ($e['bogen']['akte'] ?? true)) {
            $kuerzel = (string)($e['bogen']['kuerzel'] ?? 'FB');
            $text = Boegen::akteText($e['bogen'], $inhalt + ['tag' => date('Y-m-d', (int)$e['ausgefuellt'] ?: time())], (string)$e['titel']);
            $eigene = Boegen::akteEintraege($e['bogen'], $inhalt);
            $zeilen = $text;
            foreach ($eigene as $ein) $zeilen .= "\n" . (string)($ein['titel'] ?? '') . ': ' . (string)($ein['text'] ?? '');
            $teile[] = ['name' => 'Akteneintrag', 'gdt' => ['text' => $zeilen],
                'fhir' => static function ($f, string $kontext, string $token) use ($kuerzel, $text, $eigene, &$benutzt): void {
                    $f->eintragAblegen($kontext, $token, $kuerzel, $text, time(), $eigene);
                    $benutzt = [$kontext, $token];
                },
                'gesichert' => static function (string $weg) use (&$extra, $eigene): void {
                    if (!in_array($weg, ['gdt', 'steht'], true)) $extra[] = $eigene ? 'Akteneinträge geschrieben (' . (count($eigene) + 1) . ').' : 'Akteneintrag geschrieben.';
                }];
            // Antworten mit eigenem Eintragstyp (z. B. Familienanamnese): je Kürzel ein Eintrag; ein unbekanntes Kürzel hält die übrigen nicht auf.
            foreach (Boegen::akteEintraegeTyp($e['bogen'], $inhalt) as $ein) {
                $teile[] = ['name' => 'Eintrag „' . $ein['kuerzel'] . '“', 'zusatz' => true, 'gdt' => ['text' => $ein['kuerzel'] . ': ' . $ein['text']],
                    'fhir' => static fn($f, string $kontext, string $token) => $f->eintragAblegen($kontext, $token, $ein['kuerzel'], $ein['text'], time()),
                    'gesichert' => static function (string $weg) use (&$extra, $ein): void { if (!in_array($weg, ['gdt', 'steht'], true)) $extra[] = 'Eintrag „' . $ein['kuerzel'] . '“ geschrieben.'; }];
            }
        }
        if ($weiter) $teile = array_values(array_filter($teile, static fn(array $t): bool => !$marke->ausgelassen($t['name'])));      // abgelehnt oder von Hand weggelassen
        $weg = ''; $satz = ''; $anders = [];
        // Von Hand: solange es läuft (T2med antwortet manchmal erst nach vielen Sekunden), darf der Dienst denselben Bogen nicht auch abschicken.
        if ($platz === null) self::fehler($id, self::UNTERBROCHEN, $jetzt ?? time());
        try {
            $r = \PraxisherzRueckweg::ablegen($k, $a + ['fhir' => $fhir, 'teile' => $teile]);
            [$weg, $anders] = [$r['weg'], $r['patient']];
            $nicht = array_merge($nicht, $r['hinweise']);
            $satz = $r['satz'] !== '' && ($weg !== 'fhir' || $r['grund'] !== '') ? 'In die Akte ' . $r['satz'] . '.' : '';
        } catch (\Throwable $x) {
            if ($x->getMessage() === \PraxisherzMarke::LAEUFT) throw $x;      // ein anderer Lauf ist dran: Dessen Stand nicht anfassen
            if ($marke->abgebrochen($jetzt ?? time())) {
                if (!$x instanceof \RuntimeException) $x = new \PraxisherzUnklar(\PraxisherzMarke::HINWEIS);
                self::unklar($id, $x->getMessage(), $jetzt ?? time());
            } elseif (!$steht && $platz === null) self::fehler($id, (string)$e['auto_fehler'], (int)$e['auto_versuch']);
            if (!$steht || $x instanceof \Error) throw $x;
            $nicht[] = 'Akteneintrag: ' . $x->getMessage();      // das PDF liegt schon in der Akte und geht nicht noch einmal hinaus; der Dienst holt nur den Eintrag nach
        }
        // Aus T2med steht jetzt fest, welche Patientennummer es ist; was schon in der Akte liegt, stört ein Fehler hier nicht
        if ((string)$e['nummer'] === '') try { Vorsorge::nummerSetzen($k, $e, (string)(($p['nummer'] ?? '') ?: ($anders['nummer'] ?? ''))); } catch (\Throwable) { /* der Abgleich holt es nach */ }
        // Beim letzten Mal an den Kontaktdaten abgebrochen, und am Bogen steht schon eine Frage dazu: die gilt
        if (!$marke->steht(self::KONTAKT) && $weiter && ($e['kontakt_offen'] ?? '') !== '') $marke->setzen([self::KONTAKT], 'ok', $jetzt ?? time());
        if ($marke->steht(self::KONTAKT)) return self::fertig($id, $platz, $marke, $satz, $extra, $nicht, [], $weg, false, $jetzt ?? time());
        $abw = [];
        $lesen = false;      // am abgelegten Bogen steht noch etwas, das von Hand zu tun ist
        if ($benutzt[0] === '' && $weg === '' && $a['token'] !== '') $benutzt = [$a['kontext'], $a['token']];      // PDF und Einträge standen schon, nur der Vergleich fehlt noch
        if ($benutzt[0] !== '') {
            $t2 = $p !== null && $benutzt[0] === (string)$p['kontext'] ? $p : ($anders ? Start::ohneAkte($benutzt[0], $anders, $jetzt) : null);
            $abw = $t2 !== null ? self::abweichend($e, $inhalt, $t2) : [];
            if ($t2 !== null) self::merker($e, $inhalt, 'steht', array_diff_key(Einladungen::kontakt($e, $inhalt), $abw));
            if ($abw) $abw = self::kontaktRegeln($k, $fhir, ['marke' => $marke->text()] + $e, $inhalt, $t2, $benutzt[1], $abw, $extra, $nicht);
        } elseif ($abw = self::abweichend($e, $inhalt, $p !== null && !\PraxisherzGdt::istKontext((string)$p['kontext']) ? $p : null)) {
            $abw = self::ohneVergleich($k, $e, $inhalt, $abw, $extra);
            if ($abw === null) {
                $satz .= ' Kontaktdaten aus dem Bogen (stehen im PDF) ändert GDT nicht: bitte in T2med vergleichen und von Hand eintragen.';
                $abw = [];
                $lesen = true;
            }
        }
        self::kontaktSetzen($k, $id, $abw ?: null);
        $marke->setzen([self::KONTAKT], 'ok', $jetzt ?? time());
        return self::fertig($id, $platz, $marke, $satz, $extra, $nicht, $abw, $weg, $lesen, $jetzt ?? time());
    }

    private static function fertig(string $id, ?string $platz, \PraxisherzMarke $marke, string $satz, array $extra, array $nicht, array $abw, string $weg, bool $lesen, int $jetzt): array {
        $satz = trim($satz);
        if ($satz !== '') {
            Speicher::pdo()->prepare('UPDATE einladungen SET akte_weg = ? WHERE id = ?')->execute([mb_substr($satz, 0, 400), $id]);
            array_unshift($extra, $satz);
        }
        // Von Hand: Der Vermerk „unterbrochen“ gilt nicht mehr; fehlt noch ein Teil, bleibt der Grund stehen (der Dienst holt ihn nach)
        if ($platz === null && !$marke->unklar()) self::fehler($id, $marke->fehlt() ? implode(' ', $nicht) : '', $marke->fehlt() ? $jetzt : 0);
        return ['extra' => $extra, 'nicht' => $nicht, 'kontakt' => (bool)$abw, 'weg' => $weg, 'lesen' => $lesen];
    }

    /** Name des Vergleichs der Kontaktdaten in der Marke: Bricht der Dienst nach dem PDF ab, wird er nachgeholt. */
    private const KONTAKT = 'Kontaktdaten';

    /** Was von diesem Bogen sicher in der Akte steht und was offen ist; gespeichert wird nur, wenn niemand anders dazwischenkam. */
    public static function marke(array $e): \PraxisherzMarke {
        $id = (string)$e['id'];
        return new \PraxisherzMarke((string)($e['marke'] ?? ''), static function (string $neu, string $alt) use ($id): bool {
            $s = Speicher::pdo()->prepare('UPDATE einladungen SET marke = ? WHERE id = ? AND marke = ?');
            $s->execute([$neu, $id, $alt]);
            return $s->rowCount() === 1;
        });
    }

    /** Ausgang offen: Der Dienst fasst den Bogen nicht mehr an, eine Person sieht nach. */
    private static function unklar(string $id, string $meldung, int $jetzt): void {
        Speicher::pdo()->prepare('UPDATE einladungen SET unklar = ? WHERE id = ?')->execute([$jetzt, $id]);
        self::fehler($id, $meldung, $jetzt);
    }

    /**
     * Jemand hat in T2med nachgesehen („Steht der Eintrag in T2med?“). Ja: gilt als geschrieben; Nein: genau dieser Teil geht noch einmal hinaus. Danach folgt gleich, was noch fehlt.
     * @return array|null Ergebnis wie ablegen(); null = es fehlt nichts mehr
     */
    public static function nachgesehen(\PraxisherzModul $k, Fhir $fhir, string $id, bool $steht, string $kennung, string $praxis, string $wer, ?int $jetzt = null): ?array {
        $e = Einladungen::eins($id);
        if (!$e || !in_array($e['status'], ['ausgefuellt', 'abgelegt'], true)) throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        $marke = self::marke($e);
        $marke->beantworten($steht, $kennung, $jetzt);
        Speicher::pdo()->prepare("UPDATE einladungen SET unklar = 0, auto_fehler = '', auto_versuch = 0 WHERE id = ?")->execute([$id]);
        if ($e['status'] === 'ausgefuellt' && $marke->steht('PDF')) Einladungen::abgelegt($id, $wer, '');
        if (!$marke->fehlt()) return null;
        $e = Einladungen::eins($id);
        return self::ablegen($k, $fhir, $e, self::kontextFuer($e, $jetzt), $praxis, $wer, true, $jetzt);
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
    private static function kontaktRegeln(\PraxisherzModul $k, Fhir $fhir, array $e, array $inhalt, array $patient, string $token, array $abw, array &$extra, array &$nicht): array {
        $regeln = Einladungen::einstellungen();
        $namen = ['telefon' => 'Telefonnummer', 'email' => 'E-Mail-Adresse'];
        $schreiben = $zusatz = $nur = $leer = [];
        $eintrag = false;
        foreach ($namen as $art => $_) {
            if (($abw[$art] ?? '') === '') continue;
            $regel = $regeln['kontakt_' . $art];
            if ($regel === 'leer') { $regel = (string)($patient[$art] ?? '') === '' ? 'ersetzen' : 'frage'; $leer[] = $art; }
            if ($regel === 'ersetzen' || $regel === 'zusatz') { $schreiben[$art] = $abw[$art]; if ($regel === 'zusatz') $zusatz[] = $art; }
            elseif ($regel === 'nie') $nur[$art] = $abw[$art];
        }
        try {
            if ($schreiben) {
                $fhir->kontaktSchreiben((string)$patient['pid'], $token, $schreiben['telefon'] ?? '', $schreiben['email'] ?? '', $zusatz, [], $leer);
                self::merker($e, $inhalt, 'steht', $schreiben);
                foreach ($schreiben as $art => $wert) {
                    $extra[] = $namen[$art] . ' in T2med ' . ((string)($patient[$art] ?? '') === '' ? 'eingetragen.' : (in_array($art, $zusatz, true) || ($abw['t2_' . $art] ?? '') === '' ? 'zusätzlich eingetragen.' : 'ersetzt.'));
                    unset($abw[$art]);
                }
            }
            if ($nur) {
                $eintrag = true;
                // Vor dem Schreiben festhalten: Bricht der Dienst hier ab, steht die Frage „Steht der Eintrag in T2med?“ am Bogen
                self::kontaktBelegen($k, $e, ['wahl' => '', 'unklar' => true] + $nur + array_diff_key($abw, ['telefon' => 1, 'email' => 1]));
                $fhir->eintragAblegen((string)$patient['kontext'], $token, (string)($e['bogen']['kuerzel'] ?? 'FB'), self::kontaktText($e, $nur['telefon'] ?? '', $nur['email'] ?? ''), time());
                self::merker($e, $inhalt, 'nein', $nur);
                foreach ($nur as $art => $_) unset($abw[$art]);
                $extra[] = 'Neue Kontaktdaten als Akteneintrag geschrieben.';
            }
        } catch (\PraxisherzKontaktFrage $x) {
            // T2med nennt keine Versionsnummer oder der Stand hat sich geändert: Nicht von selbst schreiben, das Praxisteam entscheidet
            foreach (array_keys($schreiben) as $art) if (!isset($x->offen[$art])) unset($abw[$art]);
            foreach ($x->alt() as $art => $alt) $abw['t2_' . $art] = $alt;
        } catch (\InvalidArgumentException | \RuntimeException $x) {
            if ($x->getMessage() === \PraxisherzMarke::LAEUFT) throw $x;      // ein anderer Lauf schreibt gerade: Dessen Stand nicht anfassen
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

    /** Kennung der Rückfrage: Eine Antwort gilt nur für die Werte, die die Person gesehen hat. */
    public static function kontaktKennung(array $d): string {
        return substr(hash('sha256', (string)json_encode(array_map(static fn(string $n): string => (string)($d[$n] ?? ''), ['telefon', 't2_telefon', 'email', 't2_email', 'unklar']))), 0, 16);
    }

    /** Entscheidung des Praxisteams merken („ja“ = in T2med ersetzen, „nein“ = nur Akteneintrag); ausgeführt wird mit gültigem Zugang. $stand = kontaktKennung() der gezeigten Frage. */
    public static function waehlen(\PraxisherzModul $k, array $e, string $wahl, ?string $stand = null): void {
        $d = self::kontaktOffen($k, $e);
        if (!$d) throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        if (!in_array($wahl, ['ja', 'zusatz', 'nein'], true)) throw new \InvalidArgumentException('Bitte „Ersetzen“, „Zusätzlich eintragen“ oder „Nicht ändern“ wählen.');
        if ($stand !== null && !hash_equals(self::kontaktKennung($d), $stand)) throw new \InvalidArgumentException(\PraxisherzKontaktFrage::GEAENDERT);
        // Nur wer den bisherigen Wert gesehen hat, bestätigt ihn auch: Ohne Vergleich mit T2med fragt Praxisherz sonst noch einmal
        $gesehen = empty($d['unbekannt']);
        unset($d['unklar'], $d['versuche'], $d['geaendert']);
        self::kontaktSetzen($k, (string)$e['id'], ['wahl' => $wahl, 'gesehen' => $gesehen] + $d);
        self::fehler((string)$e['id'], '', 0);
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
        if ($neu && ($d['wahl'] ?? '') === '') $neu = self::kontaktRegeln($k, $fhir, $e, $inhalt, $patient, $token, $neu, $extra, $nicht);
        elseif ($neu) $neu['wahl'] = $d['wahl'];
        if ($neu && isset($d['versuche'])) $neu['versuche'] = $d['versuche'];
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
        if ($d['wahl'] !== 'nein') {
            $bestaetigt = !empty($d['gesehen']) ? ['telefon' => (string)($d['t2_telefon'] ?? ''), 'email' => (string)($d['t2_email'] ?? '')] : [];
            try { $fhir->kontaktSchreiben((string)$patient['pid'], $token, $tel, $mail, $d['wahl'] === 'zusatz' ? ['telefon', 'email'] : [], $bestaetigt); }
            catch (\PraxisherzKontaktFrage $x) {
                // In T2med steht etwas anderes, als bei der Entscheidung zu sehen war: mit dem frischen Stand noch einmal fragen
                $n = ['wahl' => '', 'geaendert' => true, 't2_telefon' => '', 't2_email' => ''];
                foreach ($x->offen as $art => $o) { $n[$art] = $o['neu']; $n['t2_' . $art] = $o['alt']; }
                self::kontaktSetzen($k, (string)$e['id'], $n);
                return false;
            }
        } else {
            // Vor dem Schreiben festhalten: Bricht der Vorgang hier ab, steht die Frage „Steht der Eintrag in T2med?“ da
            self::kontaktBelegen($k, $e, ['wahl' => '', 'unklar' => true] + $d);
            try { $fhir->eintragAblegen((string)$patient['kontext'], $token, (string)($e['bogen']['kuerzel'] ?? 'FB'), self::kontaktText($e, $tel, $mail), time()); }
            catch (\InvalidArgumentException | \RuntimeException $x) {
                if (!$x instanceof \PraxisherzUnklar) self::kontaktSetzen($k, (string)$e['id'], $d);      // sicher nicht geschrieben: die Entscheidung bleibt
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
            // Auch abgelegte, bei denen nach einem Abbruch oder einer Ablehnung noch ein Teil fehlt ('' in der Marke)
            $ids = $pdo->query("SELECT id FROM einladungen WHERE (status = 'ausgefuellt' AND geb_ok = 1 AND vertretung = '') OR (status = 'abgelegt' AND marke LIKE '%[\"\",%')")->fetchAll(\PDO::FETCH_COLUMN);
        }
        // Abgebrochen, während etwas nach T2med ging: jemand sieht nach
        $ids = array_merge($ids, $pdo->query("SELECT id FROM einladungen WHERE marke LIKE '%\"laeuft\"%'")->fetchAll(\PDO::FETCH_COLUMN));
        $ids = array_merge($ids, $pdo->query("SELECT id FROM einladungen WHERE status = 'abgelegt' AND kontakt_offen <> ''")->fetchAll(\PDO::FETCH_COLUMN));
        foreach (array_unique($ids) as $id) {
            $e = Einladungen::eins((string)$id);
            if (!$e) continue;
            $marke = self::marke($e);
            if ($marke->laeuft($jetzt)) continue;
            if ($teile = $marke->unklar($jetzt)) {
                if ((int)$e['unklar'] === 0) { $marke->abgebrochen($jetzt); self::unklar((string)$id, \PraxisherzMarke::HINWEIS, $jetzt); }
                if ($e['status'] !== 'abgelegt' || ($e['kontakt_offen'] ?? '') === '') continue;
            }
            $kontakt = $e['status'] === 'abgelegt' ? self::kontaktOffen($k, $e) : null;
            if ($jetzt - (int)$e['auto_versuch'] < min(\PraxisherzMarke::PAUSE_MAX, self::PAUSE * 2 ** max(0, (int)($kontakt['versuche'] ?? 1) - 1)) && $e['auto_fehler'] !== '') continue;
            // Zuerst, was vom Bogen selbst noch fehlt; Kontaktdaten danach in einem späteren Lauf
            $offen = Einladungen::einstellungen()['automatisch'] && !$teile && ($e['status'] === 'ausgefuellt' ? (int)$e['geb_ok'] === 1 : $marke->fehlt() !== []);
            // Ausgang der letzten Ablage ungeklärt (von Hand oder hier): nie von selbst wiederholen, sonst liegt der Bogen doppelt in der Akte.
            if ($offen && (int)$e['unklar'] > 0) continue;
            if ($offen && !$marke->faellig($jetzt)) {
                if ($marke->aufgehoert() && $e['auto_fehler'] === self::UNTERBROCHEN) self::fehler((string)$id, \PraxisherzMarke::AUFGEHOERT, $jetzt);
                $offen = false;
            }
            if (!$offen && $e['status'] !== 'abgelegt') continue;
            $p = self::kontextFuer($e, $jetzt);
            if ($offen && (($wege = self::wege($k, $e, $p, $jetzt)) === [] || ($wege === ['gdt'] && !self::platzBekannt($e, $p)))) continue;
            $gewaehlt = in_array($kontakt['wahl'] ?? '', ['ja', 'zusatz', 'nein'], true);
            // Noch nicht mit T2med verglichene Angaben: bei gültigem Aufruf gleich vergleichen, über den Device Flow nur einmal versuchen
            $vergleichen = !$offen && !$gewaehlt && !empty($kontakt['unbekannt'])
                && ($p !== null && Start::token($k, (string)$p['kontext'], $jetzt) !== null || empty($kontakt['versucht']) && self::ohneAkte($k, $e) !== null);
            if (!$offen && !$gewaehlt && !$vergleichen) continue;
            if (!$offen) {
                // Mitzählen, bevor etwas hinausgeht: Nach VERSUCHE Fehlschlägen hört der Dienst auf, dann ist wieder das Praxisteam dran
                $n = (int)($kontakt['versuche'] ?? 0) + 1;
                if ($n > \PraxisherzMarke::VERSUCHE) {
                    if ($gewaehlt) { self::kontaktSetzen($k, (string)$id, ['wahl' => ''] + $kontakt); self::fehler((string)$id, \PraxisherzMarke::AUFGEHOERT, $jetzt); }
                    continue;
                }
                try { self::kontaktBelegen($k, $e, ['versuche' => $n] + ($vergleichen ? ['versucht' => true] : []) + $kontakt); }
                catch (\RuntimeException) { continue; }      // gerade führt sie jemand am Knopf aus
                $e = Einladungen::eins((string)$id) ?? $e;
            } else $marke->versuch($jetzt);
            $meldung = '';
            // Vor dem Versuch vormerken: Bricht der Lauf an diesem Bogen ab (z. B. Speicher erschöpft – nicht abfangbar), überspringt ihn der
            // nächste Lauf für die Pause und kommt zu den anderen Bögen. Nach dem Versuch wird der Vermerk ersetzt bzw. gelöscht.
            $vorgemerkt = $offen;      // nur wenn gleich ein PDF entsteht (dort liegt die schwere Arbeit)
            if ($vorgemerkt) self::fehler((string)$id, self::UNTERBROCHEN, $jetzt);
            try {
                if ($offen) {
                    $r = self::ablegen($k, $fhir, ['marke' => $marke->text()] + $e, $p, $praxis, 'automatisch', true, $jetzt, (string)$e['platz']);
                    $o['abgelegt']++;
                    $meldung = implode(' ', $r['nicht']);       // PDF liegt; der Akteneintrag scheiterte (steht als Hinweis da und wird später nachgeholt)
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
            if ($offen && $meldung !== '' && self::marke(Einladungen::eins((string)$id) ?? $e)->aufgehoert()) $meldung = mb_substr($meldung, 0, 180) . ' ' . \PraxisherzMarke::AUFGEHOERT;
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
