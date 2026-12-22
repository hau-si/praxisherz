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
     * zum Text passt, ohne Vermerk der Ärztin oder des Arztes und ohne offene Aufgabe – sonst soll die Anmeldung es erst sehen.
     * Liefert, ob abgelegt wurde; ein Fehler steht danach am Dokument, es bleibt bei der Anmeldung.
     */
    public static function nachVidieren(\PraxisherzModul $k, int $id): bool {
        $d = Dokumente::eins($id);
        if (!$d || !self::autoAn() || $d['status'] !== 'vidiert' || $d['p_stand'] !== 'gefunden' || $d['p_pid'] === '' || $d['vidiert_notiz'] !== '' || $d['wieder'] !== ''
            || self::hindernis($k) !== '' || Wissen::patientPasst($d) !== '' || Dokumente::unsicher($d)) return false;
        foreach (Dokumente::aufgaben($id) as $a) if (!(int)$a['erledigt']) return false;
        try {
            self::ablegen($k, $id, Speicher::wert('eintrag') === '1', 'Von selbst nach dem Vidieren');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** PC dieses Browsers für den GDT-Weg; wirft, wenn Praxisherz ihn nicht kennt oder sein Agent sich nicht meldet. @return array{id:string,name:string} */
    public static function gdtPlatz(\PraxisherzModul $k): array {
        $p = $k->arbeitsplatz();
        if ($p === null || !preg_match('/^[0-9a-f]{16}$/D', $p['id'])) throw new \InvalidArgumentException('Per GDT geht das Dokument an den PC, an dem Sie arbeiten – Praxisherz kennt diesen PC nicht. Bitte Praxisherz einmal über den Agent öffnen (Aufruf aus T2med oder „Praxisherz öffnen“ am Symbol in der Taskleiste) oder unter Mein Konto → Mein Arbeitsplatz „Diesen PC erkennen“. Das Dokument bleibt offen.');
        if (!$p['online']) throw new \RuntimeException('Der Praxisherz-Agent auf diesem PC („' . $p['name'] . '“) meldet sich nicht. Bitte den Agent prüfen (Symbol in der Taskleiste). Das Dokument bleibt offen.');
        return ['id' => $p['id'], 'name' => $p['name']];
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
        return implode("\n", $z);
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
                    'platz' => static function () use ($k, &$pc): string { $p = self::gdtPlatz($k); $pc = $p['name']; return $p['id']; }]);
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
