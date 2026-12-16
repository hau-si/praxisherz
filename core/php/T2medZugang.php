<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Zugang je Modul zu T2med (Einrichtung → T2med → Zugang je Modul).
 *
 * Je Modul genau ein Weg, hin und zurück: FHIR (Aufruf aus der Akte und/oder ohne Aufruf) oder GDT (Dateien über den Agent).
 * „Ohne Aufruf“ gilt nur mit eingetragener Freigabe durch T2med für genau dieses Modul (Vorgabe von T2med, 15.12.2026).
 * Gespeichert und an die Module verteilt wird im root-Dienst (verbindungen.py, Aktion „t2med-zugang“); hier stehen Anzeige,
 * Formular-Auswertung und die Gerätedateien für den GDT-Import in T2med.
 */
final class T2medZugang {
    public const VORGABE = ['weg' => 'fhir', 'aufruf' => true, 'ohne' => false, 'freigabe' => ''];

    /** Kürzel der GDT-Geräte je Aktion (zwei Zeichen; mit „PH“ davor = Kürzel für die Austauschdateien, vier Zeichen). */
    public const KUERZEL = ['kasse' => 'KA', 'signatur' => 'SG', 'fragebogen' => 'FB', 'fragebogen-scores' => 'FS', 'sono' => 'SO', 'sono-archiv' => 'SA',
        'sono-schnell-1' => 'S1', 'sono-schnell-2' => 'S2', 'sono-schnell-3' => 'S3', 'telefon' => 'TF', 'telefon-sms' => 'TS', 'dokumente' => 'DK'];

    /** Informationstyp in T2med (Feld eintragFachinformationstyp): 2 = Befund, 145 = Sonographie (aus Exporten von T2med abgelesen). */
    public const INFOTYP = ['sono' => 145];
    public const INFOTYP_VORGABE = 2;

    /** Module, die Telefon und E-Mail aus T2med brauchen (SMS, E-Mail, Platzhalter im Dokument); alle anderen bekommen sie nicht. */
    public const KONTAKT = ['kasse', 'signatur', 'fragebogen', 'telefon'];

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

    /** Gewählter Zugang eines Moduls aus dem Stand des root-Dienstes; „ohne“ nur bei FHIR und mit Freigabe. */
    public static function von(array $stand, string $mid): array {
        $z = array_replace(self::VORGABE, is_array($stand[$mid] ?? null) ? array_intersect_key($stand[$mid], self::VORGABE) : []);
        $z['weg'] = $z['weg'] === 'gdt' ? 'gdt' : 'fhir';
        $z['freigabe'] = is_string($z['freigabe']) ? $z['freigabe'] : '';
        $z['aufruf'] = $z['weg'] === 'fhir' && $z['aufruf'] === true;
        $z['ohne'] = $z['weg'] === 'fhir' && $z['ohne'] === true && $z['freigabe'] !== '';
        return $z;
    }

