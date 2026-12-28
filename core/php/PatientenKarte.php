<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Teil der Basis an der Patientenkarte (core.js, docs/MODUL-SCHNITTSTELLE.md „Patientenkarte“): Einwilligung in den Versand per E-Mail und
 * Wunsch für Rechnungen aus dem Verzeichnis, mit Quelle und Zeit, und die Schritte dazu. Nur mit dem Recht auf das Verzeichnis; der Patient wird
 * hier noch einmal gesucht (nur sicher: Patientennummer oder Name und Geburtsdatum), eine Kennung aus dem Browser zählt nie.
 */
final class PatientenKarte {
    /**
     * @param (\Closure(): ?Recall)|null $recall nur mit dem Recht auf den Recall; liefert ihn erst, wenn er gebraucht wird (null = noch nie benutzt)
     * @param \Closure():bool|null $nurGdt Praxis ohne Aufruf aus T2med über FHIR: Neue Kontaktdaten trägt jemand in T2med von Hand ein (Hinweis statt Frage)
     * @param (\Closure(): Hausbesuche)|null $besuche nur mit dem Recht „Hausbesuche“
     * @param (\Closure(bool): ?Kontaktliste)|null $liste „Für den nächsten Kontakt“; false = nur lesen (null, solange noch nie etwas auf einer Liste stand)
     * @param (\Closure(int): array)|null $teilnahme Angaben zur HZV aus Besuchsdaten zu einer Kennung (Vertretung, zuletzt bestätigt)
     * @param list<string>|null $module Module, die diese Person öffnen darf (Links an den Punkten der Liste); null = alle
     */
    public function __construct(private bool $darf, private bool $fragebogen, private ?\Closure $recall = null, private ?\Closure $nurGdt = null, private ?\Closure $besuche = null,
        private ?\Closure $liste = null, private ?array $module = null, private ?\Closure $teilnahme = null) {}

    /** @return array<string,mixed>|null null = kein Recht oder kein sicherer Treffer */
    public function stand(array $patient): ?array {
        $e = $this->darf ? Verzeichnis::sicher($patient) : null;
        return $e ? $this->beschreiben($e) : null;
    }

    /** Der Stift der Karte darf diesen Patienten mit seinen Angaben ins Verzeichnis aufnehmen („anlegen“): Recht darauf, Patientennummer und Geburtsdatum bekannt. Nur gefragt, wenn stand() nichts fand. */
    public function aufnehmbar(array $patient): bool {
        $a = $this->darf ? Verzeichnis::angaben(self::geteilt($patient)) : [];
        return $a && $a['nummer'] !== '' && $a['geburtsdatum'] !== '' && $a['vorname'] !== '' && $a['nachname'] !== '';
    }

    /** Manche Module kennen nur den ganzen Namen „Nachname, Vorname“: zum Aufnehmen teilen. */
    private static function geteilt(array $patient): array {
        if (trim((string)(is_scalar($patient['vorname'] ?? null) ? $patient['vorname'] : '')) !== '' || !is_string($patient['nachname'] ?? null) || !preg_match('/^([^,]+),\s*([^,]+)$/u', trim($patient['nachname']), $m)) return $patient;
        return ['nachname' => trim($m[1]), 'vorname' => trim($m[2])] + $patient;
    }

    /** Übersicht des Patienten (Seite der Basis, PatientenSeite::uebersicht): Dort steht der Eintrag über seine Kennung fest. */
    public function standVon(int $rid, array $patient = []): ?array {
        $e = $this->darf ? Verzeichnis::eintrag($rid) : null;
        return $e && $e['art'] === 'patient' && self::passt($e, $patient) ? $this->beschreiben($e) : null;
    }

    /** Zeigt die Kennung noch auf den Patienten, den die Seite nennt? Ohne Angaben (Patient ohne Nummer und Geburtsdatum) zählt nur die Kennung. */
    private static function passt(array $e, array $patient): bool {
        $a = Verzeichnis::angaben($patient);
        return implode('', $a) === '' || Verzeichnis::dieselbePerson($a, ['geburtsdatum' => $e['geburt']] + $e);
    }

