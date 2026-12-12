<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Standardwerte des Befunds und ihre Zuordnung zu den Messwerten der Geräte.
 *
 * Das Gerät schickt Messungen mit eigener Kennung und Bezeichnung (lib/sonosr.py, Tabelle „messwerte“). Das Geräteprofil sagt, welche
 * davon welcher Standardwert ist und mit welchem Faktor umgerechnet wird (z. B. cm → mm). Profile lassen sich als Datei weitergeben
 * (Format „praxisherz-sono-profil“, docs/MODUL-SCHNITTSTELLE.md). Die Schlüssel der Standardwerte nur ergänzen, nie umbenennen,
 * sonst passen gespeicherte Befunde und getauschte Profile nicht mehr.
 */
final class Messwerte {
    public const FORMAT = 'praxisherz-sono-profil';
    public const MAX_ZUORDNUNG = 500;

    /** Schlüssel → [Bezeichnung, Einheit] */
    public const STANDARD = [
        // Echokardiographie
        'lvedd' => ['LVEDD', 'mm'], 'lvesd' => ['LVESD', 'mm'], 'ivsd' => ['Septum (IVSd)', 'mm'], 'lvpwd' => ['Hinterwand (LVPWd)', 'mm'], 'ef' => ['EF', '%'], 'fs' => ['FS', '%'],
        'la' => ['Linker Vorhof', 'mm'], 'lavi' => ['LA-Volumenindex', 'ml/m²'], 'ao_wurzel' => ['Aortenwurzel', 'mm'], 'ao_asc' => ['Aorta ascendens', 'mm'], 'rvedd' => ['RV basal', 'mm'],
        'tapse' => ['TAPSE', 'mm'], 'e_a' => ['E/A', ''], 'e_e' => ['E/e\'', ''], 'spap' => ['sPAP', 'mmHg'], 'av_vmax' => ['Aortenklappe Vmax', 'm/s'], 'av_pmean' => ['Aortenklappe Pmean', 'mmHg'],
        'av_koef' => ['Aortenklappe KÖF', 'cm²'], 'vci' => ['V. cava inferior', 'mm'],
        // Abdomen
        'leber_mcl' => ['Leber (MCL)', 'mm'], 'pfortader' => ['Pfortader', 'mm'], 'dhc' => ['DHC', 'mm'], 'gb_wand' => ['Gallenblasenwand', 'mm'], 'milz_l' => ['Milz Länge', 'mm'],
        'milz_d' => ['Milz Dicke', 'mm'], 'aorta_d' => ['Aorta abdominalis', 'mm'],
        // Nieren und Urogenital
        'niere_re_l' => ['Niere rechts Länge', 'mm'], 'niere_li_l' => ['Niere links Länge', 'mm'], 'parenchym_re' => ['Parenchym rechts', 'mm'], 'parenchym_li' => ['Parenchym links', 'mm'],
        'blase_vol' => ['Blasenvolumen', 'ml'], 'restharn' => ['Restharn', 'ml'], 'prostata_vol' => ['Prostatavolumen', 'ml'],
        // Carotiden
        'imt_re' => ['IMT rechts', 'mm'], 'imt_li' => ['IMT links', 'mm'], 'acc_re_vmax' => ['ACC rechts Vmax', 'cm/s'], 'acc_li_vmax' => ['ACC links Vmax', 'cm/s'],
        'aci_re_vmax' => ['ACI rechts Vmax', 'cm/s'], 'aci_li_vmax' => ['ACI links Vmax', 'cm/s'], 'aci_re_edv' => ['ACI rechts EDV', 'cm/s'], 'aci_li_edv' => ['ACI links EDV', 'cm/s'],
        'stenose_re' => ['Stenosegrad rechts', '%'], 'stenose_li' => ['Stenosegrad links', '%'],
        // Beinvenen
        'vsm_re' => ['V. saphena magna rechts', 'mm'], 'vsm_li' => ['V. saphena magna links', 'mm'],
        // Schilddrüse
        'sd_re_vol' => ['Schilddrüse rechts Volumen', 'ml'], 'sd_li_vol' => ['Schilddrüse links Volumen', 'ml'], 'sd_vol' => ['Schilddrüse Gesamtvolumen', 'ml'], 'sd_isthmus' => ['Isthmus', 'mm'],
        // Thorax
        'erguss_re' => ['Pleuraerguss rechts Tiefe', 'mm'], 'erguss_li' => ['Pleuraerguss links Tiefe', 'mm'], 'erguss_re_vol' => ['Pleuraerguss rechts geschätzt', 'ml'], 'erguss_li_vol' => ['Pleuraerguss links geschätzt', 'ml'],
    ];

