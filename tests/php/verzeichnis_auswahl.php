<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Welche Patienten der Abgleich mitbringt (Patientenauswahl): Wahl speichern, Weg zum Agent, älterer Agent, Vorschau, Schutzgrenzen, Altpatienten entfernen. Alles erfunden.
require __DIR__ . '/verbindungen_hilfe.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Besuchsdaten, Hausbesuche, Huelle, Kontaktliste, Patientenauswahl, Recall, Request, Response, Starter, Verzeichnis, VerzeichnisLieferung, Web, Zeiten};

[$env, $con] = con_env();
(new \Praxisherz\Core\Arbeitsplaetze($env->db))->annahme(true);   // neue PCs ohne Rückfrage (die Freigabe prüft pc_freigabe.php)
$st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $env->dir . '/server.crt');
[$b] = admin_browser($env);
$web = static fn(string $ip): Web => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $ip), $env->passkeys, $env->modules, $env->audit, static fn(string $u) => '<svg/>', null, null, $con, null, null, null, null, null, null, $st);
$b->web = static fn(): Web => $web($b->ip);
Web::$clientDist = $env->dir . '/dist'; mkdir(Web::$clientDist); file_put_contents(Web::$clientDist . '/VERSION', "2.31.0\n"); file_put_contents(Web::$clientDist . '/SHA256SUMS', '');
$agent = static fn(string $pfad, array $json, string $token, ?string $zert = null): Response =>
    $web('192.0.2.50')->handle(new Request('POST', $pfad, [], [], [], ['host' => 'praxisherz.example.org' . ($zert === null ? '' : ':8444'), 'authorization' => 'Bearer ' . $token], '192.0.2.50', (string)json_encode($json), $zert));
$server = json_decode($agent('/agent/anmelden', ['rechner' => 'T2MED-SERVER', 'system' => 'windows'], $st->key())->body, true);
exec('openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -keyout ' . escapeshellarg("$env->dir/a.key") . ' -out ' . escapeshellarg("$env->dir/a.crt") . ' -subj /CN=Praxisherz-Agent -days 2 2>/dev/null');
$server['zert'] = rawurlencode((string)file_get_contents("$env->dir/a.crt")); $agent('/agent/zertifikat', [], $server['token'], $server['zert']);
$sagt = static function (array $json) use ($agent, $server): array { $r = $agent('/agent/verzeichnis', $json, $server['token'], $server['zert']); check($r->status === 200, 'HTTP ' . $r->status . ': ' . $r->body); return json_decode($r->body, true); };
$weg = static fn(): ?array => json_decode($agent('/agent/abholen', ['version' => '2.31.0'], $server['token'], $server['zert'])->body, true)['verzeichnis'] ?? null;
$schalter = static fn(array $p): Response => $b->post('/verwaltung/t2med/verzeichnis', $p);
$seite = static fn(): string => $b->get('/verwaltung/t2med?reiter=auswertung')->body;
$stand = static fn(string $k): ?array => json_decode((string)$env->db->setting('verzeichnis.sicherung.' . $k), true);
$da = static fn(): array => array_map(strval(...), array_column(iterator_to_array(Verzeichnis::allePatienten() ?? []), 'nummer'));
$rid = static fn(string $nr): int => (int)Verzeichnis::zuNummern([$nr])[$nr]['rid'];
$nr = 0;
/** Wie der Agent: fragen, verschlüsseln, schicken. $kann = was er kennt, $von Teile */
$liefern = static function (array $d, array $kann = ['auswahl'], int $von = 1, ?callable $dazwischen = null) use ($sagt, $weg, &$nr): array {
    $a = $sagt(['action' => 'bereit', 'zuordnung' => $d['zuordnung'], 'sicherung' => hash('sha256', 'sicherung' . ++$nr), 'stand' => $d['stand'], 'marke' => $weg()['marke']] + ($kann ? ['kann' => $kann] : []));
    if (!$a['weiter']) return $a;
    if ($dazwischen) $dazwischen();
    $je = array_chunk($d['patienten'], max(1, (int)ceil(count($d['patienten']) / $von))); $erst = array_intersect_key($d, ['kuerzel' => 1]);
    foreach (range(1, $von) as $i) {
        $teil = ['nr' => $i, 'von' => $von, 'patienten' => $je[$i - 1] ?? []] + ($i === 1 ? $d : array_diff_key($d, $erst));
        $pk = base64_decode(strtr($a['schluessel'], '-_', '+/')); $g = random_bytes(32); $epk = sodium_crypto_scalarmult_base($g); $iv = random_bytes(12);
        $k = hash_hkdf('sha256', sodium_crypto_scalarmult($g, $pk), 32, Huelle::INFO, $epk . $pk);
        $ct = openssl_encrypt((string)gzencode((string)json_encode($teil)), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag, Huelle::INFO . "|{$a['platz']}|{$a['lauf']}|verzeichnis|$i|$von");
        $o = $sagt(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => $i, 'von' => $von, 'paket' => array_map(static fn(string $x): string => rtrim(strtr(base64_encode($x), '+/', '-_'), '='), ['epk' => $epk, 'iv' => $iv, 'ct' => $ct . $tag])]);
        if (!$o['ok']) break;
    }
    return $o;
};
$kopf = array_diff_key(json_decode((string)file_get_contents(__DIR__ . '/t2med-verzeichnis.json'), true), ['patienten' => 1, 'nr' => 1, 'von' => 1, 'pins' => 1, 'pinwahl' => 1]);
$mensch = static fn(int $n): array => ['nr' => (string)$n, 'vorname' => 'Test' . $n, 'nachname' => 'Probe', 'geburt' => '1950-01-01', 'versicherung' => 'gesetzlich'];
$lieferung = static fn(array $nummern, ?array $auswahl = null): array => $kopf + ($auswahl ? ['auswahl' => $auswahl + ['seit' => '', 'aerzte' => [], 'alle' => 100, 'weg' => 100 - count($nummern), 'ohne' => 0, 'trotzdem' => 0, 'termine' => true]] : []) + ['patienten' => array_map($mensch, $nummern)];
$uebernehmen = static fn(array $mehr = []): Response => $schalter(['aktion' => 'uebernehmen', 'lauf' => $stand('lauf')['lauf'], 'wahl' => 'offen'] + $mehr);
$alle = range(3000, 3099); $neue = range(3050, 3099);