    /** Von Hand mit Patientennummer eingegebener Patient (core.js patientWahl): gleich ins Verzeichnis, wenn er dort fehlt. achtung = bitte prüfen. */
    private function vonHand(array $patient, string $wer): array {
        $erg = Verzeichnis::melden(['format' => 1, 'patient' => Verzeichnis::angaben($patient), 'anlegen' => true, 'nur_nummer' => true, 'nur_neu' => true, 'hand' => true, 'wer' => $wer], 'hand');
        // Der Eintrag, um den es geht: der mit dieser Nummer, bei „andere“ der mit gleichem Namen und Geburtsdatum
        $a = Verzeichnis::angaben($patient);
        $e = $erg === 'andere' ? Verzeichnis::finden('', $a['vorname'], $a['nachname'], $a['geburtsdatum']) : Verzeichnis::nachPatientennummer($a['nummer']);
        return ['stand' => $erg, 'achtung' => in_array($erg, ['nummer', 'andere'], true), 'link' => $e ? PatientenSeite::PFAD . '?id=' . (int)$e['rid'] : '', 'meldung' => match ($erg) {
            'neu' => 'Neu ins Verzeichnis übernommen.',
            'ergaenzt' => 'Die Patientennummer steht jetzt auch im Verzeichnis.',
            'nummer' => 'Bitte prüfen: Diese Patientennummer gehört im Verzeichnis zu einem Patienten mit anderem Geburtsdatum.',
            'andere' => 'Bitte prüfen: Dieser Patient steht im Verzeichnis mit einer anderen Patientennummer.',
            default => '',
        }];
    }