    /** Vorschläge für die Zuordnung: Muster in der Bezeichnung des Geräts → Standardwert. Nur Vorschlag; es gilt, was im Profil gespeichert ist. */
    private const VORSCHLAG = [
        '/\b(lvidd|lvedd|lv ?internal.*diast)/i' => 'lvedd', '/\b(lvids|lvesd|lv ?internal.*syst)/i' => 'lvesd', '/\bivsd\b|septum.*diast/i' => 'ivsd', '/\b(lvpwd|pwd)\b|posterior wall.*diast/i' => 'lvpwd',
        '/^(lv )?ef\b|ejection fraction/i' => 'ef', '/^fs\b|fractional shortening/i' => 'fs', '/\btapse\b/i' => 'tapse', '/\be\/a\b/i' => 'e_a', '/\be\/e/i' => 'e_e',
        '/\b(spap|rvsp)\b/i' => 'spap', '/\bla (diam|dimension)|left atri.*diam/i' => 'la', '/aortic root|ao root/i' => 'ao_wurzel', '/\bivc\b|vena cava/i' => 'vci',
        '/restharn|residual|pvr/i' => 'restharn', '/prostat.*vol/i' => 'prostata_vol', '/bladder vol|blasenvol/i' => 'blase_vol',
    ];
    /**
     * Genormte Kennungen der Echokardiographie (DICOM-Messbericht, Schema „LN“ = LOINC bzw. „SCT“/„SRT“ = SNOMED), die Geräte aller Hersteller
     * verwenden können: werden ohne Zuordnung übernommen, die Einheit wird aus dem Messbericht umgerechnet. Eine Zeile im Geräteprofil geht vor.
     * Nur eindeutige Kennungen; allgemeine (z. B. „Vmax“ ohne Klappe) brauchen weiter das Profil.
     */
    public const GENORMT = [
        'LN' => ['29436-3' => 'lvedd', '29438-9' => 'lvesd', '18154-5' => 'ivsd', '18152-9' => 'lvpwd', '18043-0' => 'ef', '18051-3' => 'fs', '29469-4' => 'la', '18015-8' => 'ao_wurzel',
            '18012-5' => 'ao_asc', '20304-2' => 'rvedd', '77903-3' => 'tapse', '18038-0' => 'e_a', '59104-0' => 'e_a', '59111-5' => 'e_e', '18006-7' => 'vci'],
        'SCT' => ['399140004' => 'e_e', '399023006' => 'spap'],
    ];
    private const UMRECHNUNG = ['cm>mm' => 10.0, 'mm>cm' => 0.1, 'm>mm' => 1000.0, 'm/s>cm/s' => 100.0, 'cm/s>m/s' => 0.01, 'l>ml' => 1000.0, 'cm3>ml' => 1.0, 'ml>ml' => 1.0];

    public static function einheit(string $ziel): string { return self::STANDARD[$ziel][1] ?? ''; }
    public static function name(string $ziel): string { return self::STANDARD[$ziel][0] ?? $ziel; }

    /** Zahl für den Befund: deutsches Komma, höchstens eine Nachkommastelle (unter 10 zwei). */
    public static function zahl(float $w): string {
        $stellen = abs($w) >= 100 ? 0 : (abs($w) >= 10 ? 1 : 2);
        $t = number_format($w, $stellen, ',', '');
        return str_contains($t, ',') ? rtrim(rtrim($t, '0'), ',') : $t;
    }

    /** Eingabe der Praxis in einem Wertefeld: Zahl mit Komma oder Punkt, auch „<5“ oder „1,2“; sonst leer. */
    public static function eingabe(string $w): string {
        $w = trim(str_replace('.', ',', $w));
        return preg_match('/^[<>]?\s?\d{1,5}(,\d{1,2})?$/D', $w) ? $w : '';
    }

