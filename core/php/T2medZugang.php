<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Zugang je Modul zu T2med (Einrichtung → T2med → Zugang je Modul).
 *
 * Drei unabhängige Haken je Modul, geschaltet nur hier (Entscheidungen des Nutzers 21.12.2026; Schalter „ohne_akte“ in den Modulen gibt es nicht mehr):
 *  1. gdt – Dateien über den Agent, keine Freigabe nötig.
 *  2. aufruf – FHIR mit Aufruf aus der Akte; geht neben GDT, jeder Start merkt seine Art.
 *  3. ohne – Device Flow ohne Aufruf, nur mit dem Datum der Freigabe.
 * Zurück in die Akte nehmen die Module FHIR, sonst Device Flow, sonst GDT (PraxisherzRueckweg der Modulhilfe).
 * „weg“ ist nur noch abgeleitet (gdt = ausschließlich GDT), für Module mit älterer Fassung.
 * „Ohne Aufruf“ gilt nur mit eingetragener Freigabe durch T2med für genau dieses Modul (Vorgabe von T2med, 15.12.2026).
 * Gespeichert und an die Module verteilt wird im root-Dienst (verbindungen.py, Aktion „t2med-zugang“); hier stehen Anzeige,
 * Formular-Auswertung und die Gerätedateien für den GDT-Import in T2med.
 */
final class T2medZugang {
    /** Ohne eigene Wahl: nur GDT. Die FHIR-Wege schaltet die Praxis ein, wenn T2med sie freigegeben hat (gleich ZUGANG_VORGABE in verbindungen.py). */
    public const VORGABE = ['weg' => 'gdt', 'gdt' => true, 'aufruf' => false, 'ohne' => false, 'freigabe' => ''];
    /** Fehlende Felder in einem gespeicherten Eintrag (gespeichert, bevor es das Feld „gdt“ gab). */
    private const ALT = ['weg' => 'fhir', 'gdt' => false, 'aufruf' => true, 'ohne' => false, 'freigabe' => ''];

    /** Kürzel der GDT-Geräte je Aktion (zwei Zeichen; mit „PH“ davor = Kürzel für die Austauschdateien, vier Zeichen). */
    public const KUERZEL = ['kasse' => 'KA', 'signatur' => 'SG', 'fragebogen' => 'FB', 'fragebogen-scores' => 'FS', 'fragebogen-geri' => 'FG', 'sono' => 'SO', 'sono-archiv' => 'SA',
        'sono-schnell-1' => 'S1', 'sono-schnell-2' => 'S2', 'sono-schnell-3' => 'S3', 'telefon' => 'TF', 'telefon-sms' => 'TS', 'telefon-patient' => 'TP', 'dokumente' => 'DK', 'auswertung-offen' => 'AO', 'doku' => 'GD', 'kalender' => 'KL'];

    /** Einstiege, die nur einen Patienten öffnen: nie Ersatzgerät für ein Ergebnis (Praxen haben dafür womöglich kein Gerät in T2med eingerichtet). */
    public const NUR_HIN = ['telefon-patient', 'auswertung-offen'];

    /** Module, die ohne eigene Wahl keinen Aufruf annehmen (gleich ZUGANG_AUS in verbindungen.py): Der Aufruf bringt Gesundheitsdaten auf den Bildschirm. */
    public const AUS = ['auswertung'];

    /** Informationstyp in T2med (Feld eintragFachinformationstyp): 2 = Befund, 145 = Sonographie (aus Exporten von T2med abgelesen). */
    public const INFOTYP = ['sono' => 145];
    public const INFOTYP_VORGABE = 2;
    /**
     * „Anzahl der Zeilen“ in der Gerätedatei: so viele Befundzeilen (6220) übernimmt T2med in den Eintrag. Sono-Befunde haben je Organ eine Zeile
     * (Meldung des Nutzers 17.12.2026: nach 5 Zeilen abgeschnitten), das Telefon schreibt die Dokumentation der Hausbesuche, Doku den
     * Entwurf zum Gespräch (gleich Akte::GDT_ZEILEN dort). Höchstwert in T2med nicht bekannt.
     */
    public const ZEILEN = ['sono' => 99, 'fragebogen' => 99, 'telefon' => 99, 'doku' => 99, 'kalender' => 99];
    public const ZEILEN_VORGABE = 5;