    /** Schritt an der Karte ausführen: notiz (text, sendung) | notiz-weg (kennung) | widerrufen | muendlich (je mit „fuer“ = email | sms | erinnerung) | papier | einw-zurueck | widerrufen (fuer = abrechnung) | versicherung (wert) | heim (heim, bereich) | alles-muendlich | anfordern | anfordern-zurueck | rechnung-post | rechnung-zurueck | t2med-nein, t2med-erledigt, t2med-offen (feld, kennung) | recall-erledigt | recall-offen (kennung = Eintrag im Recall) | besuch, besuch-heute (grund, dringend, vorgang, heim, bereich), besuch-zurueck (kennung, fassung). Liefert Meldung und neuen Stand. */
    public function aktion(array $in, string $wer, int $rid = 0): array {
        if (!$this->darf) throw new \InvalidArgumentException('Dafür fehlt das Recht auf das Verzeichnis (Einrichtung → Benutzer und Gruppen).');
        $patient = is_array($in['patient'] ?? null) ? $in['patient'] : [];
        if ($in['aktion'] === 'anlegen') return $this->vonHand(self::geteilt($patient), $wer);
        // Ein Modul nimmt seinen abgeschlossenen Vorgang nebenbei von der Liste (Praxisherz.listeWeg): ohne Patient, der Vorgang genügt
        if ($in['aktion'] === 'liste-weg' && $rid === 0 && $patient === []) return $this->vorgangWeg($in);
        $e = $rid > 0 ? Verzeichnis::eintrag($rid) : Verzeichnis::sicher($patient);
        if ($rid > 0 && (!$e || $e['art'] !== 'patient' || !self::passt($e, $patient))) throw new \InvalidArgumentException('Dieser Patient wurde inzwischen geändert oder gelöscht. Bitte die Seite neu laden.');
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Der Patient steht nicht eindeutig im Verzeichnis.');
        $rid = (int)$e['rid'];
        $fuer = is_string($in['fuer'] ?? null) && $in['fuer'] !== '' ? $in['fuer'] : 'email';
        switch ($in['aktion']) {
            case 'notiz':
                $nid = Verzeichnis::notizSpeichern($rid, is_string($in['text'] ?? null) ? $in['text'] : '', $wer, is_string($in['sendung'] ?? null) ? $in['sendung'] : '');
                $s = Verzeichnis::rueckSekunden();
                return ['meldung' => 'Notiz gespeichert.', 'rueckgaengig' => $s > 0 ? ['aktion' => 'notiz-weg', 'kennung' => (string)$nid, 'sekunden' => $s] : null, 'verzeichnis' => $this->beschreiben($e)];
            case 'recall-erledigt': case 'recall-offen':      // Erinnerung abhaken bzw. zurücknehmen; geht nie an ein Modul
                $r = $this->recall ? ($this->recall)() : null;
                if (!$r) throw new \InvalidArgumentException('Für den Recall fehlt das Recht (Einrichtung → Benutzer und Gruppen).');
                $id = is_int($in['kennung'] ?? null) ? $in['kennung'] : 0;
                [$text, $neu] = $r->schrittFuer($rid, $id, $in['aktion'] === 'recall-erledigt' ? 'erledigt' : 'offen', $wer);
                return ['meldung' => $text, 'rueckgaengig' => $neu && $in['aktion'] === 'recall-erledigt' ? ['aktion' => 'recall-offen', 'kennung' => $id] : null, 'verzeichnis' => $this->beschreiben($e)];
            case 'besuch': case 'besuch-heute':        // „Hausbesuch“: heute vorgemerkt; gibt es schon einen offenen, wird er ergänzt bzw. auf heute gelegt
                $h = $this->besuche ? ($this->besuche)() : throw new \InvalidArgumentException('Für die Hausbesuche fehlt das Recht (Einrichtung → Benutzer und Gruppen).');
                $t = static fn(string $k): string => is_string($in[$k] ?? null) ? $in[$k] : '';
                $o = $h->vormerken($rid, ['tag' => 'heute', 'tag_vor' => $in['aktion'] === 'besuch-heute', 'grund' => $t('grund'), 'dringend' => ($in['dringend'] ?? false) === true, 'heim' => is_int($in['heim'] ?? null) ? $in['heim'] : 0,
                    'bereich' => is_int($in['bereich'] ?? null) ? $in['bereich'] : 0, 'modul' => $t('modul'), 'kennung' => $t('vorgang')], $wer);
                $s = Verzeichnis::rueckSekunden();
                return ['meldung' => $o['neu'] ? 'Hausbesuch für heute vorgemerkt.' : ($o['fassung'] > 0 ? 'Der vorgemerkte Hausbesuch ist ergänzt.' : 'Das steht schon beim vorgemerkten Hausbesuch.'),
                    'rueckgaengig' => $s > 0 && $o['fassung'] > 0 ? ['aktion' => 'besuch-zurueck', 'kennung' => $o['id'], 'fassung' => $o['fassung'], 'sekunden' => $s] : null, 'verzeichnis' => $this->beschreiben($e)];
            case 'besuch-zurueck':
                $h = $this->besuche ? ($this->besuche)() : throw new \InvalidArgumentException('Für die Hausbesuche fehlt das Recht (Einrichtung → Benutzer und Gruppen).');
                $id = is_int($in['kennung'] ?? null) ? $in['kennung'] : 0;
                if (($h->offenFuer($rid)['id'] ?? 0) !== $id) throw new \InvalidArgumentException('Der Besuch wurde inzwischen geändert.');
                $text = $h->zurueck($id, is_int($in['fassung'] ?? null) ? $in['fassung'] : 0);
                break;
            case 'liste-neu': case 'liste-recall': case 'liste-erledigt': case 'liste-offen': case 'liste-aendern': case 'liste-warten': case 'liste-loeschen': case 'liste-weg': case 'liste-zurueck':
                return $this->listenSchritt($in, $rid, $wer) + ['verzeichnis' => $this->beschreiben($e)];
            case 'notiz-weg':
                $text = Verzeichnis::notizEntfernen($rid, is_scalar($in['kennung'] ?? null) ? (int)$in['kennung'] : 0, $wer) ? 'Notiz entfernt.' : 'Die Notiz war schon entfernt.';
                break;
            case 'widerrufen':
                Verzeichnis::einwilligungSetzen($rid, 'nein', 'hand', $wer, null, $fuer);
                $text = match ($fuer) { 'sms' => 'Vermerkt: Der Patient möchte keine SMS.', 'erinnerung' => 'Vermerkt: Der Patient möchte keine Erinnerungen.', 'abrechnung' => 'Vermerkt: Keine Abrechnung über die PVS.', default => 'Widerruf vermerkt: E-Mails gehen nicht mehr ohne Rückfrage.' };
                break;
            case 'muendlich':
                Verzeichnis::einwilligungSetzen($rid, 'ja', 'muendlich', $wer, null, $fuer);
                $text = 'Mündliche Zustimmung vermerkt.' . ($fuer === 'email' ? ' Vor jedem Versand kommt weiter eine Rückfrage.' : '');
                break;
            case 'papier':
                if ($fuer !== 'abrechnung') throw new \InvalidArgumentException('Unbekannter Schritt.');
                Verzeichnis::einwilligungSetzen($rid, 'ja', 'hand', $wer, null, $fuer);
                $text = 'Vermerkt: Die Einwilligung liegt unterschrieben vor.';
                break;
            case 'einw-zurueck':
                if ($fuer !== 'abrechnung') throw new \InvalidArgumentException('Unbekannter Schritt.');
                Verzeichnis::einwilligungSetzen($rid, '', 'hand', $wer, null, $fuer);
                $text = 'Zurückgesetzt: Abrechnung über PVS ist wieder offen.';
                break;
            case 'versicherung':                // Wort hinter dem Namen bzw. „?“ davor, in der Karte nur nach einer Rückfrage
                $wert = is_string($in['wert'] ?? null) ? $in['wert'] : '';
                if ($wert === '') throw new \InvalidArgumentException('Ungültige Auswahl.');
                Verzeichnis::versicherungSetzen($rid, $wert, $wer);
                $text = ['privat' => 'Als privat versichert vermerkt.', 'hzv' => 'Als HZV-Patient vermerkt.'][$wert] ?? 'Als gesetzlich versichert vermerkt.';
                break;
            case 'heim':                        // Vorschlag „Wohnt in …?“ an einem Dokument aus diesem Heim, nur auf Klick
                Verzeichnis::heimSetzen($rid, is_int($in['heim'] ?? null) ? $in['heim'] : 0, is_int($in['bereich'] ?? null) ? $in['bereich'] : 0, '', $wer);
                $text = 'Als Heimpatient eingetragen. Das Zimmer lässt sich im Verzeichnis ergänzen.';
                break;
            case 'alles-muendlich':
                $text = Verzeichnis::allesMuendlich($rid, $wer);
                break;
            case 'anfordern':
                if (!$this->fragebogen) throw new \InvalidArgumentException('Das Modul Fragebogen ist nicht eingerichtet.');
                Verzeichnis::anfordern($rid, $wer);
                $s = Verzeichnis::rueckSekunden();
                return ['meldung' => 'Der Fragebogen wird gleich verschickt.', 'rueckgaengig' => $s > 0 ? ['aktion' => 'anfordern-zurueck', 'sekunden' => $s] : null,
                    'verzeichnis' => $this->beschreiben(Verzeichnis::eintrag($rid) ?? $e)];
            case 'anfordern-zurueck':
                if (!Verzeichnis::anfordernZurueck($rid, $wer)) throw new \InvalidArgumentException('Zu spät: Der Fragebogen ist schon unterwegs.');
                $text = 'Zurückgenommen: Es wurde nichts verschickt.';
                break;
            case 'rechnung-post':
                Verzeichnis::rechnungSetzen($rid, 'post', $wer);
                $text = 'Rechnungen kommen ab jetzt per Post.';
                break;
            case 'rechnung-zurueck':
                Verzeichnis::rechnungSetzen($rid, '', $wer, null, true);
                $text = 'Zurückgenommen: Es gilt wieder der bisherige Weg.';
                break;
            case 't2med-nein':                  // „In T2med übernehmen?“: für diesen Wert nie wieder fragen | in T2med schon von Hand eingetragen | Rückgängig
            case 't2med-erledigt':
            case 't2med-offen':
                [$feld, $kennung, $stand] = [is_string($in['feld'] ?? null) ? $in['feld'] : '', is_string($in['kennung'] ?? null) ? $in['kennung'] : '', ['t2med-nein' => 'nein', 't2med-erledigt' => 'erledigt', 't2med-offen' => ''][$in['aktion']]];
                if (!Verzeichnis::t2medSetzen($rid, $feld, $kennung, $stand, $wer)) throw new \InvalidArgumentException('Diese Angabe wurde inzwischen geändert. Bitte die Seite neu laden.');
                $s = $stand !== '' ? Verzeichnis::rueckSekunden() : 0;
                return ['meldung' => ['nein' => 'Bleibt in T2med, wie es ist.', 'erledigt' => 'Erledigt.', '' => 'Zurückgenommen.'][$stand],
                    'rueckgaengig' => $s > 0 ? ['aktion' => 't2med-offen', 'feld' => $feld, 'kennung' => $kennung, 'sekunden' => $s] : null, 'verzeichnis' => $this->beschreiben($e)];
            default:
                throw new \InvalidArgumentException('Unbekannter Schritt.');
        }
        return ['meldung' => $text, 'verzeichnis' => $this->beschreiben(Verzeichnis::eintrag($rid) ?? $e)];
    }

