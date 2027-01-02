<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Patientenbezug und Ablage in T2med. Beides läuft über die Anmeldung ohne Aufruf aus der Akte (Einrichtung → T2med; Verbindung
 * „t2med_geraet“) oder per GDT. Eingeschaltet wird nur in der Basis (Einrichtung → T2med → Zugang je Modul): GDT ohne Freigabe, Device Flow nur mit
 * dem Datum der Freigabe durch T2med. Einen eigenen Schalter hat das Modul nicht mehr (Entscheidung des Nutzers 21.12.2026).
 *
 * Zuordnen: eine Suche mit Nachname, Vorname und Geburtsdatum aus dem Dokument. Genau ein Treffer = zugeordnet; mehrere = die
 * Anmeldung wählt; keiner = unbekannt. Ohne Device Flow gilt die Patientennummer (p_pid = „gdt“). Ablegen: Kette der Basis
 * (\PraxisherzRueckweg, Device Flow vor GDT), das Dokument nie doppelt (dok_ok), auf Wunsch ein Eintrag mit der Zusammenfassung.
 */
final class Akte {
    public const MAX_AKTE = 10 * 1024 * 1024;   // größere Dateien nimmt Praxisherz nicht in die Akte (Grenze von T2med nicht dokumentiert)

    public const ZUGANG = '/verwaltung/t2med?reiter=zugang#zugang-dokumente';
    public const ANMELDUNG = '/verwaltung/t2med#t2med-geraet';
    private const GESPERRT = ['text' => 'Das Ablegen in T2med ist für Dokumente noch nicht freigeschaltet.', 'link' => self::ZUGANG, 'knopf' => 'Freischalten', 'weg' => 'Einrichtung → T2med → Zugang je Modul'];

    /** Gibt die Basis diesem Modul einen Weg nach T2med (Device Flow mit Freigabe oder GDT; auch beides)? */
    public static function an(?\PraxisherzModul $k = null): bool {
        $k ??= dk_modul();
        return self::gdt($k) || $k->verbindung('t2med_geraet') !== null;
    }

    /** GDT eingeschaltet (Einrichtung → T2med → Zugang je Modul): Ablage als GDT-Ergebnis nach Patientennummer geht, auch als Ersatz für den Device Flow. */
    public static function gdt(\PraxisherzModul $k): bool { return class_exists('PraxisherzGdt') && \PraxisherzGdt::aktiv($k); }

    /** Warum geht T2med gerade nicht? '' = es geht. */
    public static function hindernis(\PraxisherzModul $k): string {
        $h = self::hinweis($k);
        return $h ? self::mitWeg($h) : '';
    }

    /** Als reiner Text mit dem Weg in Klammern (Ziele der Basis): core.js macht daraus einen Link. */
    private static function mitWeg(array $h): string { return rtrim($h['text'], '.') . ' (' . $h['weg'] . ').'; }

    /** Derselbe Grund mit direktem Link zur Einstellung (für Admins). @return array{text:string,link:string,knopf:string,weg:string}|null */
    public static function hinweis(\PraxisherzModul $k): ?array {
        if (self::gdt($k)) return null;
        if (!self::an($k)) return self::GESPERRT;
        if ($k->t2medZugang(60) === null) return ['text' => 'Praxisherz ist nicht bei T2med angemeldet.', 'link' => self::ANMELDUNG, 'knopf' => 'Zur Anmeldung', 'weg' => 'Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte'];
        return null;
    }

    /** Patienten des Dokuments in T2med suchen und den Stand merken. Liefert den neuen Stand (gefunden | mehrdeutig | unbekannt). */
    public static function zuordnen(\PraxisherzModul $k, int $id, string $wer = ''): string {
        // Patientennummer aus dem Telefonbuch, wenn Name und Geburtsdatum eindeutig passen (für GDT nötig, bei FHIR engt sie die Suche ein).
        $vor = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        Telefonbuch::ergaenzen($id);
        $d = Dokumente::eins($id) ?? $vor;
        $grund = self::hindernis($k);
        if ($grund !== '') throw new \RuntimeException($grund);
        if ($d['p_nachname'] === '' || $d['p_geb'] === '') throw new \InvalidArgumentException('Für die Suche in T2med braucht es Nachname und Geburtsdatum.');
        $zugang = $k->ohneAufruf() ? $k->t2medZugang(60) : null;
        $treffer = null;
        if ($zugang !== null) {
            try { $treffer = dk_fhir()->patientSuchen($zugang, $d['p_nachname'], $d['p_vorname'], $d['p_geb']); }
            catch (\RuntimeException $e) { if (!self::gdt($k) || $d['p_nummer'] === '') throw $e; }     // T2med nicht erreichbar: weiter mit der Patientennummer
        }
        if ($treffer === null) {
            // GDT kennt keine Suche: Die Patientennummer (aus dem Telefonbuch oder von Hand) entscheidet, in welche Akte T2med das Ergebnis legt.
            if (!preg_match('/^[1-9][0-9]{0,11}$/D', (string)$d['p_nummer'])) throw new \InvalidArgumentException('Per GDT braucht es die Patientennummer aus T2med (Patient aus dem Verzeichnis wählen oder Nummer eintragen).');
            Dokumente::setzen($id, ['p_stand' => 'gefunden', 'p_pid' => 'gdt', 'p_treffer' => '']);
            Dokumente::vermerken($id, $wer, 'Für T2med übernommen (GDT, Patientennummer ' . $d['p_nummer'] . ')');
            Geschwister::gesucht($vor, $id, $wer);
            return 'gefunden';
        }
        // Ist eine Patientennummer eingetragen, zählt nur der Treffer mit dieser Nummer.
        if ($d['p_nummer'] !== '') $treffer = array_values(array_filter($treffer, fn($p) => ltrim((string)$p['nummer'], '0') === $d['p_nummer']));
        if (count($treffer) === 1) {
            self::uebernehmen($id, $treffer[0]);
            $stand = 'gefunden';
        } elseif ($treffer) {
            $liste = array_map(fn($p) => ['id' => $p['id'], 'nummer' => ltrim((string)$p['nummer'], '0'), 'vorname' => $p['vorname'], 'nachname' => $p['nachname'], 'geburtsdatum' => $p['geburtsdatum'], 'adresse' => mb_substr((string)$p['adresse'], 0, 120)], array_slice($treffer, 0, 8));
            Dokumente::setzen($id, ['p_stand' => 'mehrdeutig', 'p_pid' => '', 'p_treffer' => (string)json_encode($liste, JSON_UNESCAPED_UNICODE)]);
            $stand = 'mehrdeutig';
        } else {
            Dokumente::setzen($id, ['p_stand' => 'unbekannt', 'p_pid' => '', 'p_treffer' => '']);
            $stand = 'unbekannt';
        }
        Dokumente::vermerken($id, $wer, 'Patient in T2med gesucht: ' . ['gefunden' => 'gefunden', 'mehrdeutig' => 'mehrere Treffer', 'unbekannt' => 'kein Treffer'][$stand]);
        Geschwister::gesucht($vor, $id, $wer);
        return $stand;
    }