    public const ORDNER = 'C:\\Praxisherz\\GDT';
    public const T2MED_ID = 'T2MED_PX';                  // GDT-ID von T2med (Empfänger der Ergebnisse), wie beim Gerät „Akte öffnen“

    /** Module mit einer T2med-Verbindung (t2med oder t2med_geraet). @return array<string,string> Modul-ID → Name */
    public static function module(Modules $modules): array {
        $out = [];
        foreach ($modules->all() as $id => $m) {
            foreach ($m['connections'] ?? [] as $c) {
                if (in_array($c['id'] ?? '', ['t2med', 't2med_geraet'], true)) { $out[(string)$id] = $modules->name((string)$id); break; }
            }
        }
        ksort($out);
        return $out;
    }

    /**
     * Gewählter Zugang eines Moduls aus dem Stand des root-Dienstes; „ohne“ nur mit Freigabe. Fehlt das Feld „gdt“ (gespeichert vor dieser
     * Fassung), gilt „weg“: gdt heißt NUR GDT, auch wenn daneben noch aufruf = true steht. Gleich gerechnet in verbindungen.py (zugang_von).
     */
    public static function von(array $stand, string $mid): array {
        $roh = is_array($stand[$mid] ?? null) ? $stand[$mid] : [];
        if ($roh === []) return in_array($mid, self::AUS, true) ? ['weg' => 'fhir', 'gdt' => false] + self::VORGABE : self::VORGABE;
        $z = array_replace(self::ALT, array_intersect_key($roh, self::ALT));
        if (!array_key_exists('gdt', $roh)) {
            $z['gdt'] = $z['weg'] === 'gdt';
            if ($z['gdt']) $z['aufruf'] = false;
        }
        $z['gdt'] = $z['gdt'] === true;
        $z['aufruf'] = $z['aufruf'] === true;
        $z['weg'] = self::weg($z['gdt'], $z['aufruf']);
        $z['freigabe'] = is_string($z['freigabe']) ? $z['freigabe'] : '';
        $z['ohne'] = $z['ohne'] === true && $z['freigabe'] !== '';
        return $z;
    }

    /** Früheres Feld „weg“ für Module mit älterer Fassung: gdt nur, wenn GDT der einzige Aufruf ist. */
    private static function weg(bool $gdt, bool $aufruf): string { return $gdt && !$aufruf ? 'gdt' : 'fhir'; }

    /**
     * Zustand eines Moduls in einem Satz, z. B. „Patient per Klick: FHIR und GDT-Gerät. Zurück: FHIR, sonst GDT.“
     * $nurHin = alle Einstiege sind reine Hinwege (nurHin()).
     * $klick = Modul hat Einstiege aus T2med ([[starters]]); ohne Einstiege (z. B. Dokumente) nur der Rückweg.
     */
    public static function zustand(array $z, bool $klick, bool $nurHin = false): string {
        $hin = array_filter([$z['aufruf'] ? 'FHIR' : '', $z['gdt'] ? 'GDT-Gerät' : '']);
        $zurueck = array_filter([$z['aufruf'] && $klick ? 'FHIR' : '', $z['ohne'] ? 'Device Flow' : '', $z['gdt'] ? 'GDT' : '']);
        $satz = !$klick ? '' : ($hin ? 'Patient per Klick: ' . implode(' und ', $hin) . '. ' : 'Kein Patient per Klick. ');
        if ($nurHin) return trim($satz) . ' Zurück in die Akte geht nichts.';
        return $satz . ($zurueck ? 'Zurück: ' . implode(', sonst ', $zurueck) . '.' : 'Zurück: kein Weg eingeschaltet.');
    }

    /**
     * Formular auswerten (Felder gdt_<id>, fhir_<id>, ohne_<id>, freigabe_<id>; drei unabhängige Haken). Prüft wie der
     * root-Dienst. Weder GDT noch FHIR = kein Aufruf aus T2med.
     */
    public static function ausFormular(array $post, array $module): array {
        $out = [];
        foreach (array_keys($module) as $mid) {
            $gdt = ($post['gdt_' . $mid] ?? '') === '1';
            $fhir = ($post['fhir_' . $mid] ?? '') === '1';
            $frei = trim((string)($post['freigabe_' . $mid] ?? ''));
            if ($frei !== '' && !self::datumGueltig($frei)) throw new Problem('Datum der Freigabe (' . $module[$mid] . ') bitte als Datum eintragen.', 422);
            $ohne = ($post['ohne_' . $mid] ?? '') === '1';
            if ($ohne && $frei === '') throw new Problem($module[$mid] . ': Bitte tragen Sie ein, wann T2med den Device Flow für dieses Modul freigegeben hat.', 422);
            $out[$mid] = ['weg' => self::weg($gdt, $fhir), 'gdt' => $gdt, 'aufruf' => $fhir, 'ohne' => $ohne, 'freigabe' => $frei];
        }
        return $out;
    }