    /** Stand im Recall; ist seine Datei gerade nicht lesbar, fehlt nur diese Zeile, nicht die ganze Karte. */
    private function erinnerungen(int $rid): array {
        try { return $this->recall && ($r = ($this->recall)()) ? $r->fuerPatient($rid) : []; } catch (\PDOException) { return []; }
    }

    /** Offener Hausbesuch; null = kein Recht. */
    private function besuch(int $rid): ?array {
        try { return $this->besuche ? ($this->besuche)()->fuerKarte($rid) : null; } catch (\PDOException) { return null; }
    }

    /** „Für den nächsten Kontakt“: was darauf steht, fällige Erinnerungen zum Dazunehmen, Wege zu Hausbesuch und Druck; null = hier nicht eingerichtet. */
    public function listeStand(int $rid): ?array {
        if (!$this->darf || !$this->liste) return null;
        try { $punkte = ($this->liste)(false)?->punkte($rid, $this->module) ?? []; } catch (\PDOException) { return null; }
        $da = array_column($punkte, 'quelle');
        $recall = array_values(array_filter($this->erinnerungen($rid), static fn(array $r): bool => $r['art'] === 'faellig' && !in_array('recall:' . $r['id'], $da, true)));
        $b = $this->besuch($rid);
        return ['offen' => count(array_filter($punkte, static fn(array $p): bool => !$p['zu'])), 'punkte' => $punkte, 'recall' => array_map(static fn(array $r): array => ['id' => $r['id'], 'text' => $r['text']], $recall),
            'druck' => PatientenSeite::PFAD . '/liste-druck?id=' . $rid, // Ein schon vorgemerkter Besuch steht an der Karte; hier nur der Weg, einen zu planen
            'besuch' => $b === null || $b['offen'] ? null : ['text' => 'Hausbesuch planen', 'link' => HausbesuchSeite::PFAD . '?neu=1&rid=' . $rid]];
    }