    private static function sauber(mixed $w, int $laenge): string { return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_scalar($w) ? (string)$w : '')), 0, $laenge); }

    /** Prüft ein Profil (aus der Datenbank, dem Formular oder einer Datei). @return array{profil:array,verworfen:int} */
    public static function profilPruefen(array $p): array {
        $aus = ['name' => self::sauber($p['name'] ?? '', 60), 'hersteller' => self::sauber($p['hersteller'] ?? '', 60), 'zuordnung' => []];
        $verworfen = 0;
        $gesehen = [];
        foreach (is_array($p['zuordnung'] ?? null) ? $p['zuordnung'] : [] as $z) {
            if (!is_array($z)) { $verworfen++; continue; }
            $e = ['schema' => self::sauber($z['schema'] ?? '', 20), 'code' => self::sauber($z['code'] ?? '', 64), 'bedeutung' => self::sauber($z['bedeutung'] ?? '', 120),
                'pfad' => self::sauber($z['pfad'] ?? '', 300), 'ziel' => (string)($z['ziel'] ?? ''), 'faktor' => (float)(is_numeric($z['faktor'] ?? null) ? $z['faktor'] : 1)];
            $kennung = self::kennung($e);
            if (!isset(self::STANDARD[$e['ziel']]) || ($e['code'] === '' && $e['bedeutung'] === '') || $e['faktor'] <= 0 || $e['faktor'] > 100000 || isset($gesehen[$kennung]) || count($aus['zuordnung']) >= self::MAX_ZUORDNUNG) { $verworfen++; continue; }
            $gesehen[$kennung] = true;
            $aus['zuordnung'][] = $e;
        }
        return ['profil' => $aus, 'verworfen' => $verworfen];
    }

    /** Kennung eines Messwerts des Geräts (gleich für Messwert und Profilzeile). */
    public static function kennung(array $m): string { return ($m['schema'] ?? '') . '|' . ($m['code'] ?? '') . '|' . mb_strtolower((string)($m['bedeutung'] ?? '')) . '|' . ($m['pfad'] ?? ''); }

    private static function passt(array $z, array $m): bool {
        if ($z['code'] !== '') { if ($z['code'] !== $m['code'] || $z['schema'] !== $m['schema']) return false; }
        elseif (mb_strtolower($z['bedeutung']) !== mb_strtolower((string)$m['bedeutung'])) return false;
        return $z['pfad'] === '' || $z['pfad'] === $m['pfad'];
    }

    /** Zeile des Profils zu einem Messwert; eine Zeile mit genauem Pfad geht vor. */
    public static function zeile(array $profil, array $m): ?array {
        $ohne = null;
        foreach ($profil['zuordnung'] as $z) {
            if (!self::passt($z, $m)) continue;
            if ($z['pfad'] !== '') return $z;
            $ohne ??= $z;
        }
        return $ohne;
    }

    /** Genormter Messwert (siehe GENORMT): ['ziel' => …, 'faktor' => …] oder null. */
    public static function genormt(array $m): ?array {
        $schema = strtoupper((string)($m['schema'] ?? ''));
        if ($schema === 'SRT' || $schema === 'SNM3') $schema = 'SCT';
        $ziel = self::GENORMT[$schema][(string)($m['code'] ?? '')] ?? null;
        return $ziel === null ? null : ['ziel' => $ziel, 'faktor' => self::faktor((string)($m['einheit'] ?? ''), $ziel)];
    }

    /** Messwerte einer Untersuchung, wie das Gerät sie geschickt hat (in Reihenfolge des Empfangs). */
    public static function roh(int $studie): array {
        $s = Speicher::pdo()->prepare('SELECT code, schema, bedeutung, wert, einheit, pfad FROM messwerte WHERE studie = ? ORDER BY id');
        $s->execute([$studie]);
        return $s->fetchAll();
    }

    /** Standardwerte einer Untersuchung nach dem Profil des Geräts: Schlüssel → Text der Zahl. Mehrere Messungen desselben Werts: die letzte gilt. */
    public static function fuerStudie(int $studie, array $profil): array {
        $aus = [];
        foreach (self::roh($studie) as $m) {
            $z = self::zeile($profil, $m) ?? self::genormt($m);
            if ($z) $aus[$z['ziel']] = self::zahl((float)$m['wert'] * $z['faktor']);
        }
        return $aus;
    }

    /** Vorschlag für einen noch nicht zugeordneten Messwert: ['ziel' => …, 'faktor' => …] oder null. */
    public static function vorschlag(array $m): ?array {
        foreach (self::VORSCHLAG as $muster => $ziel) {
            if (!preg_match($muster, (string)$m['bedeutung'])) continue;
            return ['ziel' => $ziel, 'faktor' => self::faktor((string)$m['einheit'], $ziel)];
        }
        return null;
    }

    /** Umrechnung von der Einheit des Geräts in die Einheit des Standardwerts (1, wenn unbekannt oder gleich). */
    public static function faktor(string $von, string $ziel): float {
        $norm = static fn(string $e): string => str_replace(['cm³', 'ml/m2'], ['cm3', 'ml/m²'], mb_strtolower(trim($e)));
        return self::UMRECHNUNG[$norm($von) . '>' . $norm(self::einheit($ziel))] ?? 1.0;
    }

    /**
     * Für die Zuordnungsseite: verschiedene Messwerte, die dieses Gerät zuletzt geschickt hat, mit Beispielwert, gespeicherter Zeile bzw. Vorschlag.
     * „genormt“ = wird auch ohne gespeicherte Zeile übernommen.
     * @return list<array{kennung:string,schema:string,code:string,bedeutung:string,pfad:string,einheit:string,beispiel:string,ziel:string,faktor:float,vorschlag:bool,genormt:bool}>
     */
    public static function empfangen(array $geraet): array {
        $s = Speicher::pdo()->prepare('SELECT m.code, m.schema, m.bedeutung, m.wert, m.einheit, m.pfad FROM messwerte m JOIN studien s ON s.id = m.studie WHERE s.geraet = ? ORDER BY m.id DESC LIMIT 3000');
        $s->execute([$geraet['id']]);
        $aus = [];
        foreach ($s->fetchAll() as $m) {
            $k = self::kennung($m);
            if (isset($aus[$k]) || count($aus) >= 300) continue;
            $z = self::zeile($geraet['profil'], $m);
            $n = $z ? null : self::genormt($m);
            $v = $z || $n ? null : self::vorschlag($m);
            $aus[$k] = ['kennung' => $k, 'schema' => $m['schema'], 'code' => $m['code'], 'bedeutung' => $m['bedeutung'], 'pfad' => $m['pfad'], 'einheit' => $m['einheit'], 'beispiel' => self::zahl((float)$m['wert']),
                'ziel' => $z['ziel'] ?? ($n['ziel'] ?? ($v['ziel'] ?? '')), 'faktor' => (float)($z['faktor'] ?? ($n['faktor'] ?? ($v['faktor'] ?? 1.0))), 'vorschlag' => $v !== null, 'genormt' => $n !== null];
        }
        return array_values($aus);
    }

    /** Zuordnung aus dem Formular speichern: je Zeile schema, code, bedeutung, pfad, ziel ('' = nicht übernehmen), faktor. Zeilen des Profils, die nicht im Formular stehen, bleiben. */
    public static function zuordnungSpeichern(int $geraet, array $zeilen): int {
        $g = Geraete::eins($geraet);
        if (!$g) throw new \InvalidArgumentException('Gerät nicht gefunden.');
        $alt = [];
        foreach ($g['profil']['zuordnung'] as $z) $alt[self::kennung($z)] = $z;
        foreach ($zeilen as $z) {
            if (!is_array($z)) continue;
            $k = self::kennung(['schema' => self::sauber($z['schema'] ?? '', 20), 'code' => self::sauber($z['code'] ?? '', 64), 'bedeutung' => self::sauber($z['bedeutung'] ?? '', 120), 'pfad' => self::sauber($z['pfad'] ?? '', 300)]);
            unset($alt[$k]);
            if ((string)($z['ziel'] ?? '') === '') continue;
            $z['faktor'] = str_replace(',', '.', (string)($z['faktor'] ?? '1'));
            $alt[$k] = $z;
        }
        $neu = self::profilPruefen(['name' => $g['profil']['name'], 'hersteller' => $g['profil']['hersteller'], 'zuordnung' => array_values($alt)])['profil'];
        self::profilSetzen($geraet, $neu);
        return count($neu['zuordnung']);
    }

    public static function profilSetzen(int $geraet, array $profil): void {
        Speicher::pdo()->prepare('UPDATE geraete SET profil = ? WHERE id = ?')->execute([(string)json_encode($profil, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $geraet]);
    }

    /** Profil eines Geräts als Datei zum Weitergeben (ohne Namen der Praxis, ohne Patientendaten). */
    public static function export(array $geraet): string {
        $p = $geraet['profil'];
        return (string)json_encode(['format' => self::FORMAT, 'version' => 1, 'name' => $p['name'] !== '' ? $p['name'] : $geraet['name'], 'hersteller' => $p['hersteller'], 'zuordnung' => $p['zuordnung']],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    }

    /** Profil aus einer Datei übernehmen (ersetzt die Zuordnung des Geräts). @return array{zeilen:int,verworfen:int} */
    public static function import(int $geraet, string $json): array {
        if (!Geraete::eins($geraet)) throw new \InvalidArgumentException('Gerät nicht gefunden.');
        $d = strlen($json) <= 512 * 1024 ? json_decode($json, true) : null;
        if (!is_array($d) || ($d['format'] ?? '') !== self::FORMAT) throw new \InvalidArgumentException('Das ist keine Profildatei von Praxisherz (Format „' . self::FORMAT . '“).');
        if ((int)($d['version'] ?? 0) !== 1) throw new \InvalidArgumentException('Diese Profildatei stammt aus einer neueren Fassung und kann nicht gelesen werden.');
        $p = self::profilPruefen($d);
        if (!$p['profil']['zuordnung']) throw new \InvalidArgumentException('Die Profildatei enthält keine verwendbare Zuordnung.');
        self::profilSetzen($geraet, $p['profil']);
        return ['zeilen' => count($p['profil']['zuordnung']), 'verworfen' => $p['verworfen']];
    }
}