    public static function datumGueltig(string $d): bool {
        if (!preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D', $d, $m)) return false;
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    /** Kürzel (zwei Zeichen) einer Aktion; unbekannte Aktionen bekommen ein festes aus der Prüfsumme. */
    public static function kuerzel(string $aktion): string {
        if (isset(self::KUERZEL[$aktion])) return self::KUERZEL[$aktion];
        $z = strtoupper(str_pad(base_convert((string)(crc32($aktion) % 1296), 10, 36), 2, '0', STR_PAD_LEFT));
        return in_array($z, self::KUERZEL, true) ? 'X' . $z[1] : $z;
    }

    /**
     * GDT-Geräte eines Moduls: eines je Einstieg aus T2med, sonst eines für das Modul (nur Rückweg, z. B. Dokumente).
     * @return list<array{aktion:string,name:string,modul:string}>
     */
    public static function geraete(Modules $modules, string $mid): array {
        $out = [];
        foreach ($modules->starters() as $s) if ($s['modul'] === $mid) $out[] = ['aktion' => $s['aktion'], 'name' => $s['label'], 'modul' => $mid];
        return $out ?: [['aktion' => $mid, 'name' => $modules->name($mid), 'modul' => $mid]];
    }

    /** Öffnet dieses Modul nur und schreibt nie zurück (alle Geräte in NUR_HIN)? */
    public static function nurHin(Modules $modules, string $mid): bool { return !array_diff(array_column(self::geraete($modules, $mid), 'aktion'), self::NUR_HIN); }

    /** Gerät zu einer Aktion (oder Modul-ID ohne Einstiege) suchen. */
    public static function geraet(Modules $modules, string $aktion): ?array {
        foreach (self::module($modules) as $mid => $_) foreach (self::geraete($modules, $mid) as $g) if ($g['aktion'] === $aktion) return $g;
        return null;
    }

    /**
     * Aktion des Geräts, an das ein Ergebnis geht: das Gerät des Auftrags; kennt das Modul keines zu dieser Aktion (Patient aus einem anderen Modul
     * übernommen, Aktion = Modul-ID), sein erstes Gerät ohne die reinen Hinwege (NUR_HIN).
     */
    public static function rueckAktion(Modules $modules, string $mid, string $aktion): string {
        $alle = array_column(self::geraete($modules, $mid), 'aktion');
        if (in_array($aktion, $alle, true)) return $aktion;
        return array_values(array_diff($alle, self::NUR_HIN))[0] ?? $alle[0];
    }

    /**
     * Dateinamen und Kennungen eines Geräts nach dem GDT-Schema Empfänger + Absender: T2med schreibt <PHxx>T2MD.gdt (Auftrag, in T2med
     * „Exportdatei“), Praxisherz schreibt T2MD<PHxx>.gdt (Ergebnis, in T2med „Importdatei“). Am Auftrag von T2med 16.12.2026 geprüft.
     */
    public static function kennungen(string $aktion): array {
        $k = 'PH' . self::kuerzel($aktion);
        return ['kuerzel' => $k, 'gdt_id' => 'PRAXHZ' . self::kuerzel($aktion), 'auftrag' => $k . 'T2MD.gdt', 'ergebnis' => 'T2MD' . $k . '.gdt'];
    }

    /**
     * Gerätedatei zum Import in T2med (Geräteverwaltung → Importieren), im Aufbau der Exporte von T2med („GDTGeraet_…_Konfiguration.json“).
     * Betriebsmodus „Programm läuft eigenständig“: T2med startet nichts, der Praxisherz-Agent liest den Auftrag aus dem Ordner.
     */
    public static function geraetDatei(array $g): array {
        $k = self::kennungen($g['aktion']);
        $name = mb_substr('Praxisherz ' . $g['name'], 0, 60);
        return ['geraet' => [
            'konfiguration' => [
                'name' => $name,
                'serviceId' => 0,
                'eintragFachinformationstyp' => self::INFOTYP[$g['modul']] ?? self::INFOTYP_VORGABE,
                'gdtKonfiguration' => [
                    'gdtId' => $k['gdt_id'], 'gdtAbsender' => self::T2MED_ID, 'gdtKuerzel' => $k['kuerzel'],
                    'geraetVerfahren' => $g['modul'] === 'sono' ? 'SONO00' : 'ALLG00', 'testIdent' => null,
                    'zeichensatz' => '3',                // ISO 8859-1 / CP-1252 (in T2med „CP-1252“)
                    'betriebsmodus' => 1,                // Programm läuft eigenständig
                    'anzeigeZeitpunkt' => 1, 'einzelverarbeitung' => false,
                    'abweichendeImportdatei' => $k['ergebnis'], 'abweichendeExportdatei' => $k['auftrag'],
                    'langzeitmessung' => false, 'serienmessung' => false,
                    'annahmeOhneMessauftrag' => true,    // Ergebnisse auch ohne vorherigen Auftrag (z. B. Fragebogen, Dokumente)
                    'dezimalzeichen' => 1,               // Komma
                    'satzart' => 1,                      // Neue Untersuchung anfordern [SA 6302]
                    'automatischeZuordnung' => 1,        // keine automatische Zuordnung
                ],
                'dokumenteUebernehmen' => true, 'kurzeintragGewuenscht' => true, 'koerpermassStrukturiertUebernehmen' => false,
                'kostentraegerIKUebertragen' => false, 'sswUebertragen' => false, 
                'telefonUebertragen' => true, 'emailUebertragen' => true,   // bei jedem Gerät (Wunsch des Nutzers 23.12.2026): kommen ins Verzeichnis
                'zeitpunktUebernehmen' => true, 'messauftragGruppenweitSuchen' => false, 'inhaltsbeschreibungUebernehmen' => true,
                'anzahlDerZeilen' => self::ZEILEN[$g['modul']] ?? self::ZEILEN_VORGABE, 'messergebnisPraesentationTyp' => 1, 'freieKategorieAuswertung' => 1, 'nachtraeglicheBefundung' => 1,
                'verwendeteMessergebnisFelder' => [2],   // Befund (6220)
                // T2med erlaubt je Arbeitsplatz nur ein Gerät je Gerätegruppe („An dieser Station ist bereits ein Gerät für die Gerätegruppe … eingerichtet“,
                // Meldung des Nutzers 16.12.2026): jedes Gerät bekommt deshalb eine eigene Gruppe. T2med nimmt höchstens 16 Zeichen
                // („'gruppe': size must be between 0 and 16“), deshalb mit dem Kürzel statt dem Namen („Praxisherz PHKA“).
                'gruppe' => 'Praxisherz ' . $k['kuerzel'],
            ],
            'stationZuordnung' => [
                'importverzeichnis' => self::ORDNER, 'exportverzeichnis' => self::ORDNER, 'programm' => null, 'parameter' => '',
                'wiederaufrufProgramm' => null, 'wiederaufrufParameter' => null, 'verwendungszweck' => 1, 'separatKonfiguriert' => false,
                'einleseverzoegerung' => null, 'messgeraetVerbergen' => false, 'netzwerkpfad' => false,
            ],
        ]];
    }

    /** Ordner der GDT-Dateien am Arbeitsplatz je System (gleich GDTOrdner() im Agent). */
    public const ORDNER_MAC = '/Users/Shared/Praxisherz/GDT';

    /**
     * Ergebnis eines Moduls (Auftrag aus PraxisherzGdt::senden) als Auftrag „gdt2“ für den Agent: Datei T2MD<PHxx>.gdt (Satzart 6310,
     * Zeichensatz CP-1252, Base64) und das PDF daneben, im Satz als Anhang (6302–6305) mit dem Pfad am Arbeitsplatz.
     */
    public static function ergebnisAuftrag(array $j, string $aktion, string $modul, string $system = 'windows'): array {
        $k = self::kennungen($aktion);
        $p = is_array($j['patient'] ?? null) ? $j['patient'] : [];
        $nr = ltrim((string)($p['nummer'] ?? ''), '0');
        if (!preg_match('/^[1-9][0-9]{0,11}$/D', $nr)) throw new Problem('GDT-Ergebnis ohne gültige Patientennummer.', 422);
        $pdf = is_string($j['pdf'] ?? null) && $j['pdf'] !== '' ? base64_decode($j['pdf'], true) : '';
        if ($pdf === false || ($pdf !== '' && !str_starts_with($pdf, '%PDF-'))) throw new Problem('GDT-Ergebnis mit ungültigem PDF.', 422);
        $zeit = is_int($j['zeit'] ?? null) ? $j['zeit'] : time();
        $f = [['3000', $nr], ['3101', (string)($p['nachname'] ?? '')]];
        if ((string)($p['vorname'] ?? '') !== '') $f[] = ['3102', (string)$p['vorname']];
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string)($p['geburtsdatum'] ?? ''), $m)) $f[] = ['3103', $m[3] . $m[2] . $m[1]];
        $g = ['male' => '1', 'female' => '2'][(string)($p['geschlecht'] ?? '')] ?? '';
        if ($g !== '') $f[] = ['3110', $g];
        $f[] = ['8402', $modul === 'sono' ? 'SONO00' : 'ALLG00'];
        $f[] = ['6200', date('dmY', $zeit)];
        $f[] = ['6201', date('His', $zeit)];
        $titel = trim((string)($j['titel'] ?? ''));
        if ($titel !== '') $f[] = ['6227', $titel];               // Kommentar: Titel des Ergebnisses
        foreach (self::zeilen((string)($j['text'] ?? '')) as $z) $f[] = ['6220', $z];
        $anhang = null;
        if ($pdf !== '') {
            $name = $k['kuerzel'] . '_' . date('Ymd_His', $zeit) . '_' . substr(hash('sha256', $pdf), 0, 8) . '.pdf';
            $pfad = $system === 'macos' ? self::ORDNER_MAC . '/' . $name : self::ORDNER . '\\' . $name;
            array_push($f, ['6302', '000001'], ['6303', 'PDF'], ['6304', $titel !== '' ? $titel : 'Praxisherz'], ['6305', $pfad]);
            $anhang = ['datei' => $name, 'daten' => base64_encode($pdf)];
        }
        return ['datei' => $k['ergebnis'], 'inhalt' => base64_encode(self::satz('6310', $k['gdt_id'], $f)), 'anhang' => $anhang];
    }

    /** Befundtext in GDT-Zeilen: je Zeile höchstens 200 Zeichen, höchstens 500 Zeilen. @return list<string> */
    public static function zeilen(string $text): array {
        $out = [];
        foreach (preg_split('/\r\n|\n|\r/', trim($text)) ?: [] as $z) {
            $z = rtrim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $z));
            do { $out[] = mb_substr($z, 0, 200); $z = mb_substr($z, 200); } while ($z !== '');
        }
        return array_slice($text === '' ? [] : $out, 0, 500);
    }

    /** GDT-Satz (Version 02.10, Zeichensatz 3 = CP-1252): Zeile = Länge (3 Ziffern, ganze Zeile mit CRLF) + Feldkennung + Wert. */
    public static function satz(string $satzart, string $absender, array $felder): string {
        $zeile = static function (string $feld, string $wert): string {
            $wert = (string)mb_convert_encoding($wert, 'Windows-1252', 'UTF-8');
            $wert = substr($wert, 0, 990);
            return sprintf('%03d', strlen($wert) + 9) . $feld . $wert . "\r\n";
        };
        $rest = $zeile('8315', self::T2MED_ID) . $zeile('8316', $absender) . $zeile('9206', '3') . $zeile('9218', '02.10');
        foreach ($felder as [$f, $w]) $rest .= $zeile($f, $w);
        $kopf = $zeile('8000', $satzart);
        $gesamt = strlen($kopf) + strlen($zeile('8100', '00000')) + strlen($rest);
        return $kopf . $zeile('8100', sprintf('%05d', $gesamt)) . $rest;
    }

    public static function dateiname(array $g): string {
        return 'GDTGeraet_Praxisherz_' . preg_replace('/[^A-Za-z0-9]+/', '_', self::ascii($g['name'])) . '_Konfiguration.json';
    }

    private static function ascii(string $s): string {
        return strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss']);
    }
}