    private function vorgangWeg(array $in): array {
        $l = $this->liste ? ($this->liste)(false) : null;
        return ['meldung' => $l?->vorgangWeg((string)$in['modul'], is_string($in['vorgang'] ?? null) ? $in['vorgang'] : '') ? 'Von der Liste genommen.' : 'Steht nicht mehr auf der Liste.'];
    }

    /** Meldung nach dem Abhaken: was dabei im Modul geschieht bzw. noch offen ist. @param array{modul:string, kennung:string, rid:int} $q Kontaktliste::quelle() */
    public function erledigtText(array $q): string {
        if ($q['modul'] === 'telefon') return 'Abgehakt, auch im Telefon.';
        $noch = $q['modul'] === 'recall' && array_filter($this->erinnerungen($q['rid']), static fn(array $r): bool => (string)$r['id'] === $q['kennung'] && $r['art'] === 'faellig');
        return $noch ? 'Erledigt. Im Recall noch fällig.' : 'Erledigt.';
    }

    /** Meldung nach „Auf die Liste“ (dazu). */
    private static function dazuText(Kontaktliste $l, array $in, string $modul): string {
        $mit = $l->umgezogen;
        if ($mit > 0) return 'Steht auf der Liste für den nächsten Kontakt. ' . ($mit === 1 ? 'Ein weiterer Punkt kam' : $mit . ' weitere Punkte kamen') . ' vom früheren Patienten mit.';
        if ($modul === 'telefon' && $in['aktion'] === 'liste-neu') return 'Auf der Liste. Das Anliegen wartet unter „Später“.';
        return $l->neu > 1 ? $l->neu . ' Punkte stehen auf der Liste für den nächsten Kontakt.' : 'Steht auf der Liste für den nächsten Kontakt.';
    }

    /** Schritt an der Liste: liste-neu (text | texte, faellig, vorgang, woher) | liste-recall, -erledigt, -offen, -warten, -loeschen (kennung) | liste-aendern (kennung, text, faellig, vorher) | liste-weg (vorgang) | liste-zurueck (schritte, vorgang). */
    private function listenSchritt(array $in, int $rid, string $wer): array {
        $l = $this->liste ? ($this->liste)(true) : null;
        if (!$l) throw new \InvalidArgumentException('Die Liste ist hier nicht verfügbar.');
        $id = is_int($in['kennung'] ?? null) ? $in['kennung'] : 0;
        $modul = is_string($in['modul'] ?? null) ? $in['modul'] : '';
        $vorgang = is_string($in['vorgang'] ?? null) ? $in['vorgang'] : '';
        if ($in['aktion'] === 'liste-zurueck') return ['meldung' => $l->zurueck(is_array($in['schritte'] ?? null) ? $in['schritte'] : [], $rid, $modul, $vorgang)];
        if ($in['aktion'] === 'liste-recall') {
            $r = array_values(array_filter($this->erinnerungen($rid), static fn(array $r): bool => $r['id'] === $id && $r['art'] === 'faellig'))[0] ?? throw new \InvalidArgumentException('Diese Erinnerung ist nicht mehr fällig.');
            $o = $l->dazu($rid, ['text' => mb_substr($r['name'], 0, Kontaktliste::TEXT_MAX), 'modul' => 'recall', 'kennung' => (string)$id], $wer);
        } else $o = match ($in['aktion']) {
            'liste-neu' => $l->dazu($rid, array_intersect_key($in, ['text' => 1, 'texte' => 1, 'faellig' => 1, 'woher' => 1]) + ['modul' => $vorgang !== '' ? $modul : '', 'kennung' => $vorgang], $wer),
            'liste-erledigt' => $l->erledigen($id, $wer, $rid),
            'liste-offen' => $l->oeffnen($id, $rid),
            'liste-aendern' => $l->aendern($id, array_intersect_key($in, ['text' => 1, 'faellig' => 1]), $rid, is_array($in['vorher'] ?? null) ? $in['vorher'] : []),
            'liste-warten' => $l->warten($id, $rid),
            'liste-loeschen' => $l->loeschen($id, $rid),
            'liste-weg' => $l->vorgangWeg($modul, $vorgang),
        };
        $s = Verzeichnis::rueckSekunden();
        $da = ['liste-neu' => 'Steht schon auf der Liste.', 'liste-recall' => 'Steht schon auf der Liste.', 'liste-erledigt' => 'Das war schon erledigt.', 'liste-weg' => 'Steht nicht mehr auf der Liste.'];
        return ['meldung' => !$o ? ($da[$in['aktion']] ?? 'Gespeichert.') : match ($in['aktion']) {
                'liste-neu', 'liste-recall' => self::dazuText($l, $in, $vorgang !== '' ? $modul : ''),
                'liste-erledigt' => $this->erledigtText($l->quelle($id)), 'liste-offen' => 'Wieder offen.', 'liste-warten' => 'Wartet weitere vier Wochen.', 'liste-loeschen' => 'Von der Liste gelöscht.', 'liste-weg' => 'Von der Liste genommen.', default => 'Gespeichert.' },
            'rueckgaengig' => $o && $s > 0 ? ['aktion' => 'liste-zurueck', 'schritte' => $o, 'vorgang' => $vorgang, 'sekunden' => $s] : null];
    }

