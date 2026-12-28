<?php
declare(strict_types=1);
// Große erfundene Praxis für Zeitmessungen: Patienten mit fünf Quartalen, Verzeichnis, volle Statistik über neun Quartale, Bescheide, Bögen und Kalendertermine aus einer festen Zufallsreihe. Gebraucht zusammen mit beispiel.php.
use PraxisherzAuswertung\{Angaben, Bogenangaben, CsvQuelle, Einlesen, Einst, HinweisEmpfang, Pakete, Patienten, Quartal, Qualifikationen, Sicherung, Speicher, Termine, Zahl};

/** Patientennummer der $i-ten erfundenen Person */
function aw_gross_nr(int $i): string { return (string)(200000 + $i); }

/** Verzeichnis mit $n Personen „Beispiel 0001“ … @return list<array{0:int, 1:bool}> Geburtsjahr, Frau */
function aw_gross_verzeichnis(string $ordner, int $n): array {
    if (!is_dir($ordner)) mkdir($ordner, 0700, true);
    PraxisherzPatienten::$ordner = $ordner; PraxisherzPatienten::verzeichnis(); $v = 'Praxisherz\\Core\\Verzeichnis'; $v::$ordner = $ordner; $v::$nurLesen = false; $v::zuruecksetzen();
    $v::speichern(0, ['vorname' => 'Erna', 'nachname' => 'Anfang', 'geburt' => '01.02.1950', 'nummer' => '199999', 'geschlecht' => 'female'], 'patient', 'Vorschau'); $v::zuruecksetzen(); $v::$nurLesen = true; PraxisherzPatienten::$ordner = null;
    mt_srand(16); $jahr = (int)substr(Quartal::heute(), 0, 4); $aus = [];
    $pdo = new PDO("sqlite:$ordner/patienten.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $pdo->beginTransaction();
    $st = $pdo->prepare("INSERT INTO patienten(id, suchname, vorname, nachname, geburt, nummer, geschlecht, art, gestorben, weg) VALUES(?, ?, ?, ?, ?, ?, ?, 'patient', ?, ?)");
    for ($i = 0; $i < $n; $i++) {
        $j = $jahr - [78, 82, 66, 70, 50, 55, 30, 38, 25, 9][mt_rand(0, 9)] - mt_rand(0, 9); $frau = mt_rand(0, 99) < 54; $nr = aw_gross_nr($i);
        $st->execute(["gross-$nr", sprintf('muster beispiel %04d', $i), sprintf('Beispiel %04d', $i), $frau ? 'Musterfrau' : 'Mustermann', sprintf('%d-%02d-%02d', $j, mt_rand(1, 12), mt_rand(1, 28)), $nr, $frau ? 'female' : 'male', $i % 97 === 0 ? "$jahr-01-15" : '', $i % 41 === 0 ? 'hand' : '']);
        $aus[] = [$j, $frau];
    }
    $pdo->commit();
    return $aus;
}
/** @param list<array{0:int, 1:bool}> $leute @return Generator<int, array<string,mixed>> Patienten im Format der Lieferung */
function aw_gross_patienten(array $leute): Generator {
    mt_srand(27); $heute = Quartal::heute(); $q = Quartal::laufend(); $jahr = (int)substr($heute, 0, 4); $tage = [];
    foreach (range(0, 4) as $n) { $x = Quartal::minus($q, $n); for ($d = new DateTimeImmutable(Quartal::beginn($x)); $d->format('Y-m-d') <= min(Quartal::ende($x), $heute); $d = $d->modify('+1 day')) if ((int)$d->format('N') < 6) $tage[$n][] = $d->format('Y-m-d'); }
    $vertraege = ['AOK_BY_HZV', 'AOK_BY_HZV', 'AOK_BY_HZV', 'BKK_BY_HZV', 'EK_BY_HZV', 'TK_HZV', 'SI_IKK_HZV', 'LKK_BY_HZV']; $zufall = static fn(array $l): mixed => $l[mt_rand(0, count($l) - 1)];
    $codes = [['I10.90', 'G'], ['E11.90', 'G'], ['E78.0', 'G'], ['J44.99', 'G'], ['I25.19', 'G'], ['F32.9', 'G'], ['M54.4', 'G'], ['F03', 'G'], ['J45.9', 'G'], ['Z96.1', 'Z'], ['N18.3', 'G'], ['K21.9', 'V']];
    foreach ($leute as $i => [$geb, $frau]) {
        $alt = $jahr - $geb; $hzv = mt_rand(0, 99) < 35 ? $zufall($vertraege) : ''; $privat = $hzv === '' && mt_rand(0, 9) === 0; $chron = $alt > 45 && mt_rand(0, 9) < 7; $faelle = $dauer = [];
        if ($chron) foreach (array_rand($codes, mt_rand(2, 6)) as $c) $dauer[] = $codes[$c];
        foreach (range(0, 4) as $n) {
            if (mt_rand(0, 9) < ($chron ? 2 : 6)) continue;
            $l = []; $m = mt_rand(1, $chron ? 7 : 3); $wann = []; for ($x = 0; $x < $m; $x++) $wann[] = $zufall($tage[$n]); $wann = array_values(array_unique($wann)); sort($wann);
            foreach ($wann as $j => $t) $l[] = [$t, 1, match (true) {
                $privat => $j === 0 ? ['1', '5'] : [$zufall(['1', '3', '5', '410'])], $hzv !== '' => $j === 0 ? ['0000', ...($chron && mt_rand(0, 3) ? ['0003'] : [])] : ['0000', ...(mt_rand(0, 3) ? [] : [$zufall(['35110', '01732', '03360', '1410'])])],
                default => $j === 0 ? ['03003', '03040', ...($chron && mt_rand(0, 3) ? ['03220'] : [])] : [$zufall(['03230', '35100', '35110', '32025', '03230', '02310', '03322', '03324', '01410', '33042'])] }, 'persoenlich'];
            $b = $privat ? 'goae' : ($hzv !== '' ? 'hzv' : 'ebm');
            $faelle[] = ['q' => Quartal::minus($q, $n), 'b' => $b, 'v' => $b === 'hzv' ? $hzv : '', 'l' => $l, 'd' => $dauer, 'gesichert' => $dauer !== []] + ($b === 'ebm' ? ['schein' => 'eigen'] : []);
        }
        if (!$faelle && !$hzv) $faelle[] = ['q' => Quartal::minus($q, 1), 'b' => 'ebm', 'v' => '', 'l' => [[$zufall($tage[1]), 1, ['03003', '03040'], 'persoenlich']], 'd' => [], 'gesichert' => false, 'schein' => 'eigen'];
        $letzte = []; foreach (['01732', '01745', '01747', '01740', '01734', '01737', '01731'] as $z) if (mt_rand(0, 2) === 0) $letzte[$z] = [substr(Quartal::beginn(Quartal::minus($q, mt_rand(1, 20))), 0, 7)];
        yield ['nr' => aw_gross_nr($i), 'faelle' => $faelle, 'dauer' => $dauer, 'letzte' => $letzte ?: new stdClass(), 'hzv' => $hzv !== '' ? [[$hzv, 'aktiv', Quartal::minus($q, mt_rand(1, 9))]] : []]
            + ($chron && mt_rand(0, 9) < 4 ? ['dmp' => [[$zufall(['dm2', 'khk', 'asthma', 'copd']), Quartal::minus($q, mt_rand(0, 3))]]] : []) + (mt_rand(0, 4) === 0 ? ['naechster_termin' => (new DateTimeImmutable($heute))->modify('+' . mt_rand(1, 80) . ' days')->format('Y-m-d')] : []);
    }
}
/** Lieferung wie vom Agent, ohne Verpackung */
function aw_gross_lieferung(PraxisherzModul $k, array $leute, string $platz = 'platz-t2med-vorschau', string $marke = 'gross', ?callable $anders = null): int {
    $q = Quartal::laufend(); $kopf = ['stand' => gmdate('Y-m-d\TH:i:s\Z', Quartal::jetzt() - 3600), 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'vorgaben' => Sicherung::pruefwert(HinweisEmpfang::vorgaben(['termine'])), 'ab' => Quartal::minus($q, 4), 'seit' => '2016-01', 'termine' => true];
    $l = (static function () use ($leute, $anders): Generator { foreach (aw_gross_patienten($leute) as $p) { $p = json_decode(json_encode($p), true); yield $anders ? $anders($p) : $p; } })();
    return Patienten::uebernehmen($k, $kopf, count($leute), $l, ['platz' => $platz, 'lauf' => str_repeat('a', 32), 'kennung' => 'gross', 'marke' => $marke], true);
}
/** Statistik je Quartal: die Beispieldateien und dazu $mehr weitere Ziffern der KV */
function aw_gross_statistik(int $quartale = 9, int $mehr = 220): void {
    mt_srand(38); $q = Quartal::laufend(); $weitere = array_slice(array_values(array_filter(array_map('strval', array_keys(Pakete::kranz('BY', 'AOK_BY_HZV', $q)['ziffern'] ?? [])), static fn(string $z): bool => preg_match('/^\d{5}$/D', $z) === 1)), 0, $mehr);
    foreach (range(0, $quartale - 1) as $n) {
        $dateien = []; foreach (['ebm', 'hzv', 'goae'] as $art) $dateien[] = ['id' => Einlesen::pruefen(new CsvQuelle(aw_beispiel($art, $n > 1, 88 + ($n * 7) % 17, dazu: true)), 'anna')['id'], 'quartal' => Quartal::minus($q, $n), 'ersetzen' => false];
        Einlesen::uebernehmen($dateien, 'anna', 'Anna Beispiel');
        Speicher::schreiben(static function () use ($q, $n, $weitere): void {
            $e = (int)Speicher::zeile("SELECT id FROM einlesungen WHERE quartal = ? AND bereich = 'ebm' AND aktiv = 1", [Quartal::minus($q, $n)])['id']; $summe = 0; $zahl = 0;
            foreach ($weitere as $z) { $a = mt_rand(1, 160); $w = $a * mt_rand(300, 3000) * 10_000_000; $r = Speicher::tun("INSERT OR IGNORE INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?, '', ?, '', 'Erfundene Leistung', ?, ?, ?, 0)", [$e, $z, $a, $w, $a * 80]); if ($r === 0) continue; $summe += $w; $zahl++; foreach (['EB' => intdiv($a, 2), 'MM' => $a - intdiv($a, 2)] as $wer => $x) Speicher::tun("INSERT OR IGNORE INTO anteile(einlesung, art, kuerzel, vertrag, ziffer, abr, anzahl) VALUES(?, 'arzt', ?, '', ?, '', ?)", [$e, $wer, $z, $x]); }
            Speicher::tun('UPDATE einlesungen SET zeilen = zeilen + ?, summe = summe + ? WHERE id = ?', [$zahl, $summe, $e]);
        });
    }
}
/** Bescheide der acht Quartale vor dem vorigen: je Quartal vier HZV-Nachweise und ein Honorarbescheid, gleich in der Datenbank wie in beispiel-erfahrung.php */
function aw_gross_bescheide(int $quartale = 8): void {
    foreach (range(1, $quartale) as $n) {
        $q = Quartal::minus(Quartal::laufend(), $n + 1);
        foreach (['AOK_BY_HZV', 'BKK_BY_HZV', 'EK_BY_HZV', 'TK_HZV'] as $i => $v) nachweis($q, $v, 1200000 - 200000 * $i + 7000 * $n, $n % 3 === 0 ? 20000 : 0, ['verah' => 1, 'faelle' => [$q => [200, 3, 203, 260]]]);
        honorar($q, array_map(static fn(array $x): array => [preg_replace('/\D/', '', $x[0]), $x[2], (int)($x[2] * $x[4] / 10000000), (int)($x[2] * $x[4] / 10000000 * 0.97)], array_values(array_filter(AW_EBM, static fn(array $x): bool => preg_match('/^\d{5}$/D', $x[0]) === 1 && $x[4] > 0 && $x[2] > 0))));
    }
}
/** Alles zusammen. $ordner: verb, schluessel, patienten; Speicher::$data steht schon. */
function aw_gross(PraxisherzModul $k, string $ordner, int $n, int $quartale = 9, int $mehr = 220): array {
    Einst::fachSetzen('hausarzt'); Einst::setzen('land', ['id' => 'BY', 'name' => 'Bayern']); Einst::personenSetzen(['EB' => 'Dr. Beispiel', 'MM' => 'Dr. Muster'], []);
    aw_gross_statistik($quartale, $mehr); aw_gross_bescheide(max(1, $quartale - 1));
    Angaben::speichern('kv', ['aerzte' => '2', 'labor_bonus' => '100', 'ti_fehlt' => '0', 'einwilligung' => '1', 'videoabschlag' => '1']); Angaben::speichern('hzv', ['verah_std' => '36', 'verband' => '1']);
    foreach (['Dr. Beispiel', 'Dr. Muster'] as $name) Qualifikationen::speichern('', ['name' => $name, 'mit_liste' => '1', 'q' => ['haut' => ['kv' => '1', 'hzv' => '1', 'ab' => '2019-04-01'], 'ultraschall' => ['kv' => '1', 'hzv' => '1', 'ab' => '2020-01-01'], 'psychosomatik' => ['kv' => '1', 'hzv' => '1', 'ab' => '2018-01-01']]]);
    foreach (range(0, 8) as $i) { $q = Quartal::minus(Quartal::laufend(), $i); Einst::setzen("quartal:$q", ['faelle_kv' => 2900 + 20 * $i, 'kassenpatienten' => 3900, 'hzv_patienten' => 1500, 'e.AOK_BY_HZV' => 700, 'e.BKK_BY_HZV' => 200] + Angaben::quartal($q)); }
    $leute = aw_gross_verzeichnis("$ordner/patienten", $n); Termine::speichern($k, true, []); aw_gross_lieferung($k, $leute);
    // Bögen und Kalendertermine
    $e = 0; foreach (range(3, $n - 1, 15) as $i) { file_put_contents(Bogenangaben::$austausch . '/' . sprintf('%016x', $i) . '.json', json_encode(['format' => 1, 'nummer' => aw_gross_nr($i), 'tag' => Quartal::beginn(Quartal::laufend()), 'checkup' => '2024-05', 'haut' => 'nie', 'vorarzt' => 'nein'])); $e++; }
    file_put_contents(Bogenangaben::$austausch . '/gewuenscht', ''); while (Bogenangaben::holen($k, true) > 0); Patienten::rechnen($k);
    $t = []; foreach (range(0, $n - 1, 4) as $i) $t[aw_gross_nr($i)] = (new DateTimeImmutable(Quartal::heute()))->modify('+' . (1 + $i % 70) . ' days')->format('Y-m-d'); file_put_contents(Termine::$austausch . '/termine.json', json_encode(['format' => 1, 'zeit' => Quartal::jetzt(), 'termine' => $t])); Termine::zuruecksetzen();
    return $leute;
}