// ---- Schon vor dem Einschalten wählbar, damit nie alle kommen; ab Werk alle
check(str_contains($seite(), 'Welche Patienten?') && str_contains($seite(), 'value="alle" checked') && !str_contains($seite(), 'Nach Ärzten auswählen</button>'), 'ab Werk alle, Ärzte erst nach dem Einschalten');
check($schalter(['aktion' => 'auswahl', 'patienten' => 'ziffer', 'seit' => '2024-01-01'])->status === 303 && $stand('auswahl')['seit'] === '2024-01-01' && $weg() === null, 'vor dem Einschalten');
check($schalter(['aktion' => 'auswahl-liste'])->status === 422, 'Ärzte zählen nur eingeschaltet');
$schalter(['aktion' => 'an', 'gelesen' => '1', 'pc' => $server['id']]);
check($weg()['auswahl'] === ['an' => true, 'seit' => '2024-01-01', 'aerzte' => [], 'liste' => false], 'Wahl kommt mit dem Weg: ' . json_encode($weg()));
check($schalter(['aktion' => 'auswahl', 'patienten' => 'alle', 'seit' => '2024-01-01'])->status === 303 && !array_key_exists('auswahl', $weg()) && ($stand('auswahl') ?? []) === [], 'wieder alle: Feld fehlt, wie bisher');

// ---- Falsches
foreach ([['seit' => '2024-02-30'], ['seit' => 'gestern'], ['seit' => date('Y-m-d', time() + 2 * 86400)], ['aerzte' => ['AB']], ['aerzte' => ['Erika Mustermann']]] as $p) check($schalter(['aktion' => 'auswahl', 'patienten' => 'ziffer'] + $p)->status === 422 && ($stand('auswahl') ?? []) === [], 'abgelehnt: ' . json_encode($p));
check($schalter(['aktion' => 'auswahl', 'patienten' => 'ziffer', 'seit' => Zeiten::heute()])->status === 303, 'heute geht'); $schalter(['aktion' => 'auswahl', 'patienten' => 'alle']);

// ---- Ohne Auswahl wie bisher, auch mit einem älteren Agent. Danach stehen 100 im Verzeichnis
check($liefern($lieferung($alle), [])['ok'] === true && $uebernehmen(['nacht' => '1'])->status === 303 && count($da()) === 100, 'alle übernommen');
check(!array_key_exists('wahl', $stand('grund')) && !array_key_exists('alt', $stand('letzte')['zahlen']) && glob(Verzeichnis::$ordner . '/abgleich/altpat*') === [], 'ohne Auswahl keine Spur davon');