    private function beschreiben(array $e): array {
        $tag = static fn(int $z): string => $z > 0 ? date('d.m.Y', $z) : '';
        $schriftlich = Verzeichnis::ohneRueckfrage($e);
        $ein = (string)$e['einw'];
        $quelle = Verzeichnis::EINW_QUELLE[(string)$e['einw_quelle']] ?? '';
        $angefragt = (int)($e['anfrage'] ?? 0);
        // „Ja“ nie ohne Quelle: ohne bekannte Quelle gilt der Stand als offen.
        [$marke, $stufe, $text] = match (true) {
            $schriftlich => ['E-Mail erlaubt', 'ok', 'Schriftlich, ohne Rückfrage'],
            $ein === 'ja' && $quelle !== '' => ['E-Mail nur mündlich', 'warn', 'Nur mündlich: vor jedem Versand eine Rückfrage'],
            $ein === 'nein' => ['E-Mail abgelehnt', 'err', 'Abgelehnt oder widerrufen'],
            $angefragt > 0 => ['E-Mail angefragt', 'warn', 'Fragebogen angefordert'],
            $ein === 'geschickt' => ['E-Mail angefragt', 'warn', 'Fragebogen geschickt, noch nicht ausgefüllt'],
            default => ['E-Mail offen', 'warn', 'Keine Einwilligung'],
        };
        $vorher = Verzeichnis::rechnungVorher($e);
        $grund = !$schriftlich && $angefragt === 0 ? (Verzeichnis::ANFRAGE_GRUND[(string)($e['anfrage_stand'] ?? '')] ?? '') : '';
        $kontakt = Verzeichnis::eigenerKontakt($e) !== ['email' => '', 'handy' => ''];
        $anfragen = $this->fragebogen && !$schriftlich && $angefragt === 0 && $kontakt;
        $ohneKontakt = $this->fragebogen && !$schriftlich && $angefragt === 0 && !$kontakt ? PatientenSeite::PFAD . '?id=' . (int)$e['rid'] . '#vz-handy' : '';
        $wunsch = (string)$e['rechnung'];
        [$wq, $wz] = array_pad((array)(Verzeichnis::herkunft($e)['wunsch'] ?? []), 2, 0);
        $wq = is_string($wq) ? (Verzeichnis::EINW_QUELLE[$wq] ?? ($wq === '' ? '' : ucfirst($wq))) : '';
        // Gesetzlich versichert: Rechnungen sind die Ausnahme, ohne Festlegung ist nichts offen (Entscheidung des Nutzers 22.12.2026)
        $unnoetig = $wunsch === '' && in_array((string)$e['versicherung'], Verzeichnis::KASSE, true);
        [$rMarke, $rStufe, $rText] = match (true) {
            $unnoetig => ['Rechnungsversand nicht nötig', '', 'gesetzlich versichert'],
            $wunsch === '' => ['Rechnungsweg offen', 'warn', 'Nicht festgelegt'],
            $wunsch === 'mail' && !$schriftlich => ['Rechnung per E-Mail: Einwilligung fehlt', 'warn', 'Schriftliche Einwilligung fehlt'],
            default => ['Rechnung per ' . Verzeichnis::RECHNUNG[$wunsch], 'ok', ''],
        };
        $alle = Verzeichnis::einwilligungen($e);
        $heim = Verzeichnis::heimVon($e);
        // Handynummer oder E-Mail, die in T2med noch fehlt: fragt core.js, wenn der Patient gerade aus T2med geöffnet ist; bei reinem GDT nur ein Hinweis
        $t2 = array_map(static fn(array $z): array => ['feld' => $z['feld'], 'was' => Verzeichnis::T2MED_FELDER[$z['feld']], 'wert' => $z['feld'] === 'handy' ? (string)preg_replace('/^\+49(\d{3})/', '0$1 ', $z['wert']) : $z['wert'], 'kennung' => $z['kennung']], Verzeichnis::t2medOffen($e));
        return ($t2 ? ['t2med' => $t2, 't2med_hand' => $this->nurGdt !== null && ($this->nurGdt)()] : []) + [
            'auskunft' => Auskunft::fuerKarte((int)$e['rid']),
            'heim' => $heim ? ['text' => $heim['text'], 'link' => PatientenSeite::PFAD . '?art=fest&id=' . $heim['rid']] : null,
            'versicherung' => (string)$e['versicherung'], 'lage' => $this->lage($e), 'offen' => Verzeichnis::allesMuendlichFelder($e) !== [], 'geprueft' => self::geprueft($e),
            'sms' => self::kurz($alle['sms'], 'SMS'), 'erinnerung' => self::kurz($alle['erinnerung'], 'Erinnerungen'),
            'abrechnung' => Verzeichnis::abrechnungGefragt($e) ? self::abrechnung($alle['abrechnung']) : null,
            'link' => PatientenSeite::PFAD . '?id=' . (int)$e['rid'], 'uebersicht' => PatientenSeite::uebersichtAdresse((int)$e['rid']),
            'recall' => $this->recall && Verzeichnis::ohneAngebot($e) === '' ? RecallSeite::PFAD . '?neu=1&rid=' . (int)$e['rid'] : '',
            'erinnerungen' => $this->erinnerungen((int)$e['rid']), 'besuch' => $this->besuch((int)$e['rid']), 'liste' => $this->listeStand((int)$e['rid']),
            'notizen' => array_map(static fn(array $n): array => ['id' => (int)$n['nid'], 'text' => (string)$n['text'], 'wer' => (string)$n['wer'], 'wann' => date('d.m.Y', (int)$n['zeit'])], Verzeichnis::notizen((int)$e['rid'])),
            'mail' => ['marke' => $marke, 'kurz' => $schriftlich ? 'E-Mail' : $marke, 'stufe' => $stufe, 'text' => $text . ($grund !== '' ? ' – letzter Versuch: ' . $grund : ''),
                'seit' => $schriftlich || $ein !== '' ? $tag((int)$e['einw_zeit']) : ($angefragt > 0 ? $tag($angefragt) : ''), 'quelle' => $ein !== '' && $ein !== 'geschickt' ? $quelle : '',
                'wer' => $ein !== '' && !$schriftlich ? (string)$e['einw_wer'] : '',
                'widerrufen' => $ein === 'ja', 'muendlich' => $ein !== 'ja', 'anfragen' => $anfragen, 'ohne_kontakt' => $ohneKontakt, 'ja' => $ein === 'ja' && $quelle !== ''],
            // „stand“ = der Weg selbst statt „Ja“: ein Versandweg ist keine Einwilligung
            'rechnung' => ['marke' => $rMarke, 'kurz' => $wunsch !== '' ? 'Rechnungsweg' : $rMarke, 'stand' => $wunsch !== '' ? Verzeichnis::RECHNUNG[$wunsch] : ($unnoetig ? 'Nicht nötig' : ''), 'zurueck' => $vorher ? Verzeichnis::RECHNUNG[$vorher[0]] : '', 'stufe' => $rStufe, 'text' => $rText, 'seit' => $wunsch !== '' ? $tag((int)$wz) : '', 'quelle' => $wunsch !== '' ? $wq : '',
                'post' => $wunsch === 'mail', 'anfragen' => $anfragen && ($wunsch === '' || $wunsch === 'mail')],
        ];
    }