    public const BRIEF_JE_LAUF = 10;
    public const BRIEF_TAGE = 7;

    /**
     * eArztbriefe (KIM): Der Patient steht in der beiliegenden Datei (Wissen::anwenden übernimmt ihn) – gleich in T2med suchen, ohne auf die KI zu warten.
     * Läuft im Dienst mit Netz (Haken „post“). Nur Dokumente mit Patient aus dem Brief, die noch nicht gesucht wurden; jedes Dokument einmal je Lauf.
     * Liefert die Anzahl gefundener Patienten.
     */
    public static function briefeZuordnen(\PraxisherzModul $k): int {
        if (self::hindernis($k) !== '') return 0;
        $s = Speicher::pdo()->prepare("SELECT id FROM dokumente WHERE p_stand = 'ki' AND vorgabe != '' AND p_nachname != '' AND p_geb != ''
            AND status IN ('lesen', 'offen', 'arzt') AND eingang > ? ORDER BY id LIMIT " . self::BRIEF_JE_LAUF);
        $s->execute([time() - self::BRIEF_TAGE * 86400]);
        $n = 0;
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $d = Dokumente::eins((int)$id);
            if (!$d || $d['p_stand'] !== 'ki') continue;       // inzwischen von einem anderen Anhang derselben Nachricht übernommen
            $v = json_decode((string)$d['vorgabe'], true);
            if (!is_array($v) || (string)($v['patient']['nachname'] ?? '') === '') continue;   // Patient kam nicht aus dem Brief
            try {
                if (self::zuordnen($k, (int)$id) === 'gefunden') $n++;
            } catch (\Throwable $e) {
                error_log('dokumente: Patient des Arztbriefs ' . (int)$id . ' nicht gesucht: ' . get_class($e));
            }
        }
        return $n;
    }

    private static function uebernehmen(int $id, array $p): void {
        Dokumente::setzen($id, ['p_stand' => 'gefunden', 'p_pid' => (string)$p['id'], 'p_nummer' => ltrim((string)$p['nummer'], '0'), 'p_vorname' => mb_substr((string)$p['vorname'], 0, 80),
            'p_nachname' => mb_substr((string)$p['nachname'], 0, 80), 'p_geb' => (string)$p['geburtsdatum'], 'p_treffer' => '']);
    }

    /** Bei mehreren Treffern: die Anmeldung wählt einen aus der gemerkten Liste. */
    public static function waehlen(int $id, string $pid, string $wer): void {
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        foreach ((array)json_decode($d['p_treffer'], true) as $p) {
            if (is_array($p) && ($p['id'] ?? '') === $pid) {
                self::uebernehmen($id, $p);
                Dokumente::vermerken($id, $wer, 'Patient aus den Treffern gewählt');
                Dokumente::setzen($id, ['p_bestaetigt' => self::patientMarke(Dokumente::eins($id) ?? $d)]);      // von Hand gewählt = bestätigt
                Geschwister::gewaehlt($d, $id, $wer);
                return;
            }
        }
        throw new \InvalidArgumentException('Dieser Treffer steht nicht (mehr) zur Wahl. Bitte neu suchen.');
    }

    public static function autoAn(): bool { return self::an() && Speicher::wert('auto_ablage') === '1'; }

    public static function vorlegenAn(): bool { return self::an() && Speicher::wert('arzt_ablage') === '1'; }

    /**
     * Beim Vorlegen („An Arzt“) gleich in die Akte (Einstellung, Vorgabe aus; Wunsch des Nutzers 23.12.2026). Jetzt geht nur das Dokument; der Eintrag folgt nach
     * dem Vidieren, damit der Vermerk der Ärztin oder des Arztes darin steht. Am Vorlegen ändert das nichts.
     * Liefert 'ablage' (liegt in der Akte), 'unterwegs' (geht per GDT an den PC), 'patient' (Patient fehlt oder ist nicht bestätigt), 'fehler' (steht am Dokument) oder '' (nichts zu tun).
     */
    public static function beimVorlegen(\PraxisherzModul $k, int $id, string $wer): string {
        $d = Dokumente::eins($id);
        if (!$d || !self::vorlegenAn() || $d['status'] !== 'arzt' || (int)$d['dok_ok'] || $d['akte_unklar'] !== '') return '';
        if ($d['p_stand'] !== 'gefunden' || $d['p_pid'] === '' || self::zweifel($d) !== '') return 'patient';
        try {
            return self::ablegen($k, $id, false, $wer, null, false, 0, true) === 'abgelegt' ? 'ablage' : 'unterwegs';
        } catch (\Throwable $e) {
            if ((string)(Dokumente::eins($id)['fehler'] ?? '') === '') Dokumente::setzen($id, ['fehler' => mb_substr($e->getMessage(), 0, 300)]);
            return 'fehler';
        }
    }

