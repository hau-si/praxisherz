<?php
declare(strict_types=1);
// Statistik, HZV-Nachweise und Honorarbescheide für die Tests zu Erfahrung und Abzug, gleich in der Datenbank. Alles erfunden.
use PraxisherzAuswertung\Speicher;

/** @param list<array{0:string,1:string,2:int,3:float}> $zeilen Vertrag, Ziffer, Anzahl, Betrag in Euro */
function statistik(string $q, string $b, array $zeilen, int $voll = 1): void {
    Speicher::tun('UPDATE einlesungen SET aktiv = 0 WHERE quartal = ? AND bereich = ?', [$q, $b]);
    Speicher::tun("INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv, quelle, inhalt, zuordnung, offen) VALUES(?,?,?,'2027-01-04',?,'x',?,?,?,'',1,'datei',?,'',0)", [$q, $b, time(), $voll, $p = bin2hex(random_bytes(8)), count($zeilen), (int)round(array_sum(array_column($zeilen, 3)) * PraxisherzAuswertung\Zahl::EURO), $p]);
    $id = (int)Speicher::pdo()->lastInsertId(); foreach ($zeilen as $z) Speicher::tun("INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?,?,?,'','',?,?,0,0)", [$id, $z[0], $z[1], $z[2], (int)round($z[3] * PraxisherzAuswertung\Zahl::EURO)]);
}
function ablegen(string $q, string $art, string $v, array $d, string $stelle = ''): void { Speicher::tun("INSERT OR REPLACE INTO bescheide(quartal, art, vertrag, stelle, datum, zeit, wer, daten) VALUES(?,?,?,?,'2026-12-01',?,'x',?)", [$q, $art, $v, $stelle, time(), json_encode($d)]); }
/** Nachweis eines Vertrags; Beträge in Cent. @param array<string,int> $besuch Quartal → Cent */
function nachweis(string $q, string $v, int $besuch, int $kuerzung = 0, array $mehr = []): void {
    ablegen($q, 'hzv', $v, $mehr + ['fehler' => [], 'hinweise' => [], 'buchung' => ['leistung' => $besuch, 'impfung' => 0, 'vk' => intdiv($besuch * 3, 100), 'satz' => 300, 'abschlag' => 0, 'kuerzung' => $kuerzung, 'kuerzung_frueher' => [], 'offen' => 0, 'schluss' => 0, 'gesamt' => $besuch],
        'zeilen' => [['art' => 'leistung', 'q' => $q, 'id' => 'ziffer:89138', 'n' => 10, 'vers' => 10, 'einzel' => intdiv($besuch, 10), 'betrag' => $besuch], ['art' => 'leistung', 'q' => '2024-4', 'id' => 'besuch', 'n' => 1, 'vers' => 1, 'einzel' => 99900, 'betrag' => 99900]], 'unbekannt' => [], 'faelle' => [], 'listen' => [], 'verah' => 0, 'obergrenze' => null]);
}
/** @param list<array{0:string,1:int,2:int,3:int}> $gop Ziffer, Anzahl, Gesamtbetrag, ausgezahlt (Cent) */
function honorar(string $q, array $gop, array $mehr = []): void {
    $g = array_sum(array_column($gop, 3));
    ablegen($q, 'honorar', '', $mehr + ['fehler' => [], 'hinweise' => [], 'summen' => ['ersatz' => [1, 0], 'regional' => [1, $g], 'gkv' => [2, $g], 'sonst' => [1, 77700], 'gesamt' => [3, $g + 77700]], 'mit_honorar' => null, 'fallwert' => null, 'gop' => ['gkv' => array_map(static fn(array $x): array => [$x[0], 24, $x[1], $x[2], $x[3]], $gop)], 'unbekannt' => [], 'gop_summen' => [], 'quoten' => []]);
}