    /** Was in T2med zu tun ist, wenn die HZV bei einer anderen Praxis läuft: Das wird beim Einlesen der Karte leicht vergessen */
    private const HZV_T2MED = 'Nehmen Sie am Vertrag teil, gehört in T2med die HZV-Vertretung dazu.';
    /** Marken neben dem Namen: verstorben, nicht mehr bei uns, Vertretungspatient, HZV nur in Vertretung oder für das laufende Quartal noch nicht bestätigt. @return list<array{stufe:string, kurz:string, text:string}> */
    private function lage(array $e): array {
        $o = [];
        if ($e['gestorben'] !== '') $o[] = ['stufe' => 'err', 'kurz' => 'Verstorben ' . date('d.m.Y', (int)strtotime($e['gestorben'] . ' 12:00')), 'text' => 'Es geht nichts von selbst an diesen Patienten hinaus.'];
        elseif (($w = (string)($e['weg'] ?? '')) !== '') $o[] = ['stufe' => 'opt', 'kurz' => 'Nicht mehr bei uns', 'text' => 'Seit wann, steht im Verlauf (' . Verzeichnis::WEG[$w] . '). Kein Recall, keine Vorschläge und keine Anrufliste. Termine, Rechnungen und Befunde gehen weiter.'];
        $a = $this->teilnahme ? ($this->teilnahme)((int)$e['rid']) : null; $fremd = $a && $a['hzv_stand'] === 'vertretung' && (string)$e['versicherung'] !== 'privat';
        if (Verzeichnis::vertretung($e)) {
            // Von Hand oder laut T2med: Symbole::handZaehlt; beides zusammen ist eine Marke, nicht zwei
            [$hand, $ab] = Verzeichnis::vertretungHzv($e); $laut = Verzeichnis::hzvLaut($a ?: [], (string)$e['versicherung']);
            $hzv = Symbole::handZaehlt($hand, $ab, Verzeichnis::quartal(), $laut['erkannt'][2], $laut['eigen'][1]) ? ($hand === 'nein' ? '' : Verzeichnis::hzvName($hand)) : $laut['erkannt'][1];
            $o[] = ['stufe' => 'warn', 'kurz' => $hzv !== '' ? 'Vertretung, HZV' : 'Vertretung', 'text' => 'Vertretungspatient' . ($hzv !== '' ? ', HZV bei anderem Arzt (' . $hzv . '). ' . self::HZV_T2MED . ' ' : ': ') . Symbole::VERTRETUNG];
            if ($fremd) return $o;
        }
        if ($a && ($t = Besuchsdaten::teilnahmeText($a, (string)$e['versicherung'])) && $t[0] !== 'ok') $o[] = ['stufe' => $t[0], 'kurz' => $a['hzv_stand'] === 'vertretung' ? 'HZV-Vertretung' : 'zuletzt bestätigt ' . Besuchsdaten::quartalText($a['hzv_quartal']), 'text' => $t[1] . ' (T2med-Sicherung).' . ($fremd ? ' ' . self::HZV_T2MED : '')];
        return $o;
    }