// ---- Kürzel nur auf Nachfrage, einmal
$liefern($lieferung($alle) + ['kuerzel' => [['a' => 'XY', 'n' => 9]]]); check($stand('kuerzel') === null, 'nicht gefragt, nicht gemerkt');
$m = $weg()['marke']; check($schalter(['aktion' => 'auswahl-liste'])->status === 303 && $weg()['auswahl'] === ['an' => false, 'seit' => '', 'aerzte' => [], 'liste' => true] && $weg()['marke'] !== $m, 'nach Kürzeln fragen');
check(str_contains($seite(), 'nach dem nächsten Lesen'), 'wartet auf die Liste');
$liefern($lieferung($alle) + ['kuerzel' => [['a' => 'AB', 'n' => 60], ['a' => 'CD', 'n' => 40], ['a' => '-', 'n' => 5]]], von: 2);
check(array_column($stand('kuerzel')['liste'], 'n', 'a') === ['AB' => 60, 'CD' => 40, '-' => 5] && !array_key_exists('auswahl', $weg()), 'Kürzel gemerkt, danach nicht mehr gefragt');
$h = $seite(); check(str_contains($h, 'value="AB"> AB') && str_contains($h, 'ohne gültiges Kürzel') && !str_contains($h, 'Altpatienten im Verzeichnis'), 'Kürzel zum Ankreuzen');

// Ließ sich nichts zählen (leere Liste), ist die Nachfrage erledigt und das Verzeichnis trotzdem da
$vorher = $stand('kuerzel'); $schalter(['aktion' => 'auswahl-liste']); check($liefern($lieferung($alle) + ['kuerzel' => []])['ok'] === true && !array_key_exists('auswahl', $weg()) && str_contains($seite(), 'ließ sich kein Arzt zählen'), 'nichts zu zählen');
$schalter(['aktion' => 'auswahl-liste']); $liefern($lieferung($alle) + ['kuerzel' => $vorher['liste']]);

// ---- Wahl speichern: neue Marke, ein laufendes Lesen nach der alten Wahl gilt nicht
$m = $weg()['marke'];
check($schalter(['aktion' => 'auswahl', 'patienten' => 'ziffer', 'seit' => '2024-01-01', 'aerzte' => ['CD', 'AB']])->status === 303 && $weg()['auswahl']['aerzte'] === ['AB', 'CD'] && $weg()['marke'] !== $m, 'Datum und Ärzte');
$m = $weg()['marke']; $schalter(['aktion' => 'auswahl', 'patienten' => 'ziffer', 'seit' => '2024-01-01', 'aerzte' => ['AB', 'CD']]); check($weg()['marke'] === $m, 'unverändert liest nicht neu');
$wahl = ['seit' => '2024-01-01', 'aerzte' => ['AB', 'CD'], 'ohne' => 7, 'trotzdem' => 3];
check($liefern($lieferung($alle))['ok'] === false && $stand('fehler')['grund'] === 'wahl' && $stand('lauf') === null && count($da()) === 100, 'alle geliefert, obwohl gewählt: verworfen');
check($liefern($lieferung($neue, ['seit' => ''] + $wahl))['ok'] === false, 'andere Wahl: verworfen');
check($liefern($lieferung($neue, $wahl), von: 2, dazwischen: fn() => $schalter(['aktion' => 'auswahl', 'patienten' => 'ziffer', 'seit' => '2024-01-01']))['ok'] === false && $stand('lauf') === null, 'Wahl während des Lesens geändert');
$schalter(['aktion' => 'auswahl', 'patienten' => 'ziffer', 'seit' => '2024-01-01', 'aerzte' => ['AB', 'CD']]);

// ---- Älterer Agent: ließe niemanden aus, also nichts annehmen; nach der Aktualisierung geht es weiter
check($liefern($lieferung($alle), [])['weiter'] === false && $stand('fehler')['grund'] === 'agent' && str_contains($seite(), 'zu alt, um Patienten auszulassen') && count($da()) === 100, 'älterer Agent'); $nr--;
check($sagt(['action' => 'abbruch', 'grund' => 'werte'])['ok'] === true && $agent('/agent/verzeichnis', ['action' => 'abbruch', 'grund' => 'agent'], $server['token'], $server['zert'])->status === 400, 'eigene Gründe nimmt niemand von außen');

