<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Anliegen eines Patienten finden, ohne alle zu entschlüsseln: <daten>/patient-index.json merkt sich je Anliegen zwei Prüfwerte (Patientennummer bzw. Name
 * mit Geburtsdatum; HMAC mit eigenem Schlüssel, Kurzverlauf::pruefwerte). Er grenzt nur ein – ob ein Anliegen wirklich dazugehört, entscheidet danach
 * immer PraxisherzKarte::passt am entschlüsselten Anliegen. Neu gelesen wird nur, was sich geändert hat; der Dienst je Minute hält ihn warm.
 */
final class PatientIndex {
    private static function datei(): string { return Anlage::$data . '/patient-index.json'; }

    /** Angaben zur Person eines Anliegens: der gewählte Patient (mit Nummer), sonst Name und Geburtsdatum, wie sie genannt wurden. */
    public static function wer(\PraxisherzModul $k, array $v): array {
        $nr = Vorgaenge::gewaehlteNummer($k, $v);
        $g = $nr !== '' ? Verzeichnis::nachPatientennummer($nr) : null;
        // Gewählt, aber nicht (mehr) im Verzeichnis: Nur die Nummer zählt. Name und Geburtsdatum träfen sonst jemand anderen mit denselben Angaben.
        if ($nr !== '' && !$g) return ['nummer' => $nr, 'vorname' => '', 'nachname' => '', 'geburtsdatum' => ''];
        if ($g) return ['nummer' => (string)$g['nummer'], 'vorname' => (string)$g['vorname'], 'nachname' => (string)$g['nachname'], 'geburtsdatum' => (string)$g['geburt']];
        $w = static fn(string $f): string => is_scalar($v['daten'][$f] ?? null) ? trim((string)$v['daten'][$f]) : '';
        if ($v['typ'] === 'aufgelegt') {                // nur eine Nummer: Es ist der Patient, wenn sie niemandem sonst gehört
            $l = Verzeichnis::alleNachNummer($w('telefon'), 2);
            if (count($l) === 1 && $l[0]['art'] === 'patient') return ['nummer' => (string)$l[0]['nummer'], 'vorname' => (string)$l[0]['vorname'], 'nachname' => (string)$l[0]['nachname'], 'geburtsdatum' => (string)$l[0]['geburt']];
        }
        return ['nummer' => '', 'vorname' => $w('vorname'), 'nachname' => $w('nachname'), 'geburtsdatum' => $w('geburtsdatum')];
    }

    /** Index auf den Stand der Dateien bringen. @return array<string, array{0:string,1:string,2:string}> Kennung → [Kennzeichen der Dateien, Prüfwert Nummer, Prüfwert Name] */
    public static function pflegen(\PraxisherzModul $k): array {
        $alt = json_decode((string)@file_get_contents(self::datei()), true);
        $alt = is_array($alt) ? $alt : [];
        $neu = [];
        foreach (['offen', 'erledigt'] as $ort) foreach (Vorgaenge::dateien($ort) as $id => $marke) {
            $a = $alt[$id] ?? null;
            if (is_array($a) && ($a[0] ?? '') === $marke && $marke !== '') { $neu[$id] = $a; continue; }
            $v = Vorgaenge::eins($k, $id);
            if ($v === null) continue;
            $neu[$id] = [$marke, ...(isset($v['fehler']) ? ['', ''] : Kurzverlauf::pruefwerte($k, self::wer($k, $v)))];
        }
        // Eben erst Geändertes (Kennzeichen '') bleibt ungemerkt: Die Zeit einer Datei zählt nur ganze Sekunden
        $fest = array_filter($neu, static fn($x) => $x[0] !== '');
        if ($fest !== $alt) try { Anlage::atomar(self::datei(), (string)json_encode((object)$fest), 0600); } catch (\RuntimeException) { /* beim nächsten Mal */ }
        return $neu;
    }

    /** Anliegen dieses Patienten (wie Vorgaenge::eins, ohne Spam), offene und erledigte. $patient aus PraxisherzKarte::patient. @return list<array> */
    public static function vorgaenge(\PraxisherzModul $k, array $patient): array {
        Vorgaenge::einsammeln();
        [$n, $g] = Kurzverlauf::pruefwerte($k, $patient);
        $out = [];
        foreach (self::pflegen($k) as $id => [, $vn, $vg]) {
            if (($n === '' || $vn !== $n) && ($g === '' || $vg !== $g)) continue;
            $v = Vorgaenge::eins($k, (string)$id);
            if ($v === null || isset($v['fehler']) || ($v['ort'] === 'offen' && Vorgaenge::istSpam((string)$id, $v['stand']))) continue;
            if (\PraxisherzKarte::passt($patient, self::wer($k, $v))) $out[] = $v;
        }
        return $out;
    }
}
