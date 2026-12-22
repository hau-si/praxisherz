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

    /** Gibt die Basis diesem Modul einen Weg nach T2med (Device Flow mit Freigabe oder GDT; auch beides)? */
    public static function an(?\PraxisherzModul $k = null): bool {
        $k ??= dk_modul();
        return self::gdt($k) || $k->verbindung('t2med_geraet') !== null;
    }

    /** GDT eingeschaltet (Einrichtung → T2med → Zugang je Modul): Ablage als GDT-Ergebnis nach Patientennummer geht, auch als Ersatz für den Device Flow. */
    public static function gdt(\PraxisherzModul $k): bool { return class_exists('PraxisherzGdt') && \PraxisherzGdt::aktiv($k); }

    /** Warum geht T2med gerade nicht? '' = es geht. */
    public static function hindernis(\PraxisherzModul $k): string {
        return self::hinweis($k)['text'] ?? '';
    }

    /** Derselbe Grund mit direktem Link zur Einstellung (für Admins). @return array{text:string,link:string,knopf:string}|null */
    public static function hinweis(\PraxisherzModul $k): ?array {
        if (self::gdt($k)) return null;
        if (!self::an($k)) return ['text' => 'Das Ablegen in T2med ist für Dokumente noch nicht freigeschaltet.', 'link' => self::ZUGANG, 'knopf' => 'Freischalten'];
        if ($k->t2medZugang(60) === null) return ['text' => 'Praxisherz ist nicht bei T2med angemeldet.', 'link' => self::ANMELDUNG, 'knopf' => 'Zur Anmeldung'];
        return null;
    }

    /** Patienten des Dokuments in T2med suchen und den Stand merken. Liefert den neuen Stand (gefunden | mehrdeutig | unbekannt). */
    public static function zuordnen(\PraxisherzModul $k, int $id, string $wer = ''): string {
        // Patientennummer aus dem Telefonbuch, wenn Name und Geburtsdatum eindeutig passen (für GDT nötig, bei FHIR engt sie die Suche ein).
        Telefonbuch::ergaenzen($id);
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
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
            if (!preg_match('/^[1-9][0-9]{0,11}$/D', (string)$d['p_nummer'])) throw new \InvalidArgumentException('Per GDT braucht es die Patientennummer aus T2med (Patient aus dem Telefonbuch wählen oder Nummer eintragen).');
            Dokumente::setzen($id, ['p_stand' => 'gefunden', 'p_pid' => 'gdt', 'p_treffer' => '']);
            Dokumente::vermerken($id, $wer, 'Für T2med übernommen (GDT, Patientennummer ' . $d['p_nummer'] . ')');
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
            $v = json_decode((string)(Dokumente::eins((int)$id)['vorgabe'] ?? ''), true);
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
                return;
            }
        }
        throw new \InvalidArgumentException('Dieser Treffer steht nicht (mehr) zur Wahl. Bitte neu suchen.');
    }

    public static function autoAn(): bool { return self::an() && Speicher::wert('auto_ablage') === '1'; }

    /**
     * Nach dem Vidieren von selbst ablegen (Einstellung, Vorgabe aus): nur ein vorgelegtes Dokument, dessen Patient in T2med gefunden ist und
     * zum Text passt, ohne Vermerk der Ärztin oder des Arztes – sonst soll die Anmeldung es erst sehen. Eine Aufgabe hält die Ablage nicht auf (Entscheidung
     * des Nutzers 21.12.2026): das Dokument geht in die Akte und bleibt mit der Aufgabe offen sichtbar; $vermerkIstAufgabe = der Vermerk steht schon als
     * Aufgabe da und zählt deshalb nicht als Vermerk. Liefert, ob abgelegt wurde; ein Fehler steht danach am Dokument, es bleibt bei der Anmeldung.
     */
    public static function nachVidieren(\PraxisherzModul $k, int $id, bool $vermerkIstAufgabe = false): bool {
        $d = Dokumente::eins($id);
        if (!$d || !self::autoAn() || $d['status'] !== 'vidiert' || $d['p_stand'] !== 'gefunden' || $d['p_pid'] === '' || ($d['vidiert_notiz'] !== '' && !$vermerkIstAufgabe) || $d['wieder'] !== ''
            || self::hindernis($k) !== '' || Wissen::patientPasst($d) !== '' || Dokumente::unsicher($d)) return false;
        $aufgabe = Dokumente::aufgabeOffen($id);
        try {
            self::ablegen($k, $id, Speicher::wert('eintrag') === '1', 'Von selbst nach dem Vidieren');
            // Mit offener Aufgabe bleibt es im Posteingang stehen („In der Akte“), bis die Anmeldung „Erledigt“ drückt
            if ($aufgabe) Dokumente::setzen($id, ['status' => 'vidiert', 'erledigt' => 0, 'erledigt_von' => '']);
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
        if ($d['vidiert_zeit']) $z[] = 'Vidiert: ' . $d['vidiert_name'] . ' am ' . date('d.m.Y', (int)$d['vidiert_zeit']) . ($d['vidiert_notiz'] !== '' ? ' – ' . $d['vidiert_notiz'] : '');
        foreach (Dokumente::telefonate($d) as $t) $z[] = Dokumente::telefonatZeile($t);
        // Angekommene Antwort, die noch nicht selbst in der Akte steht – nie, wenn für sie „Nichts“ gewählt wurde
        foreach (Faxen::zumDokument((int)$d['id']) as $f) if ($f['antwort'] !== '' && $f['akte'] !== '' && $f['status'] === 'gesendet' && !(int)$f['akte_ein'] && !in_array($f['akte_stand'], ['offen', 'laeuft', 'hand', 'ohne'], true)) { $z[] = self::antwortText($f); break; }
        return implode("\n", $z);
    }

    // ---- Antwort auf ein Fax in die Akte (erst nach bestätigter Übertragung) ------------------------------------------
    public const ANTWORT_WARTEN = 1800;        // so lange versucht es der Dienst, wenn T2med gerade nicht erreichbar ist (geschrieben ist dann noch nichts)
    public const ANTWORT_UNKLAR = 900;         // ein so lange laufender Schreibversuch wurde unterbrochen
    public const UNKLAR = 'Das Schreiben in die Akte wurde unterbrochen. Bitte zuerst in T2med nachsehen, ob die Antwort dort schon steht.';

    /** Akteneintrag einer Antwort: an wen, wann, der Text, wer. */
    public static function antwortText(array $f): string {
        $a = Antwort::inhalt($f);
        return 'Antwort per Fax an ' . $f['name'] . ' am ' . date('d.m.Y, H:i', (int)($f['fertig'] ?: $f['auftrag_zeit'])) . ' Uhr' . (($a['von'] ?? '') !== '' ? ' (' . $a['von'] . ')' : '') . ":\n" . (string)($a['text'] ?? '');
    }

    /** Was spricht dagegen, etwas zu diesem Dokument in die Akte zu schreiben? Gleiche Regeln wie ablegen(). '' = nichts. */
    public static function antwortHindernis(\PraxisherzModul $k, array $d, bool $trotzdem = false): string {
        if (!self::an($k)) return 'Das Ablegen in T2med ist für Dokumente noch nicht freigeschaltet.';
        if ($d['p_stand'] !== 'gefunden' || $d['p_pid'] === '') return 'Für die Akte bitte zuerst oben den Patienten bestätigen.';
        $zweifel = Wissen::patientPasst($d);
        return $zweifel !== '' && !$trotzdem ? $zweifel . ' Bitte den Patienten prüfen und bestätigen.' : '';
    }

    /** Für welchen Patienten wurde „Der Patient stimmt“ bestätigt? */
    public static function patientMarke(array $d): string { return $d['p_pid'] . '|' . $d['p_nummer'] . '|' . $d['p_geb'] . '|' . mb_strtolower((string)$d['p_nachname']); }

    /** „Nicht in die Akte“ bzw. „steht schon dort“: von Hand entschieden, danach geht es wie nach der Ablage weiter. */
    public static function antwortOhne(int $fax, string $wer): void {
        $s = Speicher::pdo()->prepare("UPDATE faxe SET akte_stand = 'ohne', akte_fehler = '', geaendert = ? WHERE id = ? AND akte_stand = 'hand'");
        $s->execute([time(), $fax]);
        if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Zu dieser Antwort ist nichts mehr zu entscheiden.');
        Dokumente::vermerken((int)(Faxen::eins($fax)['dokument'] ?? 0), $wer, 'Antwort nicht (noch einmal) in die Akte geschrieben');
        Faxen::abschliessen($fax);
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
        $s = Speicher::pdo()->prepare("SELECT * FROM faxe WHERE akte_stand = 'laeuft' AND akte_zeit < ?");
        $s->execute([$jetzt - self::ANTWORT_UNKLAR]);
        foreach ($s->fetchAll() as $f) { Faxen::akteSetzen((int)$f['id'], ['akte_stand' => 'hand', 'akte_fehler' => self::UNKLAR]); $hand++; }
        foreach (Speicher::pdo()->query("SELECT * FROM faxe WHERE akte_stand = 'offen' AND status = 'gesendet' ORDER BY id LIMIT 20")->fetchAll() as $f) {
            if (!Dokumente::eins((int)$f['dokument'])) { Faxen::akteSetzen((int)$f['id'], ['akte_stand' => '']); continue; }       // Dokument inzwischen gelöscht
            $platz = json_decode((string)$f['akte_platz'], true);
            try {
                if (self::hindernis($k) !== '' && $jetzt - (int)$f['akte_zeit'] < self::ANTWORT_WARTEN) continue;       // z. B. Anmeldung bei T2med gerade abgelaufen
                self::antwortAblegen($k, (int)$f['id'], (string)$f['von'], is_array($platz) ? $platz : null, $jetzt);
                $gut++;
            } catch (\Throwable) { $hand++; }
        }
        self::markeSetzen();
        return [$gut, $hand];
    }

    /**
     * Antwort eines angekommenen Faxes in die Akte schreiben (Text, Fax oder beides, je Teil nur einmal). $platz: PC für den GDT-Weg. Ein Fehler steht danach am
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
        $schreibt = false;                 // ab hier könnte T2med den Eintrag schon haben, auch wenn keine Antwort kommt
        try {
            if ($d['status'] === 'papierkorb') throw new \InvalidArgumentException('Das Dokument liegt im Papierkorb.');
            // „Der Patient stimmt“ vom Senden gilt nur für genau diesen Patienten (er kann seitdem geändert worden sein)
            $a = Antwort::inhalt($f);
            $damals = !empty($a['trotzdem']) && ($a['patient'] ?? null) === self::patientMarke($d);
            $grund = self::antwortHindernis($k, $d, $trotzdem || $damals) ?: self::hindernis($k);
            if ($grund !== '') throw new \InvalidArgumentException($grund);
            $titel = 'Antwort: ' . Dokumente::titel($d);
            $text = in_array($f['akte'], ['text', 'beides'], true) && !(int)$f['akte_ein'] ? self::antwortText($f) : '';
            $pdf = '';
            if (in_array($f['akte'], ['fax', 'beides'], true) && !(int)$f['akte_dok']) {
                $datei = Faxen::pfad($f);
                if (!is_file($datei) || filesize($datei) > self::MAX_AKTE) throw new \InvalidArgumentException('Das Fax fehlt oder ist für die Akte zu groß (höchstens 10 MB).');
                $pdf = (string)file_get_contents($datei);
            }
            $patient = ['pid' => $d['p_pid'], 'nummer' => $d['p_nummer'], 'nachname' => $d['p_nachname'], 'vorname' => $d['p_vorname'], 'geburtsdatum' => $d['p_geb']];
            if (self::gdt($k)) {
                if ($platz === null || !preg_match('/^[0-9a-f]{16}$/D', (string)($platz['id'] ?? ''))) throw new \InvalidArgumentException('Der PC für die Übergabe an T2med ist nicht bekannt. Bitte im Kasten am Dokument „Antwort in die Akte“ drücken.');
                if ($text !== '' || $pdf !== '') \PraxisherzGdt::senden($k, 'dokumente', array_diff_key($patient, ['pid' => 1]), $text !== '' ? $text : $titel, $pdf, $titel, (string)$platz['id'], $jetzt);
                Faxen::akteSetzen($fax, ($text !== '' ? ['akte_ein' => 1] : []) + ($pdf !== '' ? ['akte_dok' => 1] : []) + ['akte_fehler' => '']);
            } elseif ($text !== '' || $pdf !== '') {
                $zugang = (array)$k->t2medZugang(60);
                $fhir = dk_fhir();
                $kontext = $fhir->kontextOhneAkte($zugang, $patient)['kontext'];
                $schreibt = true;
                if ($pdf !== '') { $fhir->dokumentAblegen($kontext, (string)$zugang['token'], $pdf, $titel, $jetzt); Faxen::akteSetzen($fax, ['akte_dok' => 1]); }
                if ($text !== '') { $fhir->eintragAblegen($kontext, (string)$zugang['token'], Speicher::wert('kuerzel'), $text, $jetzt); Faxen::akteSetzen($fax, ['akte_ein' => 1]); }
            }
        } catch (\Throwable $e) {
            // Ohne eindeutige Antwort (Zeit überschritten, Verbindung abgebrochen, HTTP 5xx) kann der Eintrag schon in der Akte stehen: erst nachsehen lassen
            $unklar = $schreibt && !$e instanceof Abgelehnt && !$e instanceof \InvalidArgumentException;
            Faxen::akteSetzen($fax, ['akte_stand' => 'hand', 'akte_fehler' => $unklar ? self::UNKLAR : mb_substr($e->getMessage(), 0, 300)]);
            Dokumente::vermerken((int)$d['id'], $wer, 'Antwort noch nicht in der Akte');
            if ($d['status'] === 'erledigt') Dokumente::oeffnen((int)$d['id'], '');
            if ($e instanceof \Error) throw $e;
            throw new \RuntimeException($unklar ? self::UNKLAR : $e->getMessage());
        }
        Faxen::akteSetzen($fax, ['akte_stand' => 'fertig', 'akte_fehler' => '']);
        Dokumente::vermerken((int)$d['id'], $wer, self::gdt($k) ? 'Antwort per GDT an T2med übergeben' . (($platz['name'] ?? '') !== '' ? ', an den PC „' . $platz['name'] . '“' : '') : 'Antwort in die T2med-Akte geschrieben');
        Faxen::abschliessen($fax);
    }

    /**
     * Dokument in die Akte legen, auf Wunsch mit Eintrag, und erledigen. Das Dokument geht nie doppelt (dok_ok); scheitert nur der Eintrag,
     * bleibt das Dokument offen und der Knopf schickt beim nächsten Mal nur noch ihn.
     */
    public static function ablegen(\PraxisherzModul $k, int $id, bool $mitEintrag, string $wer, ?int $jetzt = null, bool $trotzdem = false): void {
        $jetzt ??= time();
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if (!in_array($d['status'], ['offen', 'vidiert'], true)) throw new \InvalidArgumentException($d['status'] === 'arzt' ? 'Das Dokument liegt noch bei Ärztin oder Arzt.' : 'Dieses Dokument lässt sich gerade nicht ablegen.');
        $grund = self::hindernis($k);
        if ($grund !== '') throw new \RuntimeException($grund);
        if ($d['p_stand'] !== 'gefunden' || $d['p_pid'] === '') throw new \InvalidArgumentException('Bitte bestätigen Sie zuerst oben den Patienten.');
        // Passt der Patient zum Text? Sonst nur mit ausdrücklicher Bestätigung (falsche Akte ist der teuerste Fehler).
        $zweifel = (int)$d['dok_ok'] ? '' : Wissen::patientPasst($d);
        if ($zweifel !== '' && !$trotzdem) throw new \InvalidArgumentException($zweifel . ' Bitte den Patienten prüfen und die Ablage ausdrücklich bestätigen.');
        $datei = Dokumente::pfad($d);
        if (!(int)$d['dok_ok'] && (!is_file($datei) || filesize($datei) > self::MAX_AKTE)) throw new \InvalidArgumentException('Die Datei fehlt oder ist für die Akte zu groß (höchstens 10 MB).');
        $titel = Dokumente::titel($d);
        $eintrag = $mitEintrag && !(int)$d['eintrag_ok'];
        $teile = [];
        if (!(int)$d['dok_ok']) {
            $pdf = (string)file_get_contents($datei);
            // Ohne Eintrag geht per GDT wenigstens der Titel als Befundzeile mit: T2med bildet den Karteieintrag aus diesen Zeilen (sonst „Dokument <Datum>“).
            $teile[] = ['name' => 'Dokument', 'gdt' => ['pdf' => $pdf, 'text' => $eintrag ? '' : $titel],
                'fhir' => static fn($f, string $kontext, string $token) => $f->dokumentAblegen($kontext, $token, $pdf, $titel, $jetzt),
                'gesichert' => static fn() => Dokumente::setzen($id, ['dok_ok' => 1])];
        }
        if ($eintrag) {
            $text = self::eintragText($d);
            $teile[] = ['name' => 'Eintrag', 'gdt' => ['text' => $text],
                'fhir' => static fn($f, string $kontext, string $token) => $f->eintragAblegen($kontext, $token, Speicher::wert('kuerzel'), $text, $jetzt),
                'gesichert' => static fn() => Dokumente::setzen($id, ['eintrag_ok' => 1])];
        }
        // Kette der Basis: Device Flow, sonst GDT. Die GDT-Datei geht immer an den PC, an dem dieser Browser läuft (dort liest T2med sie ein). Ohne
        // bekannten oder ohne verbundenen Agent bleibt das Dokument offen – sonst holte der nächste beliebige PC den Auftrag ab.
        $wie = 'In die T2med-Akte gelegt'; $weil = '';
        if ($teile) {
            $pc = '';
            try {
                $r = \PraxisherzRueckweg::ablegen($k, ['fhir' => static fn() => dk_fhir(), 'aktion' => 'dokumente', 'titel' => $titel, 'jetzt' => $jetzt, 'teile' => $teile,
                    'patient' => ['pid' => $d['p_pid'] === 'gdt' ? '' : $d['p_pid'], 'nummer' => $d['p_nummer'], 'nachname' => $d['p_nachname'], 'vorname' => $d['p_vorname'], 'geburtsdatum' => $d['p_geb']],
                    'platz' => static function () use ($k, &$pc): string { $id = \PraxisherzGdt::platzHier($k, 'Das Dokument bleibt offen.'); $pc = (string)($k->arbeitsplatz()['name'] ?? ''); return $id; }]);
            } catch (\Throwable $e) {
                if ($e instanceof \Error) throw $e;
                Dokumente::setzen($id, ['fehler' => mb_substr($e->getMessage(), 0, 300)]);
                throw $e instanceof \PraxisherzUnklar ? $e : new \RuntimeException($e->getMessage());
            }
            if ($r['weg'] === 'gdt') $wie = 'Per GDT an T2med übergeben, an den PC „' . $pc . '“';
            if ($r['grund'] !== '') $weil = ', weil ' . $r['grund'];
        }
        Dokumente::setzen($id, ['status' => 'erledigt', 'abgelegt' => $jetzt, 'abgelegt_von' => mb_substr($wer, 0, 80), 'erledigt' => $jetzt, 'erledigt_von' => mb_substr($wer, 0, 80), 'fehler' => '']);
        Dokumente::vermerken($id, $wer, $wie . $weil . ($mitEintrag ? ' (mit Eintrag)' : '') . ($zweifel !== '' ? ' – Patient trotz Hinweis bestätigt' : ''));
    }
}