// ---- Neue Wahl: jede Nacht von selbst ist an, gefragt wird einmal – aber nicht wegen „weniger“ oder „fehlende“
check($liefern($lieferung($neue, $wahl))['ok'] === true && $stand('lauf')['stopp'] === ['wahl'] && count($da()) === 100, 'gefragt: ' . json_encode($stand('lauf')));
$h = $seite();
foreach (['welche Patienten mitkommen', 'Altpatienten ausgelassen', 'davon 7 ganz ohne Abrechnungsziffer', 'ohne passende Ziffer trotzdem dabei', 'künftiger Termin', 'seit 01.01.2024 von AB, CD', 'kommen aber nicht mehr mit'] as $t) check(str_contains($h, $t), "Vorschau: $t");
check(!str_contains($h, 'name="fehlende"') && !str_contains($h, 'deutlich weniger'), 'kein Entfernen über die Vorschau');
check($uebernehmen(['fehlende' => '1'])->status === 303 && count($da()) === 100 && $stand('letzte')['zahlen']['alt'] === 50 && str_contains($seite(), '50 Altpatienten ausgelassen'), 'niemand von selbst entfernt, auch nicht mit dem alten Kästchen');
$datei = Verzeichnis::$ordner . '/abgleich/altpatienten';
check(is_file($datei) && (fileperms($datei) & 0777) === 0600 && !str_contains((string)file_get_contents($datei), '3001'), 'Liste verschlüsselt');

// ---- Unveränderte Wahl: von selbst, ohne Frage und ohne die Liste neu zu schreiben; die Grenzen gelten weiter, auch mit der Regel „entfernen“
Verzeichnis::regelnSpeichern(['fehlende' => 'entfernen'] + Verzeichnis::regeln());
touch($datei, 1000); clearstatcache(); $liefern($lieferung([...$neue, 3001], $wahl)); clearstatcache();
check($stand('lauf') === null && $stand('letzte')['zahlen']['zeilen'] === 51 && count($da()) === 100, 'nachts von selbst: ' . json_encode($stand('lauf')));
check(($n = $env->db->one("SELECT group_concat(key || value) AS x FROM settings WHERE key LIKE 'verzeichnis.sicherung%'")) && !preg_match('/30\d\d"/', $n['x']), 'Einstellungen ohne Nummern');
touch($datei, 1000); $liefern($lieferung([...$neue, 3001], $wahl)); clearstatcache(); check(filemtime($datei) === 1000, 'gleiche Liste nicht neu geschrieben');
$liefern($lieferung(range(3050, 3075), $wahl)); check(in_array('weniger', $stand('lauf')['stopp'], true) && in_array('fehlende', $stand('lauf')['stopp'], true) && !in_array('wahl', $stand('lauf')['stopp'], true), 'plötzlich halb so viele: ' . json_encode($stand('lauf')['stopp']));
$liefern($lieferung([...$neue, 3001], ['alle' => 60, 'weg' => 9] + $wahl)); check($stand('lauf')['stopp'] === ['weniger'], 'die Sicherung selbst ist kleiner geworden: ' . json_encode($stand('lauf')['stopp']));
$schalter(['aktion' => 'verwerfen']); $liefern($lieferung($neue, $wahl)); check($stand('lauf') === null, 'wieder normal');