    /** Formular auswerten (Felder weg_<id>, aufruf_<id>, ohne_<id>, freigabe_<id>). Prüft wie der root-Dienst. */
    public static function ausFormular(array $post, array $module): array {
        $out = [];
        foreach (array_keys($module) as $mid) {
            $weg = (string)($post['weg_' . $mid] ?? 'fhir');
            if (!in_array($weg, ['fhir', 'gdt'], true)) throw new Problem('Weg ist FHIR oder GDT.', 422);
            $frei = trim((string)($post['freigabe_' . $mid] ?? ''));
            if ($frei !== '' && !self::datumGueltig($frei)) throw new Problem('Datum der Freigabe (' . $module[$mid] . ') bitte als Datum eintragen.', 422);
            $ohne = ($post['ohne_' . $mid] ?? '') === '1';
            if ($ohne && $weg === 'fhir' && $frei === '') throw new Problem('„Ohne Aufruf“ (' . $module[$mid] . ') erst mit dem Datum der Freigabe durch T2med.', 422);
            $out[$mid] = ['weg' => $weg, 'aufruf' => ($post['aufruf_' . $mid] ?? '') === '1', 'ohne' => $ohne && $weg === 'fhir', 'freigabe' => $frei];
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

    /** Gerät zu einer Aktion (oder Modul-ID ohne Einstiege) suchen. */
    public static function geraet(Modules $modules, string $aktion): ?array {
        foreach (self::module($modules) as $mid => $_) foreach (self::geraete($modules, $mid) as $g) if ($g['aktion'] === $aktion) return $g;
        return null;
    }

    /** Dateinamen und Kennungen eines Geräts: T2med schreibt T2MD<PHxx>.gdt (Auftrag), Praxisherz schreibt <PHxx>T2MD.gdt (Ergebnis). */
    public static function kennungen(string $aktion): array {
        $k = 'PH' . self::kuerzel($aktion);
        return ['kuerzel' => $k, 'gdt_id' => 'PRAXHZ' . self::kuerzel($aktion), 'auftrag' => 'T2MD' . $k . '.gdt', 'ergebnis' => $k . 'T2MD.gdt'];
    }

    /**
     * Gerätedatei zum Import in T2med (Geräteverwaltung → Importieren), im Aufbau der Exporte von T2med („GDTGeraet_…_Konfiguration.json“).
     * Betriebsmodus „Programm läuft eigenständig“: T2med startet nichts, der Praxisherz-Agent liest den Auftrag aus dem Ordner.
     */
    public static function geraetDatei(array $g): array {
        $k = self::kennungen($g['aktion']);
        $kontakt = in_array($g['modul'], self::KONTAKT, true);
        return ['geraet' => [
            'konfiguration' => [
                'name' => mb_substr('Praxisherz ' . $g['name'], 0, 60),
                'serviceId' => 0,
                'eintragFachinformationstyp' => self::INFOTYP[$g['modul']] ?? self::INFOTYP_VORGABE,
                'gdtKonfiguration' => [
                    'gdtId' => $k['gdt_id'], 'gdtAbsender' => self::T2MED_ID, 'gdtKuerzel' => $k['kuerzel'],
                    'geraetVerfahren' => $g['modul'] === 'sono' ? 'SONO00' : 'ALLG00', 'testIdent' => null,
                    'zeichensatz' => '3',                // ISO 8859-1 / CP-1252 (in T2med „CP-1252“)
                    'betriebsmodus' => 1,                // Programm läuft eigenständig
                    'anzeigeZeitpunkt' => 1, 'einzelverarbeitung' => false,
                    'abweichendeImportdatei' => $k['auftrag'], 'abweichendeExportdatei' => $k['ergebnis'],
                    'langzeitmessung' => false, 'serienmessung' => false,
                    'annahmeOhneMessauftrag' => true,    // Ergebnisse auch ohne vorherigen Auftrag (z. B. Fragebogen, Dokumente)
                    'dezimalzeichen' => 1,               // Komma
                    'satzart' => 1,                      // Neue Untersuchung anfordern [SA 6302]
                    'automatischeZuordnung' => 1,        // keine automatische Zuordnung
                ],
                'dokumenteUebernehmen' => true, 'kurzeintragGewuenscht' => true, 'koerpermassStrukturiertUebernehmen' => false,
                'kostentraegerIKUebertragen' => false, 'sswUebertragen' => false, 'telefonUebertragen' => $kontakt, 'emailUebertragen' => $kontakt,
                'zeitpunktUebernehmen' => true, 'messauftragGruppenweitSuchen' => false, 'inhaltsbeschreibungUebernehmen' => true,
                'anzahlDerZeilen' => 5, 'messergebnisPraesentationTyp' => 1, 'freieKategorieAuswertung' => 1, 'nachtraeglicheBefundung' => 1,
                'verwendeteMessergebnisFelder' => [2],   // Befund (6220)
                'gruppe' => 'Praxisherz',
            ],
            'stationZuordnung' => [
                'importverzeichnis' => self::ORDNER, 'exportverzeichnis' => self::ORDNER, 'programm' => null, 'parameter' => '',
                'wiederaufrufProgramm' => null, 'wiederaufrufParameter' => null, 'verwendungszweck' => 1, 'separatKonfiguriert' => false,
                'einleseverzoegerung' => null, 'messgeraetVerbergen' => false, 'netzwerkpfad' => false,
            ],
        ]];
    }

    public static function dateiname(array $g): string {
        return 'GDTGeraet_Praxisherz_' . preg_replace('/[^A-Za-z0-9]+/', '_', self::ascii($g['name'])) . '_Konfiguration.json';
    }

    private static function ascii(string $s): string {
        return strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss']);
    }
}
