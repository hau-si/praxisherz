<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Angehakte Patienten an Praxis → Recall: „In den Recall“ oder „Anrufliste“. Eine Datei je Klick im Ordner der Verbindung „arbeitsplatz“ (docs/MODUL-SCHNITTSTELLE.md, „Auswahl aus der Auswertung für den
 * Recall“), darin nur Patientennummern und die Kennung des Anlasses, bei Vorsorgeuntersuchungen dazu Abstand und Datum der letzten (Klasse Abstand) – nie Ziffer, Vertrag, Diagnose oder Grund. Ob jemand schon vorgemerkt ist, abgelehnt hat oder verstorben ist, prüft die Basis.
 */
final class Uebergabe {
    public const MAX = 200;
    /** So viele je Datei bei „für alle eingeschriebenen“ (Recall::AUSWAHL_MAX der Basis) */
    private const ALLE_MAX = 5000;
    /** So viele Ergebnisse hält die Basis bereit (recall-ergebnis.json) */
    public const ERGEBNISSE = 60;
    /** Warum jemand nicht dazukam, wie unter Praxis → Recall */
    public const GRUND = ['schon' => 'schon vorgemerkt', 'kuerzlich' => 'vor Kurzem schon gefragt', 'nein' => 'möchten keine Erinnerungen', 'weg' => 'verstorben, nicht mehr bei Ihnen oder zur Vertretung hier', 'verbraucht' => 'schon untersucht, steht nur einmal zu', 'fehlen' => 'nicht im Verzeichnis'];