// ---- Altpatienten entfernen: nur, woran nichts hängt
$besuch = static fn(): Besuchsdaten => (new Hausbesuche($env->db, new Zeiten($env->db), $env->dir))->daten();
$p = static fn(string $sql) => (new PDO('sqlite:' . Verzeichnis::$ordner . '/patienten.sqlite'))->exec($sql);
$setz = static fn(int $n, string $was) => $p("UPDATE patienten SET $was WHERE nummer = '$n'");
$setz(3000, 'hand = 1'); $setz(3001, "handy = '+4915100000001'"); $setz(3002, "einw = 'nein'"); $setz(3003, "rechnung = 'post'"); $setz(3004, 'heim = 7'); $setz(3005, "weg = 'hand'"); $setz(3006, "quelle = 'hand'"); $setz(3007, 'geprueft = 1');
Verzeichnis::notizSpeichern($rid('3008'), 'Zettel', 'Test'); Verzeichnis::anschriftSetzen($rid('3009'), "Musterweg 1\n00000 Musterstadt", 'Test'); Verzeichnis::versicherungSetzen($rid('3010'), 'privat', 'Test');
$recall = new Recall($env->db, new Zeiten($env->db), $env->dir); $recall->vormerken($rid('3011'), (int)array_key_first($recall->anlaesse()), '01.03.' . ((int)date('Y') + 1), 'Test');
$besuch()->speichern($rid('3012'), ['klingel' => 'Musterklingel'], 'Test');
new Kontaktliste($env->db, $env->dir); (new PDO('sqlite:' . $env->dir . '/kontaktliste.sqlite'))->exec('INSERT INTO punkte (rid, text, zeit, geaendert) VALUES (' . $rid('3013') . ", 'Rückruf', 1, 1)");
$setz(3014, "handy = ''"); $besuch()->ausSicherung([$rid('3014') => ['chronisch' => 1, 'pflegegrad' => 1, 'hzv_stand' => 'vertretung', 'hzv_quartal' => '2026-4', 'hzv_name' => 'AOK_XX_HZV']], 'T2med-Sicherung');      // kommt alles aus T2med: hält nicht
$besuch()->speichern($rid('3015'), ['pflegegrad' => 1], 'Test');
$h = $seite(); check(str_contains($h, '49 Patienten stehen') && str_contains($h, '14 davon bleiben') && str_contains($h, 'data-loeschen="35 Altpatienten entfernen?"'), 'Zahlen vor dem Entfernen (3006 zählt nicht mehr als aus T2med)' . (preg_match('/\S+ Patienten stehen.{0,900}/s', $h, $t) ? strip_tags($t[0]) : ''));
$g = $stand('grund')['fehlen'];
check($schalter(['aktion' => 'altpatienten'])->status === 303 && $da() === array_map(strval(...), [...range(3000, 3013), 3015, ...$neue]), 'entfernt: ' . implode(' ', array_slice($da(), 0, 20)));
check($stand('grund')['fehlen'] === $g - 35 && $besuch()->patient(1)['klingel'] === '' && str_contains($seite(), '14 davon bleiben') && !str_contains($seite(), 'aus dem Verzeichnis entfernen</button>'), 'danach nichts mehr zu entfernen');
check($schalter(['aktion' => 'altpatienten'])->status === 303 && count($da()) === 65, 'noch einmal ändert nichts');
// Eine nicht lesbare Datei: im Zweifel niemanden entfernen
$liefern($lieferung(array_slice($neue, 1), $wahl)); file_put_contents($env->dir . '/kaputt.sqlite', str_repeat('keine Datenbank ', 100));
check($schalter(['aktion' => 'altpatienten'])->status === 422 && count($da()) === 65 && str_contains($seite(), 'kann gerade nicht prüfen'), 'unlesbar: niemand entfernt'); unlink($env->dir . '/kaputt.sqlite');

// ---- Kommt einer wieder, ist er von selbst da und kein Altpatient mehr
check(!in_array('3020', $da(), true), 'war entfernt'); $liefern($lieferung([...$neue, 3020], $wahl)); check($stand('lauf') === null && in_array('3020', $da(), true), 'mit neuer Leistung wieder da');

// ---- Zurück auf alle: wieder eine Frage, die Liste ist weg. Leere Auswahl ist erlaubt, eine leere Lieferung nicht
$schalter(['aktion' => 'auswahl', 'patienten' => 'alle']); check(!is_file($datei) && !str_contains($seite(), 'Altpatienten im Verzeichnis'), 'Liste weg');
$liefern($lieferung($alle)); check($stand('lauf')['stopp'] === ['wahl'], 'wieder alle: gefragt, aber nicht wegen vieler Neuer: ' . json_encode($stand('lauf')['stopp']));
check($liefern($lieferung([]))['ok'] === false, 'leer ohne Auswahl');
$schalter(['aktion' => 'auswahl', 'patienten' => 'ziffer', 'aerzte' => ['-']]); check($liefern($lieferung([], ['aerzte' => ['-']]))['ok'] === true && $stand('lauf')['stopp'] === ['wahl'], 'Auswahl trifft niemanden: Vorschau');
foreach ([['weg' => 99], ['alle' => 100, 'weg' => 100, 'trotzdem' => 1], ['ohne' => 101], ['seit' => '2024-02-30']] as $x) { try { VerzeichnisLieferung::lesen((string)json_encode(['nr' => 1, 'von' => 1] + $lieferung([], $x))); VerzeichnisLieferung::zusammen([VerzeichnisLieferung::lesen((string)json_encode(['nr' => 1, 'von' => 1] + $lieferung([], $x)))]); check(false, 'widersprüchlich: ' . json_encode($x)); } catch (InvalidArgumentException) {} }

// ---- Ausschalten: Kürzel und Liste weg, die Wahl bleibt (sonst kämen nach dem nächsten Einschalten alle)
$schalter(['aktion' => 'aus']); check($stand('kuerzel') === null && !is_file($datei) && $stand('auswahl')['an'] === true && str_contains($seite(), 'ohne gültiges Kürzel'), 'ausgeschaltet');
$log = implode('', preg_grep('/verzeichnis-abgleich/', file($env->audit->path())) ?: []);
check(str_contains($log, 'Altpatienten entfernt: 35') && !preg_match('/Probe|Test\d|\b30\d\d\b/', $log), 'Protokoll nur mit Zahlen');
echo "verzeichnis_auswahl.php: alles in Ordnung\n";
