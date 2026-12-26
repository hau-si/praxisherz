<?php
declare(strict_types=1);
// Viele erfundene Patienten für die Vorschau der Übersicht: Name „Beispiel 001“ usw., Alter, Geschlecht und Leistungen aus einer festen Zufallsreihe. Gebraucht zusammen mit beispiel-patienten.php.
use PraxisherzAuswertung\Quartal;

/** @return list<array<string,mixed>> Patienten im Format der Lieferung; schreibt sie auch ins Verzeichnis im Ordner */
function aw_viele(string $tag, string $ordner, int $n = 240): array {
    mt_srand(26); $q = Quartal::vom($tag); $tage = $aus = [];
    for ($d = new DateTimeImmutable(Quartal::beginn($q)); $d->format('Y-m-d') <= $tag; $d = $d->modify('+1 day')) if ((int)$d->format('N') < 6) $tage[] = $d->format('Y-m-d');
    $gern = $tage[intdiv(count($tage) * 3, 4)];      // ein Tag, an dem auffällig viel zusammenkommt
    $pdo = new PDO("sqlite:$ordner/patienten.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $pdo->beginTransaction();
    $st = $pdo->prepare("INSERT INTO patienten(id, suchname, vorname, nachname, geburt, nummer, geschlecht, art) VALUES(?, ?, ?, ?, ?, ?, ?, 'patient')");
    for ($i = 1; $i <= $n; $i++) {
        $nr = (string)(70000 + $i); $jahr = (int)substr($tag, 0, 4) - [78, 82, 66, 70, 50, 55, 30, 38, 25, 9][mt_rand(0, 9)] - mt_rand(0, 6); $frau = mt_rand(0, 99) < 54;
        $st->execute(["viele-$nr", sprintf('muster beispiel %03d', $i), sprintf('Beispiel %03d', $i), $frau ? 'Musterfrau' : 'Mustermann', sprintf('%d-%02d-%02d', $jahr, mt_rand(1, 12), mt_rand(1, 28)), $nr, $frau ? 'female' : 'male']);
        $hzv = mt_rand(0, 9) < 3; $l = [];
        foreach (array_rand(array_flip($tage), min(count($tage), mt_rand(2, 4))) as $j => $t) $l[] = [(string)$t, 1, $hzv ? [$j === 0 ? '0000' : '35110'] : ($j === 0 ? ['03000', '03220', '03230'] : [['03230', '35100', '35110', '03230'][mt_rand(0, 3)], '35110']), 'persoenlich'];
        if (!$hzv && $i % 5 === 0) $l[] = [$gern, 2, ['35110', '35110', '03362'], 'persoenlich'];
        $d = mt_rand(0, 3) > 0 ? [['I10.90', 'G']] : [['E78.0', 'V']]; if ($hzv && $i % 4 === 0) $d[] = ['F03', 'G'];
        $aus[] = ['nr' => $nr, 'faelle' => [['q' => $q, 'b' => $hzv ? 'hzv' : 'ebm', 'v' => $hzv ? 'AOK_BY_HZV' : '', 'l' => $l, 'd' => $d, 'gesichert' => in_array('G', array_column($d, 1), true)] + ($hzv ? [] : ['schein' => 'eigen'])], 'dauer' => array_values(array_filter($d, static fn(array $x): bool => $x[1] === 'G')), 'letzte' => new stdClass(), 'hzv' => $hzv ? [['AOK_BY_HZV', 'aktiv', Quartal::minus($q, 3)]] : []];
    }
    $pdo->commit();
    return $aus;
}