    /**
     * Nach dem Vidieren von selbst ablegen (Einstellung, Vorgabe aus): nur ein vorgelegtes Dokument, dessen Patient in T2med gefunden ist und
     * zum Text passt (kaum lesbarer Text nur, wenn schon jemand „Patient stimmt“ angeklickt hat), ohne Vermerk der Ärztin oder des Arztes („Nur ablegen“ ist keiner) – sonst soll die Anmeldung es erst sehen. Eine Aufgabe hält die Ablage nicht auf (Entscheidung
     * des Nutzers 21.12.2026): das Dokument geht in die Akte und bleibt mit der Aufgabe offen sichtbar; $vermerkIstAufgabe = der Vermerk steht schon als
     * Aufgabe da und zählt deshalb nicht als Vermerk. Liegt das Dokument seit dem Vorlegen in der Akte, geht so nur noch der Eintrag hinterher. Liefert, ob abgelegt wurde; ein Fehler steht danach am Dokument, es bleibt bei der Anmeldung.
     */
    public static function nachVidieren(\PraxisherzModul $k, int $id, bool $vermerkIstAufgabe = false): bool {
        $d = Dokumente::eins($id);
        $schonDa = $d && (int)$d['dok_ok'] && self::vorlegenAn();
        if (!$d || (!self::autoAn() && !$schonDa) || $d['status'] !== 'vidiert' || $d['p_stand'] !== 'gefunden' || $d['p_pid'] === '' || (!in_array($d['vidiert_notiz'], ['', Vidierknoepfe::NUR_ABLEGEN], true) && !$vermerkIstAufgabe) || $d['wieder'] !== '' || $d['akte_unklar'] !== ''
            || self::hindernis($k) !== '' || self::zweifel($d) !== '' || (Dokumente::unsicher($d) && !($schonDa && Speicher::wert('eintrag') !== '1'))) return false;
        $aufgabe = Dokumente::aufgabeOffen($id);
        try {
            $stand = self::ablegen($k, $id, Speicher::wert('eintrag') === '1', 'Von selbst nach dem Vidieren');
            // Mit offener Aufgabe bleibt es im Posteingang stehen („In der Akte“), bis die Anmeldung „Erledigt“ drückt
            if ($aufgabe && $stand !== 'abgelegt') Uebergabe::danach($id, 'aufgabe', 'Von selbst nach dem Vidieren');
            elseif ($aufgabe) Dokumente::setzen($id, ['status' => 'vidiert', 'erledigt' => 0, 'erledigt_von' => '']);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Text des Akteneintrags: von Hand geändert (rechts am Dokument), sonst der Vorschlag. */
    public static function eintragText(array $d): string {
        return (string)($d['akte_text'] ?? '') !== '' ? (string)$d['akte_text'] : self::vorschlag($d);
    }

    /** Vorschlag: Titel, Zusammenfassung, Kernaussagen, Vermerk der Ärztin bzw. des Arztes, Telefonate. */
    public static function vorschlag(array $d): string {
        $z = [Dokumente::titel($d)];
        if ($d['zusammenfassung'] !== '') $z[] = $d['zusammenfassung'];
        $kern = Dokumente::kern($d);
        foreach (Dokumente::KERN_LISTEN as $f => $titel) {
            if (!$kern[$f]) continue;
            $teile = $kern[$f];
            if ($f === 'medikation') {
                $teile = [];
                foreach (Dokumente::medikation($kern) as $art => $zeilen) foreach ($zeilen as $m) $teile[] = ($art !== '' ? mb_strtolower(Dokumente::MED_ARTEN[$art]) . ': ' : '') . $m;
            }
            $z[] = $titel . ': ' . implode('; ', $teile);
        }
        if ($d['vidiert_zeit']) $z[] = 'Vidiert: ' . $d['vidiert_name'] . ' am ' . date('d.m.Y', (int)$d['vidiert_zeit']) . (!in_array($d['vidiert_notiz'], ['', Vidierknoepfe::NUR_ABLEGEN], true) ? ' – ' . $d['vidiert_notiz'] : '');
        foreach (Dokumente::telefonate($d) as $t) $z[] = Dokumente::telefonatZeile($t);
        array_push($z, ...Mitteilen::akteZeilen($d));
        // Angekommene Antwort, die noch nicht selbst in der Akte steht – nie, wenn für sie „Nichts“ gewählt wurde
        foreach (Faxen::zumDokument((int)$d['id']) as $f) if ($f['antwort'] !== '' && $f['akte'] !== '' && $f['status'] === 'gesendet' && !(int)$f['akte_ein'] && !in_array($f['akte_stand'], ['offen', 'laeuft', 'hand', 'ohne'], true)) { $z[] = self::antwortText($f); break; }
        return implode("\n", $z);
    }

    // ---- Antwort auf ein Fax in die Akte (erst nach bestätigter Übertragung) ------------------------------------------
    public const ANTWORT_WARTEN = 1800;        // so lange versucht es der Dienst, wenn T2med gerade nicht erreichbar ist (geschrieben ist dann noch nichts)
    public const ANTWORT_UNKLAR = 900;         // ein so lange laufender Schreibversuch wurde unterbrochen
    public const UNKLAR = 'Das Schreiben in die Akte wurde unterbrochen. Bitte zuerst in T2med nachsehen, ob die Antwort dort schon steht.';
    /** Nachsatz zu UNKLAR, wenn der andere Teil der Antwort sicher noch fehlt. */
    public const REST = ['akte_dok' => ' Das Fax selbst ist sicher noch nicht dort.', 'akte_ein' => ' Der Text der Antwort ist sicher noch nicht dort.'];
    public const DOK_UNKLAR = 'Ob dieses Dokument schon in der Akte steht, ist unklar. Bitte zuerst in T2med nachsehen.';

    /** Steht bei dieser Antwort offen, ob sie schon in der Akte ist? */
    public static function antwortUnklar(array $f): bool { return str_starts_with((string)$f['akte_fehler'], self::UNKLAR); }

    /** Akteneintrag einer Antwort: an wen, wann, der Text, wer. */
    public static function antwortText(array $f): string {
        $a = Antwort::inhalt($f);
        return 'Antwort per Fax an ' . $f['name'] . ' am ' . date('d.m.Y, H:i', (int)($f['fertig'] ?: $f['auftrag_zeit'])) . ' Uhr' . (($a['von'] ?? '') !== '' ? ' (' . $a['von'] . ')' : '') . ":\n" . (string)($a['text'] ?? '');
    }

    /** Was spricht dagegen, etwas zu diesem Dokument in die Akte zu schreiben? Gleiche Regeln wie ablegen(). '' = nichts. */
    public static function antwortHindernis(\PraxisherzModul $k, array $d, bool $trotzdem = false): string {
        if (!self::an($k)) return self::mitWeg(self::GESPERRT);
        if ($d['p_stand'] !== 'gefunden' || $d['p_pid'] === '') return 'Für die Akte bitte zuerst oben den Patienten bestätigen.';
        $zweifel = self::zweifel($d);
        return $zweifel !== '' && !$trotzdem ? $zweifel . (str_contains($zweifel, 'Bitte prüfen Sie') ? '' : ' Bitte den Patienten prüfen und bestätigen.') : '';
    }

    /** Passt der Patient nicht zum Text oder war der kaum lesbar? '' = passt, schon einmal für genau diesen Patienten bestätigt oder mit ihm abgelegt. Überall diese Prüfung nehmen. */
    public static function zweifel(array $d): string {
        return (int)$d['dok_ok'] || ($d['p_bestaetigt'] !== '' && $d['p_bestaetigt'] === self::patientMarke($d)) ? '' : Geschwister::zweifel($d, Wissen::patientPasst($d));
    }

    /**
     * „Patient stimmt“: ein Mensch hat es geprüft; danach fragt an diesem Dokument nichts mehr (auch nicht beim Antworten), bis der Patient geändert wird.
     * $gesehen = Marke des angezeigten Patienten: Hat ihn inzwischen jemand geändert, gilt der Klick nicht.
     */
    public static function bestaetigen(int $id, string $wer, ?string $gesehen = null): void {
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if ($gesehen !== null && $gesehen !== self::patientMarke($d)) throw new \InvalidArgumentException('Der Patient wurde inzwischen geändert. Bitte noch einmal prüfen.');
        $offen = in_array('patient', Dokumente::unsicher($d), true);
        if ($d['p_nachname'] === '') return;
        if (self::zweifel($d) === '' && !$offen) { Geschwister::gewaehlt($d, $id, $wer); return; }
        // Vorschlag der KI von Hand bestätigt: ab jetzt wie von Hand eingetragen (die KI ändert ihn nicht mehr, kein „bitte prüfen“)
        Dokumente::setzen($id, ['p_bestaetigt' => self::patientMarke($d)] + ($d['p_stand'] === 'ki' ? ['p_stand' => 'hand'] : []));
        Dokumente::vermerken($id, $wer, 'Patient bestätigt');
        Geschwister::gewaehlt($d, $id, $wer);
    }

    /** Knopf „Patient stimmt“ an der Karte: in T2med suchen; ist es derselbe Mensch wie angezeigt, ist er damit auch bestätigt. */
    public static function stimmt(\PraxisherzModul $k, int $id, string $wer, string $gesehen): string {
        $vor = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if ($gesehen !== self::patientMarke($vor)) throw new \InvalidArgumentException('Der Patient wurde inzwischen geändert. Bitte noch einmal prüfen.');
        $stand = self::zuordnen($k, $id, $wer);
        $d = Dokumente::eins($id);
        if ($stand === 'gefunden' && $d && mb_strtolower($d['p_nachname']) === mb_strtolower($vor['p_nachname']) && $d['p_geb'] === $vor['p_geb']) self::bestaetigen($id, $wer);
        return $stand;
    }

    /** Für welchen Patienten wurde „Der Patient stimmt“ bestätigt? */
    public static function patientMarke(array $d): string { return $d['p_pid'] . '|' . $d['p_nummer'] . '|' . $d['p_geb'] . '|' . mb_strtolower((string)$d['p_nachname']); }

    /**
     * „Nicht in die Akte“ bzw. „steht schon dort“: von Hand entschieden, danach geht es wie nach der Ablage weiter. War nur ein Teil ungeklärt und der andere
     * fehlt sicher noch, gilt „steht schon dort“ nur für den ungeklärten; der andere bleibt offen (liefert false).
     */
    public static function antwortOhne(int $fax, string $wer): bool {
        $f = Faxen::eins($fax);
        foreach (self::REST as $fehlt => $satz) {
            if (!$f || $f['akte_stand'] !== 'hand' || $f['akte_fehler'] !== self::UNKLAR . $satz) continue;
            Faxen::akteSetzen($fax, [$fehlt === 'akte_dok' ? 'akte_ein' : 'akte_dok' => 1, 'akte_fehler' => $fehlt === 'akte_dok' ? 'Der Text der Antwort steht in der Akte, das Fax selbst fehlt noch.' : 'Das Fax steht in der Akte, der Text der Antwort fehlt noch.']);
            Dokumente::vermerken((int)$f['dokument'], $wer, 'In T2med nachgesehen: Ein Teil der Antwort steht in der Akte');
            return false;
        }
        $s = Speicher::pdo()->prepare("UPDATE faxe SET akte_stand = 'ohne', akte_fehler = '', geaendert = ? WHERE id = ? AND akte_stand = 'hand'");
        $s->execute([time(), $fax]);
        if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Zu dieser Antwort ist nichts mehr zu entscheiden.');
        Dokumente::vermerken((int)(Faxen::eins($fax)['dokument'] ?? 0), $wer, 'Antwort nicht (noch einmal) in die Akte geschrieben');
        Faxen::abschliessen($fax);
        return true;
    }

    private static function marke(): string { return Speicher::$data . '/akte.an'; }

    /** Marke für den Dienst praxisherz-dokumente-akte: nur da, solange etwas zu schreiben ist. */
    public static function markeSetzen(): void {
        $soll = (bool)Speicher::pdo()->query("SELECT 1 FROM faxe WHERE akte_stand IN ('offen','laeuft') LIMIT 1")->fetchColumn();
        if ($soll && !is_file(self::marke())) { file_put_contents(self::marke(), "an\n"); @chmod(self::marke(), 0600); }
        if (!$soll && is_file(self::marke())) @unlink(self::marke());
    }

    /** Dienst (jede Minute, mit Netz): angekommene Antworten in die Akte schreiben. Was nicht geht, bekommt am Dokument den Knopf „Antwort in die Akte“. Liefert [geschrieben, von Hand]. */
    public static function antwortenLauf(\PraxisherzModul $k, ?int $jetzt = null): array {
        $jetzt ??= time();
        $gut = $hand = 0;
        Uebergabe::abgleichen($k, $jetzt);
        $s = Speicher::pdo()->prepare("SELECT * FROM faxe WHERE akte_stand = 'laeuft' AND akte_zeit < ? AND NOT EXISTS (SELECT 1 FROM uebergaben u WHERE u.fax = faxe.id)");
        $s->execute([$jetzt - self::ANTWORT_UNKLAR]);
        foreach ($s->fetchAll() as $f) { Faxen::akteSetzen((int)$f['id'], ['akte_stand' => 'hand', 'akte_fehler' => self::UNKLAR]); $hand++; }
        foreach (Speicher::pdo()->query("SELECT * FROM faxe WHERE akte_stand = 'offen' AND status = 'gesendet' ORDER BY id LIMIT 20")->fetchAll() as $f) {
            if (!Dokumente::eins((int)$f['dokument'])) { Faxen::akteSetzen((int)$f['id'], ['akte_stand' => '']); continue; }       // Dokument inzwischen gelöscht
            $platz = json_decode((string)$f['akte_platz'], true);
            try {
                if (self::hindernis($k) !== '' && $jetzt - (int)$f['akte_zeit'] < self::ANTWORT_WARTEN) continue;       // z. B. Anmeldung bei T2med gerade abgelaufen
                self::antwortAblegen($k, (int)$f['id'], (string)$f['von'], is_array($platz) ? $platz : [], $jetzt);
                $gut++;
            } catch (\Throwable) { $hand++; }
        }
        self::markeSetzen();
        return [$gut, $hand];
    }

    /**
     * Antwort eines angekommenen Faxes in die Akte schreiben (Text, Fax oder beides, je Teil nur einmal), über die Kette der Basis (\PraxisherzRueckweg).
     * $platz: beim Senden gemerkter PC für GDT (leer = unbekannt); null = der PC, an dem gerade gearbeitet wird. Ein Fehler steht danach am
     * Dokument, es bleibt offen; von selbst wird nie ein zweites Mal geschrieben.
     */
    public static function antwortAblegen(\PraxisherzModul $k, int $fax, string $wer, ?array $platz, ?int $jetzt = null, bool $trotzdem = false): void {
        $jetzt ??= time();
        $f = Faxen::eins($fax);
        $d = $f ? Dokumente::eins((int)$f['dokument']) : null;
        if (!$f || !$d || $f['status'] !== 'gesendet' || $f['akte'] === '') throw new \InvalidArgumentException('Zu diesem Dokument gibt es keine Antwort für die Akte.');
        // Nur einer schreibt: Dienst und Knopf können nicht gleichzeitig dieselbe Antwort ablegen
        $s = Speicher::pdo()->prepare("UPDATE faxe SET akte_stand = 'laeuft', akte_zeit = ?, akte_fehler = '' WHERE id = ? AND akte_stand IN ('offen','hand')");
        $s->execute([$jetzt, $fax]);
        if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Die Antwort wird gerade geschrieben oder liegt schon in der Akte.');
        $dabei = '';                       // Merker des Teils, der gerade geschrieben wird oder geschrieben, aber noch nicht vermerkt ist
        $r = null; $offen = $perGdt = [];
        try {
            if ($d['status'] === 'papierkorb') throw new \InvalidArgumentException('Das Dokument liegt im Papierkorb.');
            // „Der Patient stimmt“ vom Senden gilt nur für genau diesen Patienten (er kann seitdem geändert worden sein)
            $a = Antwort::inhalt($f);
            $damals = !empty($a['trotzdem']) && ($a['patient'] ?? null) === self::patientMarke($d);
            $grund = self::antwortHindernis($k, $d, $trotzdem || $damals) ?: self::hindernis($k);
            if ($grund !== '') throw new \InvalidArgumentException($grund);
            if ($trotzdem) self::bestaetigen((int)$d['id'], $wer);
            $titel = 'Antwort: ' . Dokumente::titel($d);
            $text = in_array($f['akte'], ['text', 'beides'], true) && !(int)$f['akte_ein'] ? self::antwortText($f) : '';
            $teile = [];
            $teil = static function (string $feld, string $name, array $gdt, \Closure $fhir) use (&$teile, &$offen, &$dabei, &$perGdt, $fax): void {
                $offen[] = $feld;
                $teile[] = ['name' => $name, 'gdt' => $gdt,
                    'fhir' => static function ($f, string $kontext, string $token) use ($feld, $fhir, &$dabei): void {
                        $dabei = $feld;
                        try { $fhir($f, $kontext, $token); }
                        catch (\PraxisherzUnklar $e) { throw $e; }
                        catch (\RuntimeException | \InvalidArgumentException $e) { $dabei = ''; throw $e; }      // klar abgelehnt oder gar nicht gesendet
                    },
                    'gesichert' => static function (string $weg = '') use ($feld, $fax, &$dabei, &$perGdt): void { if ($weg === 'gdt') $perGdt[] = $feld; $dabei = $feld; Faxen::akteSetzen($fax, [$feld => 1]); $dabei = ''; }];
            };
            if (in_array($f['akte'], ['fax', 'beides'], true) && !(int)$f['akte_dok']) {
                $datei = Faxen::pfad($f);
                if (!is_file($datei) || filesize($datei) > self::MAX_AKTE) throw new \InvalidArgumentException('Das Fax fehlt oder ist für die Akte zu groß (höchstens 10 MB).');
                $pdf = (string)file_get_contents($datei);
                // Ohne Text geht per GDT wenigstens der Titel als Befundzeile mit (wie beim ganzen Dokument)
                $teil('akte_dok', 'Fax', ['pdf' => $pdf, 'text' => $text === '' ? $titel : ''], static fn($fhir, string $kontext, string $token) => $fhir->dokumentAblegen($kontext, $token, $pdf, $titel, $jetzt));
            }
            if ($text !== '') $teil('akte_ein', 'Text der Antwort', ['text' => $text], static fn($fhir, string $kontext, string $token) => $fhir->eintragAblegen($kontext, $token, Speicher::wert('kuerzel'), $text, $jetzt));
            if ($teile) {
                // Per GDT nur an einen bekannten PC: im Dienst der beim Senden gemerkte, am Knopf der, an dem gerade gearbeitet wird
                $pc = static function () use ($k, &$platz): string {
                    if ($platz === null) {
                        $kennung = \PraxisherzGdt::platzHier($k, 'Die Antwort ist noch nicht in der Akte.');
                        $platz = ['id' => $kennung, 'name' => (string)($k->arbeitsplatz()['name'] ?? '')];
                    }
                    if (!preg_match('/^[0-9a-f]{16}$/D', (string)($platz['id'] ?? ''))) throw new \InvalidArgumentException('Der PC für die Übergabe an T2med ist nicht bekannt. Bitte im Kasten am Dokument „Antwort in die Akte“ drücken.');
                    return (string)$platz['id'];
                };
                $r = \PraxisherzRueckweg::ablegen($k, ['fhir' => static fn() => dk_fhir(), 'aktion' => 'dokumente', 'titel' => $titel, 'jetzt' => $jetzt, 'teile' => $teile, 'patient' => self::patient($d), 'platz' => $pc, 'quittung' => Uebergabe::an()]);
            }
        } catch (\Throwable $e) {
            // Ohne eindeutige Antwort (Zeit überschritten, Verbindung abgebrochen, HTTP 5xx) kann der Teil schon in der Akte stehen: erst nachsehen lassen
            $unklar = $dabei !== '' || $e instanceof \PraxisherzUnklar;
            $stand = Faxen::eins($fax) ?? $f;
            $rest = array_values(array_filter($offen, static fn($x) => $x !== $dabei && !(int)$stand[$x]));
            $meldung = $unklar ? self::UNKLAR . ($rest ? self::REST[$rest[0]] : '') : mb_substr($e->getMessage(), 0, 300);
            Faxen::akteSetzen($fax, ['akte_stand' => 'hand', 'akte_fehler' => $meldung]);
            Dokumente::vermerken((int)$d['id'], $wer, 'Antwort noch nicht in der Akte' . ($unklar ? ': Ausgang unklar' : ''));
            if ($d['status'] === 'erledigt') Dokumente::oeffnen((int)$d['id'], '');
            if ($e instanceof \Error) throw $e;
            throw $unklar ? new \PraxisherzUnklar($meldung) : new \RuntimeException($meldung);
        }
        // Per GDT ist sie erst in der Akte, wenn der PC die Datei geschrieben hat (Uebergabe); bis dahin bleibt sie „laeuft“
        $unterwegs = $perGdt && Uebergabe::an();
        if ($unterwegs) Uebergabe::merken((string)$r['kennung'], (int)$d['id'], 'antwort', $perGdt, (string)($platz['name'] ?? ''), $wer, $fax, $jetzt);
        else Faxen::akteSetzen($fax, ['akte_stand' => 'fertig', 'akte_fehler' => '']);
        Dokumente::vermerken((int)$d['id'], $wer, (($r['weg'] ?? '') === 'gdt' ? 'Antwort per GDT an T2med übergeben' . (($platz['name'] ?? '') !== '' ? ', an den PC „' . $platz['name'] . '“' : '') : 'Antwort in die T2med-Akte geschrieben')
            . (($r['grund'] ?? '') !== '' ? ', weil ' . $r['grund'] : ''));
        if (!$unterwegs) Faxen::abschliessen($fax);
    }

    /** Patient des Dokuments für die Kette. p_pid „gdt“ heißt: ohne Suche in T2med übernommen (nur Patientennummer), also keine T2med-ID. */
    private static function patient(array $d): array {
        return ['pid' => $d['p_pid'] === 'gdt' ? '' : $d['p_pid'], 'nummer' => $d['p_nummer'], 'nachname' => $d['p_nachname'], 'vorname' => $d['p_vorname'], 'geburtsdatum' => $d['p_geb']];
    }

    // ---- Ganzes Dokument in die Akte ------------------------------------------------------------------------------------
    /**
     * Ungeklärte Ablage des ganzen Dokuments (Spalte akte_unklar = „Teil|Zeit|mit Eintrag“; Teil: laeuft = noch nichts gesendet, dok_ok, eintrag_ok, alles = beides in einer GDT-Datei):
     * Der Teil kann schon in der Akte stehen, erst nachsehen. null = nichts ungeklärt. Eine Ablage, die gerade läuft, zählt nicht (frisch = true).
     * @return array{teil:string,zeit:int,eintrag:bool,frisch:bool}|null
     */
    public static function unklar(array $d, ?int $jetzt = null): ?array {
        if (!preg_match('/^(laeuft|dok_ok|eintrag_ok|alles)\|(\d+)\|([01])$/D', (string)($d['akte_unklar'] ?? ''), $m)) return null;
        $frisch = $d['fehler'] === '' && ($jetzt ?? time()) - (int)$m[2] < self::ANTWORT_UNKLAR;
        if ($m[1] === 'laeuft' && !$frisch) return null;
        return ['teil' => $m[1], 'zeit' => (int)$m[2], 'eintrag' => $m[3] === '1', 'frisch' => $frisch];
    }

    /** „Steht schon in der Akte“: In T2med nachgesehen; der ungeklärte Teil gilt als geschrieben. Liefert, ob damit alles in der Akte ist. */
    public static function steht(int $id, string $wer, ?int $jetzt = null): bool {
        $jetzt ??= time();
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        $u = self::unklar($d, $jetzt);
        if ($u === null || $u['frisch'] || !in_array($d['status'], ['offen', 'vidiert'], true)) throw new \InvalidArgumentException('Zu diesem Dokument ist nichts mehr zu entscheiden.');
        $da = array_fill_keys($u['teil'] === 'alles' ? ['dok_ok', 'eintrag_ok'] : [$u['teil']], 1);
        $d = $da + $d;
        Dokumente::setzen($id, $da + ['akte_unklar' => '', 'fehler' => ''] + (isset($da['dok_ok']) ? ['dok_bestaetigt' => 0] : []));
        Dokumente::vermerken($id, $wer, 'In T2med nachgesehen: ' . ($u['teil'] === 'eintrag_ok' ? 'Der Eintrag' : 'Das Dokument') . ' steht in der Akte');
        if (!(int)$d['dok_ok'] || ($u['eintrag'] && !(int)$d['eintrag_ok'])) return false;
        self::abgelegt($id, $wer, $jetzt);
        return true;
    }

    /** Lässt sich ein fertiges Dokument noch einmal per GDT an T2med schicken (liegt in der Akte, GDT an, Patientennummer und Datei da)? */
    public static function nochmalMoeglich(\PraxisherzModul $k, array $d): bool {
        return $d['status'] === 'erledigt' && (int)$d['abgelegt'] > 0 && self::gdt($k) && Uebergabe::laufend((int)$d['id']) === null && preg_match('/^[1-9][0-9]{0,11}$/D', ltrim((string)$d['p_nummer'], '0')) === 1
            && is_file($datei = Dokumente::pfad($d)) && filesize($datei) <= self::MAX_AKTE;
    }

    /**
     * Fertiges Dokument noch einmal per GDT an T2med schicken (Wunsch des Nutzers 23.12.2026: der Auftrag kam in T2med nicht an). Nur nach Rückfrage
     * auf der Seite; geht an den PC, an dem gerade gearbeitet wird. Das Dokument bleibt erledigt. Lag das erste doch in der Akte, liegt es danach doppelt.
     */
    public static function nochmal(\PraxisherzModul $k, int $id, string $wer, ?int $jetzt = null): void {
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if (!self::nochmalMoeglich($k, $d)) throw new \InvalidArgumentException('Dieses Dokument lässt sich nicht erneut per GDT schicken.');
        $platz = \PraxisherzGdt::platzHier($k, 'Es wurde nichts geschickt.');
        $titel = Dokumente::titel($d);
        $pc = (string)($k->arbeitsplatz()['name'] ?? '');
        $kennung = \PraxisherzGdt::schreiben($k, 'dokumente', self::patient($d), (int)$d['eintrag_ok'] ? self::eintragText($d) : $titel, (string)file_get_contents(Dokumente::pfad($d)), $titel, $platz, $jetzt, Uebergabe::an());
        if (Uebergabe::an()) Uebergabe::merken($kennung, $id, 'nochmal', (int)$d['eintrag_ok'] ? ['dok_ok', 'eintrag_ok'] : ['dok_ok'], $pc, $wer, 0, $jetzt);
        Dokumente::vermerken($id, $wer, 'Erneut per GDT an T2med geschickt, an den PC „' . $pc . '“');
    }

    /** Die GDT-Datei ist am PC geschrieben (Uebergabe): jetzt erst gilt das Dokument als abgelegt. $offen: mit Aufgabe bleibt es im Posteingang. */
    public static function angekommen(int $id, string $wer, int $jetzt, bool $offen): void {
        $vor = Dokumente::eins($id);
        if (!$vor) return;
        $offen = $offen && Dokumente::aufgabeOffen($id);
        if (in_array($vor['status'], ['offen', 'vidiert'], true) && !$offen) self::abgelegt($id, $wer, $jetzt);
        elseif ($vor['status'] !== 'arzt') Dokumente::setzen($id, ['abgelegt' => $jetzt, 'abgelegt_von' => mb_substr($wer, 0, 80), 'fehler' => '', 'akte_unklar' => '']);
        else Dokumente::setzen($id, ['fehler' => '', 'akte_unklar' => '']);              // „Gesehen“ zurückgenommen: liegt wieder bei Ärztin oder Arzt
        Rueck::nachziehen($vor);
    }

    private static function abgelegt(int $id, string $wer, int $jetzt): void {
        Dokumente::setzen($id, ['status' => 'erledigt', 'abgelegt' => $jetzt, 'abgelegt_von' => mb_substr($wer, 0, 80), 'erledigt' => $jetzt, 'erledigt_von' => mb_substr($wer, 0, 80), 'fehler' => '', 'akte_unklar' => '']);
    }

    /**
     * Dokument in die Akte legen, auf Wunsch mit Eintrag, und erledigen. Das Dokument geht nie doppelt (dok_ok); scheitert nur der Eintrag,
     * bleibt das Dokument offen und der Knopf schickt beim nächsten Mal nur noch ihn. Ist der Ausgang ungeklärt, geht nichts mehr hinaus, bis jemand in
     * T2med nachgesehen hat ($nachgesehen = Zeit des ungeklärten Versuchs, zu dem die Rückfrage gehörte). $beimArzt = beim Vorlegen: Das Dokument bleibt bei
     * Ärztin oder Arzt und wird nicht erledigt.
     * Liefert 'abgelegt' oder 'unterwegs': Per GDT gilt es erst als abgelegt, wenn der PC die Datei geschrieben hat (Uebergabe).
     */
    public static function ablegen(\PraxisherzModul $k, int $id, bool $mitEintrag, string $wer, ?int $jetzt = null, bool $trotzdem = false, int $nachgesehen = 0, bool $beimArzt = false): string {
        $jetzt ??= time();
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if (!in_array($d['status'], $beimArzt ? ['arzt'] : ['offen', 'vidiert'], true)) throw new \InvalidArgumentException($d['status'] === 'arzt' ? 'Das Dokument liegt noch bei Ärztin oder Arzt.' : 'Dieses Dokument lässt sich gerade nicht ablegen.');
        $grund = self::hindernis($k);
        if ($grund !== '') throw new \RuntimeException($grund);
        if ($d['p_stand'] !== 'gefunden' || $d['p_pid'] === '') throw new \InvalidArgumentException('Bitte bestätigen Sie zuerst oben den Patienten.');
        // Passt der Patient zum Text? Sonst nur mit ausdrücklicher Bestätigung (falsche Akte ist der teuerste Fehler).
        $zweifel = self::zweifel($d);
        if ($zweifel !== '' && !$trotzdem) throw new \InvalidArgumentException($zweifel . ($zweifel === Wissen::KURZE_MAIL ? ' Gehört sie dazu, klicken Sie noch einmal auf „In die Akte“.' : (str_contains($zweifel, 'Bitte prüfen Sie') ? ' Stimmt er, klicken Sie oben auf „Patient stimmt“.' : ' Bitte prüfen und oben „Patient stimmt“ anklicken.')));
        if ($zweifel !== '') self::bestaetigen($id, $wer);
        $u = self::unklar($d, $jetzt);
        if ($u !== null && $u['frisch']) throw new \InvalidArgumentException('Das Dokument wird gerade in die Akte gelegt. Bitte einen Augenblick warten.');
        if ($u !== null && $nachgesehen !== $u['zeit']) throw new \InvalidArgumentException(self::DOK_UNKLAR);
        $lauf = Uebergabe::laufend($id);
        if ($lauf !== null && $lauf['art'] !== 'arzt') throw new \InvalidArgumentException('Das Dokument geht gerade an T2med. Bitte einen Augenblick warten.');
        $datei = Dokumente::pfad($d);
        if (!(int)$d['dok_ok'] && (!is_file($datei) || filesize($datei) > self::MAX_AKTE)) throw new \InvalidArgumentException('Die Datei fehlt oder ist für die Akte zu groß (höchstens 10 MB).');
        $titel = Dokumente::titel($d);
        $eintrag = $mitEintrag && !(int)$d['eintrag_ok'];
        $teile = $perGdt = [];
        // Vor dem Senden vermerken, welcher Teil unterwegs ist: Bricht es ab, fragt der nächste Versuch zuerst nach
        $marke = static fn(string $teil): string => $teil . '|' . $jetzt . '|' . ($mitEintrag ? '1' : '0');
        $schreiben = static fn(string $teil, \Closure $fhir): \Closure => static function ($f, string $kontext, string $token) use ($id, $teil, $fhir, $marke): void {
            Dokumente::setzen($id, ['akte_unklar' => $marke($teil)]);
            try { $fhir($f, $kontext, $token); }
            catch (\PraxisherzUnklar $e) { throw $e; }
            catch (\RuntimeException | \InvalidArgumentException $e) { Dokumente::setzen($id, ['akte_unklar' => $marke('laeuft')]); throw $e; }       // klar abgelehnt oder gar nicht gesendet
        };
        if (!(int)$d['dok_ok']) {
            $pdf = (string)file_get_contents($datei);
            // Ohne Eintrag geht per GDT wenigstens der Titel als Befundzeile mit: T2med bildet den Karteieintrag aus diesen Zeilen (sonst „Dokument <Datum>“).
            $teile[] = ['name' => 'Dokument', 'gdt' => ['pdf' => $pdf, 'text' => $eintrag ? '' : $titel],
                'fhir' => $schreiben('dok_ok', static fn($f, string $kontext, string $token) => $f->dokumentAblegen($kontext, $token, $pdf, $titel, $jetzt)),
                'gesichert' => static function (string $weg = '') use ($id, $marke, &$perGdt): void { if ($weg === 'gdt') $perGdt[] = 'dok_ok'; Dokumente::setzen($id, ['dok_ok' => 1, 'dok_bestaetigt' => in_array($weg, ['fhir', 'geraet'], true) ? time() : 0, 'akte_unklar' => $marke('laeuft')]); }];
        }
        if ($eintrag) {
            $text = self::eintragText($d);
            $teile[] = ['name' => 'Eintrag', 'gdt' => ['text' => $text],
                'fhir' => $schreiben('eintrag_ok', static fn($f, string $kontext, string $token) => $f->eintragAblegen($kontext, $token, Speicher::wert('kuerzel'), $text, $jetzt)),
                'gesichert' => static function (string $weg = '') use ($id, $marke, &$perGdt): void { if ($weg === 'gdt') $perGdt[] = 'eintrag_ok'; Dokumente::setzen($id, ['eintrag_ok' => 1, 'akte_unklar' => $marke('laeuft')]); }];
        }
        // Kette der Basis: Device Flow, sonst GDT. Die GDT-Datei geht immer an den PC, an dem dieser Browser läuft (dort liest T2med sie ein). Ohne
        // bekannten oder ohne verbundenen Agent bleibt das Dokument offen – sonst holte der nächste beliebige PC den Auftrag ab.
        $wie = 'In die T2med-Akte gelegt'; $weil = '';
        if ($teile) {
            $pc = '';
            // Nur einer schreibt: Zwei Klicks (oder zwei Personen) können nicht gleichzeitig dasselbe Dokument ablegen
            $s = Speicher::pdo()->prepare("UPDATE dokumente SET akte_unklar = ?, fehler = '' WHERE id = ? AND akte_unklar = ? AND dok_ok = ? AND eintrag_ok = ? AND abgelegt = 0");
            $s->execute([$marke('laeuft'), $id, $d['akte_unklar'], (int)$d['dok_ok'], (int)$d['eintrag_ok']]);
            if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Das Dokument wird gerade in die Akte gelegt oder liegt schon dort. Bitte die Seite neu laden.');
            try {
                $r = \PraxisherzRueckweg::ablegen($k, ['fhir' => static fn() => dk_fhir(), 'aktion' => 'dokumente', 'titel' => $titel, 'jetzt' => $jetzt, 'teile' => $teile,
                    'patient' => self::patient($d), 'quittung' => Uebergabe::an(),
                    'platz' => static function () use ($k, &$pc): string { $id = \PraxisherzGdt::platzHier($k, 'Das Dokument bleibt offen.'); $pc = (string)($k->arbeitsplatz()['name'] ?? ''); return $id; }]);
            } catch (\Throwable $e) {
                $offen = self::unklar(['fehler' => 'x'] + (array)Dokumente::eins($id), $jetzt);
                if ($offen !== null) Dokumente::vermerken($id, $wer, 'Ablage in T2med unklar: bitte dort nachsehen');
                Dokumente::setzen($id, ['fehler' => $e instanceof \Error ? self::DOK_UNKLAR : mb_substr($e->getMessage(), 0, 300)] + ($offen === null ? ['akte_unklar' => ''] : []));
                if ($e instanceof \Error) throw $e;
                throw $e instanceof \PraxisherzUnklar ? $e : new \RuntimeException($e->getMessage());
            }
            if ($r['weg'] === 'gdt') $wie = 'Per GDT an T2med übergeben, an den PC „' . $pc . '“';
            if ($r['grund'] !== '') $weil = ', weil ' . $r['grund'];
        }
        $unterwegs = $perGdt && Uebergabe::an();
        if ($unterwegs) Uebergabe::merken((string)$r['kennung'], $id, $beimArzt ? 'arzt' : 'ablegen', $perGdt, $pc, $wer, 0, $jetzt);
        // Beim Vorlegen losgeschickt und noch nicht am PC: Was jetzt hinzukommt, wartet auf denselben Bescheid
        elseif ($lauf !== null && !$beimArzt) { Uebergabe::danach($id, 'ablegen', $wer); $unterwegs = true; if (!$teile) $wie = 'In die Akte: das Dokument geht noch an T2med'; }
        if ($unterwegs || $beimArzt) Dokumente::setzen($id, ['fehler' => '', 'akte_unklar' => '']); else self::abgelegt($id, $wer, $jetzt);
        Dokumente::vermerken($id, $wer, $wie . $weil . ($mitEintrag ? ' (mit Eintrag)' : '') . ($zweifel !== '' ? ' – Patient trotz Hinweis bestätigt' : ''));
        return $unterwegs ? 'unterwegs' : 'abgelegt';
    }
}
