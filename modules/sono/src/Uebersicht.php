<?php
declare(strict_types=1);

namespace PraxisherzSono;

/**
 * Teil des Moduls an der Übersicht des Patienten (Praxis → Verzeichnis, PraxisherzKarte „uebersicht“): Untersuchungen mit Art, Datum, Stand und wer – nie
 * etwas aus dem Befund. Gesucht wird über Patientennummer und Geburtsdatum (beide mit Index), ob es passt, entscheidet PraxisherzKarte::passt.
 */
final class Uebersicht {
    /** Untersuchungen genau dieses Patienten, neueste zuerst (ohne abgebrochene). @return list<array> */
    public static function studien(array $patient, bool $nurOffen = false): array {
        $s = Speicher::pdo()->prepare("SELECT id, art, quelle, nummer, name, vorname, nachname, geburtsdatum, kontext, akte_weg, status, erstellt, erstellt_von, befund_von, uebertragen_von, fehler FROM studien
            WHERE (ltrim(nummer, '0') = ? OR geburtsdatum = ?) AND status " . ($nurOffen ? "IN ('warteliste', 'bilder', 'befund')" : "!= 'abgebrochen'") . ' ORDER BY erstellt DESC, id DESC LIMIT 500');
        $s->execute([$patient['nummer'] ?: '-', $patient['geburtsdatum'] ?: '-']);
        return array_values(array_filter($s->fetchAll(), static function (array $s) use ($patient): bool {
            $ganz = (string)$s['nachname'] === '';
            return \PraxisherzKarte::passt($patient, ['nummer' => (string)$s['nummer'], 'vorname' => $ganz ? '' : (string)$s['vorname'], 'nachname' => $ganz ? (string)$s['name'] : (string)$s['nachname'], 'geburtsdatum' => (string)$s['geburtsdatum']]);
        }));
    }

    /** „Sono Abdomen“, „Echokardiographie“; ohne Untersuchungsart nur „Sono“. */
    public static function titel(string $art): string {
        $a = Bausteine::ARTEN[$art] ?? '';
        return $art === 'frei' || $a === '' ? 'Sono' : (preg_match('/graphie$|screening$/u', $a) ? $a : 'Sono ' . $a);
    }

    public static function daten(array $r, string $base, array $patient): array {
        $offen = $verlauf = [];
        if (!$r['auftrag'] && !$r['befund']) return ['offen' => [], 'verlauf' => []];
        foreach (self::studien($patient) as $s) {
            $fertig = $s['status'] === 'uebertragen';
            [$stand, $stufe] = match (true) {
                $s['status'] === 'warteliste' => ['auf der Warteliste', ''],
                $s['status'] === 'bilder' => ['Befund fehlt', 'warn'],
                $s['status'] === 'befund' => (string)$s['fehler'] !== '' ? ['nicht übertragen', 'err'] : ['Befund nicht übertragen', 'warn'],
                $s['quelle'] === 'import' => ['Bilder', ''],
                (string)$s['kontext'] !== '' || (string)$s['akte_weg'] !== '' => ['übertragen', 'ok'],
                default => ['abgeschlossen', 'ok'],
            };
            $arzt = (string)($s['befund_von'] !== '' ? $s['befund_von'] : $s['uebertragen_von']);
            $wer = $arzt !== '' ? $arzt : ((string)$s['erstellt_von'] !== '' && !$fertig ? 'von ' . $s['erstellt_von'] : '');
            $z = \PraxisherzKarte::eintrag((int)$s['erstellt'], self::titel((string)$s['art']), ['text' => $fertig ? $wer : implode(' · ', array_filter([\PraxisherzKarte::wann((int)$s['erstellt']), $wer])),
                'stand' => $stand, 'stufe' => $stufe, 'symbol' => $s['art'] === 'frei' ? 'sono-abdomen' : (Bausteine::SYMBOLE[$s['art']] ?? 'sono-abdomen'), 'link' => $base . '/?id=' . (int)$s['id'], 'bereich' => 'Sono']);
            if ($fertig) $verlauf[] = $z; else $offen[] = $z;
        }
        return ['offen' => $offen, 'verlauf' => $verlauf];
    }
}