    /** Einwilligung in SMS bzw. Erinnerungen für Zeile und Tafel der Karte (gleiche Felder wie „mail“, ohne „anfragen“). */
    private static function kurz(array $a, string $was): array {
        $quelle = Verzeichnis::EINW_QUELLE[$a['quelle']] ?? '';
        $ja = $a['stand'] === 'ja' && $quelle !== '';
        [$marke, $stufe, $text] = match (true) {
            $a['schriftlich'] => [$was . ' erlaubt', 'ok', 'Schriftlich'],
            $ja => [$was . ' erlaubt', 'ok', 'Nur mündlich'],
            $a['stand'] === 'nein' => ['Keine ' . $was, 'err', 'Abgelehnt oder widerrufen'],
            default => [$was . ' offen', 'warn', 'Noch nicht gefragt'],
        };
        $fest = $ja || $a['stand'] === 'nein';
        return ['marke' => $marke, 'kurz' => $marke, 'stufe' => $stufe, 'text' => $text, 'seit' => $fest && $a['zeit'] > 0 ? date('d.m.Y', $a['zeit']) : '', 'quelle' => $fest ? $quelle : '',
            'wer' => $fest && !$a['schriftlich'] ? $a['wer'] : '', 'widerrufen' => $a['stand'] !== 'nein', 'muendlich' => !$ja];
    }

    /** Abrechnung über die PVS (nur bei Privatversicherten): „papier“ statt „muendlich“, dazu „zurueck“ = Zurücksetzen. */
    private static function abrechnung(array $a): array {
        $o = self::kurz($a, 'PVS');
        $ja = $o['stufe'] === 'ok';
        return ['marke' => $ja ? 'PVS eingewilligt' : ($a['stand'] === 'nein' ? 'PVS abgelehnt' : 'PVS offen')] + ['kurz' => $ja ? 'PVS' : ($a['stand'] === 'nein' ? 'PVS abgelehnt' : 'PVS offen'),
            'text' => $ja ? ($a['schriftlich'] ? 'Schriftlich' : 'Liegt unterschrieben vor') : $o['text'], 'muendlich' => false, 'papier' => !$ja, 'zurueck' => $a['stand'] !== ''] + $o;
    }

    /** Wann der Patient seine Daten zuletzt bestätigt hat: stufe ok | warn (fällig) | '' (nie geprüft und Erinnerung aus), marke, zeit, nie. */
    public static function geprueft(array $e, ?int $jetzt = null): array {
        $jetzt ??= time();
        $z = (int)$e['geprueft'];
        $faellig = Verzeichnis::pruefungFaellig($e, $jetzt);
        if ($z <= 0) return ['stufe' => $faellig ? 'warn' : '', 'marke' => $faellig ? 'Daten nie geprüft' : '', 'zeit' => 0, 'nie' => true];
        $d = (new \DateTimeImmutable('@' . $z))->diff(new \DateTimeImmutable('@' . $jetzt));
        $m = $d->y * 12 + $d->m;
        $wann = match (true) {
            $faellig && $m >= 24 => 'vor ' . $d->y . ' Jahren',
            $faellig && $m > 0 => 'vor ' . $m . ($m === 1 ? ' Monat' : ' Monaten'),
            date('Y-m-d', $z) === date('Y-m-d', $jetzt) => 'heute ' . date('H:i', $z),
            default => date('d.m.Y', $z),
        };
        return ['stufe' => $faellig ? 'warn' : 'ok', 'marke' => 'Daten geprüft ' . $wann, 'zeit' => $z, 'nie' => false];
    }
}
