<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Angehakte Patienten an Praxis → Recall: „In den Recall“ oder „Anrufliste“. Eine Datei je Klick im Ordner der Verbindung „arbeitsplatz“ (docs/MODUL-SCHNITTSTELLE.md, „Auswahl aus der Auswertung für den
 * Recall“), darin nur Patientennummern und die Kennung des Anlasses – nie Ziffer, Diagnose oder Grund. Ob jemand schon vorgemerkt ist, abgelehnt hat oder verstorben ist, prüft die Basis.
 */
final class Uebergabe {
    public const MAX = 200;

    private static function ordner(\PraxisherzModul $k): string { $o = (string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''); return $o !== '' && @is_dir($o) && !is_link($o) ? $o : ''; }
    /** Darf diese Person in den Recall schreiben? Dasselbe Recht wie unter Praxis → Recall. */
    public static function darf(\PraxisherzModul $k): bool { return ($k->istAdmin() || in_array('recall', (array)($k->menue()['basis'] ?? []), true)) && self::anlaesse($k) !== []; }
    /** @return array<int,string> Anlässe des Recalls, von der Basis hierher gelegt; leer = ältere Basis */
    public static function anlaesse(\PraxisherzModul $k): array {
        $o = self::ordner($k); if ($o === '') return [];
        $d = json_decode((string)@file_get_contents("$o/erinnerung-anlaesse.json", false, null, 0, 200000), true); $aus = [];
        foreach (is_array($d) && ($d['format'] ?? 0) === 1 && is_array($d['anlaesse'] ?? null) ? $d['anlaesse'] : [] as $a) if (is_array($a) && is_int($a['id'] ?? null) && is_string($a['name'] ?? null)) $aus[$a['id']] = $a['name'];
        return $aus;
    }

    /** @param list<string> $kennungen angehakte Patienten @param string $ziel recall | anruf @return string Meldung */
    public static function schicken(\PraxisherzModul $k, array $kennungen, string $ziel, int $anlass, string $wer): string {
        if (!self::darf($k)) throw new \InvalidArgumentException('Dafür fehlt das Recht für den Recall.');
        if (!in_array($ziel, ['recall', 'anruf'], true) || !isset(self::anlaesse($k)[$anlass])) throw new \InvalidArgumentException('Bitte einen Anlass wählen.');
        $nummern = []; $termin = 0; $weg = 0;
        foreach (array_unique($kennungen) as $n) {
            $p = preg_match('/^[0-9a-f]{20}$/D', $n) ? Patienten::eins($k, $n) : null; if ($p === null) continue;
            if (Auslassen::ist((string)$p['nr'])) $weg++; elseif (Termine::an() && Termine::tag($p) !== '') $termin++; else $nummern[(string)$p['nr']] = true;
        }
        $nummern = array_map('strval', array_keys($nummern)); $rest = array_filter([$termin > 0 ? $termin . ' mit künftigem Termin' : '', $weg > 0 ? $weg . ' nicht mehr bei Ihnen' : '']);
        if (!$nummern) throw new \InvalidArgumentException($rest ? 'Niemand übergeben: ' . implode(', ', $rest) . '.' : 'Bitte zuerst Patienten anhaken.');
        if (count($nummern) > self::MAX) throw new \InvalidArgumentException('Bitte höchstens ' . self::MAX . ' Patienten auf einmal.');
        $o = self::ordner($k); $id = bin2hex(random_bytes(8)); $neu = "$o/.recall-auswahl-$id.neu";
        $t = (string)json_encode(['format' => 1, 'kennung' => $id, 'ziel' => $ziel, 'anlass' => $anlass, 'wer' => mb_substr($wer, 0, 80), 'zeit' => Quartal::jetzt(), 'nummern' => $nummern], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (@file_put_contents($neu, $t) !== strlen($t) || !@chmod($neu, 0660) || !@rename($neu, "$o/recall-auswahl-$id.json")) { @unlink($neu); throw new \RuntimeException('Übergabe nicht möglich.'); }
        return (count($nummern) === 1 ? 'Ein Patient geht' : count($nummern) . ' Patienten gehen') . ($ziel === 'anruf' ? ' auf die Anrufliste' : ' in den Recall') . '. Das Ergebnis steht dort in etwa einer Minute.' . ($rest ? ' Nicht dabei: ' . implode(', ', $rest) . '.' : '');
    }
}