    private static function ordner(\PraxisherzModul $k): string { $o = (string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''); return $o !== '' && @is_dir($o) && !is_link($o) ? $o : ''; }
    /** Darf diese Person in den Recall schreiben? Dasselbe Recht wie unter Praxis → Recall. */
    public static function darf(\PraxisherzModul $k): bool { return ($k->istAdmin() || in_array('recall', (array)($k->menue()['basis'] ?? []), true)) && self::anlaesse($k) !== []; }
    /** @return array<int,string> Anlässe des Recalls, von der Basis hierher gelegt; leer = ältere Basis */
    public static function anlaesse(\PraxisherzModul $k): array { return array_column(self::liste($k), 'name', 'id'); }
    /** @return array<int,string> Anlässe, für die der Recall den Abstand je Patient annimmt: Kennung → gu | haut, je Untersuchung der erste */
    public static function anlassFuer(\PraxisherzModul $k): array { $aus = []; foreach (self::liste($k) as $a) if (in_array($a['fuer'] ?? '', Abstand::FUER, true) && !in_array($a['fuer'], $aus, true)) $aus[$a['id']] = $a['fuer']; return $aus; }
    /** Verschickt der Recall diesen Anlass von selbst, wenn er fällig ist? */
    public static function vonSelbst(\PraxisherzModul $k, string $fuer): bool { $id = array_search($fuer, self::anlassFuer($k), true); foreach (self::liste($k) as $a) if ($a['id'] === $id) return ($a['auto'] ?? false) === true; return false; }
    /** Anlass, den die Basis für diesen Zweck nennt; -1 = legt sie beim ersten Mal an, null = ältere Basis */
    public static function zweck(\PraxisherzModul $k, string $zweck): ?int { foreach (self::liste($k) as $a) if (($a['fuer'] ?? '') === $zweck) return $a['id']; return null; }
    /** @return list<array<string,mixed>> */
    private static function liste(\PraxisherzModul $k): array {
        $d = self::datei($k, 'erinnerung-anlaesse.json');
        return array_values(array_filter(is_array($d['anlaesse'] ?? null) ? $d['anlaesse'] : [], static fn(mixed $a): bool => is_array($a) && is_int($a['id'] ?? null) && is_string($a['name'] ?? null)));
    }
    private static function datei(\PraxisherzModul $k, string $name): array {
        $o = self::ordner($k); $d = $o === '' ? null : json_decode((string)@file_get_contents("$o/$name", false, null, 0, 200000), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 ? $d : [];
    }
    /** Was aus den letzten Übergaben wurde, nur Zahlen. Dazu nicht = Plätze in der Übergabe, die nirgends dazukamen, ohne Grund. @return array<string, array{ziel:string, zahlen:array<string,int>, nicht:list<int>}> Kennung der Übergabe → … */
    public static function ergebnisse(\PraxisherzModul $k): array {
        $aus = []; $l = self::datei($k, 'recall-ergebnis.json')['ergebnisse'] ?? null;
        foreach (is_array($l) ? $l : [] as $x) if (is_array($x) && is_string($x['kennung'] ?? null) && is_array($x['zahlen'] ?? null)) $aus[$x['kennung']] = ['ziel' => (string)($x['ziel'] ?? ''), 'zahlen' => array_filter($x['zahlen'], 'is_int'), 'nicht' => array_values(array_filter((array)($x['nicht'] ?? []), 'is_int'))];
        return $aus;
    }

    /**
     * @param list<string> $kennungen angehakte Patienten @param string $ziel recall | anruf | beide (die Basis teilt auf) @param string $bis nur ein Termin bis zu diesem Tag hält zurück, '' = jeder künftige
     * @param ?array{kennung:string, kennungen:list<string>} $dabei wird gesetzt: Kennung der Übergabe und wer dabei ist @param string $quartal nur beim Anlass für das DMP: für welches Quartal eingeladen wird @param bool $dienst aus dem Pflege-Dienst, ohne angemeldete Person
     * @param string $ab nur ein Termin ab diesem Tag hält zurück @param list<string> $trotz auch mit Termin (Blutabnahme fehlt) @return string Meldung
     */
    public static function schicken(\PraxisherzModul $k, array $kennungen, string $ziel, int $anlass, string $wer, string $bis = '', ?array &$dabei = null, string $quartal = '', bool $dienst = false, string $ab = '', array $trotz = []): string {
        if (!$dienst && !self::darf($k)) throw new \InvalidArgumentException('Dafür fehlt das Recht für den Recall.');
        if (!in_array($ziel, ['recall', 'anruf', 'beide'], true) || !isset(self::anlaesse($k)[$anlass])) throw new \InvalidArgumentException('Bitte einen Anlass wählen.');
        $nummern = $abstand = []; $termin = 0; $weg = $fremd = 0; $fuer = $ziel === 'recall' ? self::anlassFuer($k)[$anlass] ?? '' : ''; $paket = $fuer !== '' ? Patienten::paket() : null; $leute = $paket !== null ? Personen::alle() : [];
        foreach (array_unique($kennungen) as $n) {
            $p = preg_match('/^[0-9a-f]{20}$/D', $n) ? Patienten::einsDmp($k, $n) : null; if ($p === null) continue;
            if (($g = Auslassen::grund((string)$p['nr'])) === 'weg') $weg++; elseif ($g !== '') $fremd++; elseif (!in_array($n, $trotz, true) && self::termin($p, $bis, $ab)) $termin++; else { $nummern[(string)$p['nr']] = $n; if ($paket !== null && ($x = Abstand::fuer($paket, $p, $fuer, Personen::alter($leute[(string)$p['nr']]['geburt'] ?? ''))) !== null) $abstand[(string)$p['nr']] = $x; }
        }
        $wen = array_values($nummern); $nummern = array_map('strval', array_keys($nummern)); $rest = array_filter([$termin > 0 ? $termin . ' mit künftigem Termin' : '', $weg > 0 ? $weg . ' nicht mehr bei Ihnen' : '', $fremd > 0 ? $fremd . ' zur Vertretung hier' : '']);
        if (!$nummern) throw new \InvalidArgumentException($rest ? 'Niemand übergeben: ' . implode(', ', $rest) . '.' : 'Bitte zuerst Patienten anhaken.');
        if (count($nummern) > self::MAX) throw new \InvalidArgumentException('Bitte höchstens ' . self::MAX . ' Patienten auf einmal.');
        $id = self::ablegen($k, $ziel, $anlass, $wer, $nummern, $abstand, [], $anlass === self::zweck($k, 'dmp') ? $quartal : ''); if (($f = self::anlassFuer($k)[$anlass] ?? '') !== '') self::gegeben($k, $f, $wen, $wer);
        $dabei = ['kennung' => $id, 'kennungen' => $wen];
        return (count($nummern) === 1 ? 'Ein Patient geht' : count($nummern) . ' Patienten gehen') . ['recall' => ' in den Recall', 'anruf' => ' auf die Anrufliste', 'beide' => ' in den Recall oder auf die Anrufliste'][$ziel] . ($bis === '' ? '. Das Ergebnis steht dort in etwa einer Minute.' : '. Das Ergebnis steht oben auf der Seite, wenn Sie sie in etwa einer Minute neu laden.') . ($rest ? ' Nicht dabei: ' . implode(', ', $rest) . '.' : '');
    }
    /** Hält ein künftiger Termin in diesem Zeitraum den Patienten zurück? @param array<string,mixed> $p Patient */
    public static function termin(array $p, string $bis = '', string $ab = ''): bool { return Termine::an() && ($t = Termine::tag($p)) !== '' && ($bis === '' || $t <= $bis) && $t >= $ab; }
    /** Offene Einträge zum DMP im Recall zurücknehmen; Verschicktes, von Hand Eingetragenes und Termine bleiben. Nur Nummern, kein Grund. @param list<string> $nummern @return string Kennung, '' = dafür gibt es keinen Recall */
    public static function zurueck(\PraxisherzModul $k, array $nummern, string $wer, string $quartal = ''): string {
        $anlass = self::zweck($k, 'dmp'); if ($anlass === null || !$nummern || self::ordner($k) === '') return '';      // auch -1: Die erste Einladung kann schon unterwegs sein, bevor die Basis den Anlass nennt
        return self::ablegen($k, 'weg', $anlass, $wer, $nummern, [], [], $quartal);
    }
    /** Angehakte bei einem Anlass mit Abstand: wie „für alle“ merken. @param list<string> $kennungen */
    private static function gegeben(\PraxisherzModul $k, string $fuer, array $kennungen, string $wer): void {
        $paket = Patienten::paket(); $leute = Personen::alle(); $l = []; if ($paket === null) return;
        foreach ($kennungen as $n) if (($p = Patienten::eins($k, $n)) !== null && ($x = Abstand::fuer($paket, $p, $fuer, Personen::alter($leute[(string)$p['nr']]['geburt'] ?? ''))) !== null) $l[$n] = $x[1];
        Abstand::gegeben($k, $fuer, $l, $wer);
    }
    /** Hex-Kennung, die mit der Zeit wächst: Die Basis und der Kalender arbeiten nach dem Dateinamen ab, und eine Rücknahme darf ihre Einladung nicht überholen */
    public static function kennung(int $laenge): string { static $vorher = 0; $vorher = max($vorher + 1, (int)(microtime(true) * 1e6)); return substr(sprintf('%013x', $vorher), -13) . substr(bin2hex(random_bytes(16)), 0, $laenge - 13); }
    /** @param list<string> $nummern @param array<array-key, array{0:string,1:string,2:string}> $abstand @param list<string> $nur höchstens anpassen, nicht vormerken @return string Kennung */
    private static function ablegen(\PraxisherzModul $k, string $ziel, int $anlass, string $wer, array $nummern, array $abstand, array $nur = [], string $quartal = ''): string {
        $o = self::ordner($k); $id = self::kennung(16); $neu = "$o/.recall-auswahl-$id.neu";
        $t = (string)json_encode(['format' => 1, 'kennung' => $id, 'ziel' => $ziel, 'anlass' => $anlass, 'wer' => mb_substr($wer, 0, 80), 'zeit' => Quartal::jetzt(), 'nummern' => $nummern] + ($abstand ? ['abstand' => (object)$abstand] : []) + ($nur ? ['nur' => $nur] : []) + ($quartal !== '' ? ['quartal' => $quartal] : []), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (@file_put_contents($neu, $t) !== strlen($t) || !@chmod($neu, 0660) || !@rename($neu, "$o/recall-auswahl-$id.json")) { @unlink($neu); throw new \RuntimeException('Übergabe nicht möglich.'); }
        return $id;
    }

    /** Die nächste Untersuchung für alle Eingeschriebenen vormerken, auch wenn sie erst später zusteht. Wer jetzt fällig ist und schon einen Termin hat, bleibt weg. @return string Meldung */
    public static function alle(\PraxisherzModul $k, string $fuer, string $wer): string {
        if (!self::darf($k)) throw new \InvalidArgumentException('Dafür fehlt das Recht für den Recall.');
        $anlass = array_search($fuer, self::anlassFuer($k), true); if ($anlass === false) throw new \InvalidArgumentException('Im Recall fehlt der Anlass dazu.');
        $d = Abstand::eingeschriebene($k, $fuer); $heute = Quartal::heute(); $abstand = $letzte = []; $termin = 0;
        foreach ($d['liste'] as $x) if ($x['termin'] !== '' && $x['naechste'] <= $heute) $termin++; else { $abstand[$x['nr']] = $x['abstand']; $letzte[$x['kennung']] = $x['abstand'][1]; }
        if (!$abstand) throw new \InvalidArgumentException('Niemand zum Vormerken.');
        $nur = array_map('strval', array_keys($d['ausgetreten'])); $n = count($abstand);
        foreach (array_chunk($abstand + $d['ausgetreten'], self::ALLE_MAX, true) as $teil) self::ablegen($k, 'recall', $anlass, $wer, $l = array_map('strval', array_keys($teil)), $teil, array_values(array_intersect($nur, $l)));
        Abstand::gegeben($k, $fuer, $letzte, $wer);
        return ($n === 1 ? 'Ein Patient geht' : Zahl::tausend($n) . ' Patienten gehen') . ' in den Recall. Das Ergebnis steht dort in etwa einer Minute.' . ($termin > 0 ? ' Nicht dabei: ' . $termin . ' mit künftigem Termin.' : '');
    }
}
