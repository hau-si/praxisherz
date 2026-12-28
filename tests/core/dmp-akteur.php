<?php
declare(strict_types=1);
// Nur für tests/core/test_dmp_durchspiel.py: was Menschen anklicken (Praxis und Patient) und die nachgestellte Homepage. Aufruf: dmp-akteur.php <Befehl> <JSON>; Antwort als JSON.
// Ordner, Uhr und Modulobjekt stellt dmp-uhr.php ein. Alles dazwischen rechnen die echten Klassen. Nur erfundene Daten.
use Praxisherz\Core\{Database, Recall, Texte, Verzeichnis, Zeiten};
use PraxisherzAuswertung\{DmpDaten, DmpEinladung, Einst, Empfang, Patienten, Quartal};
use PraxisherzFragebogen\{Boegen, Einladungen, Postfach, Umschlag};
use PraxisherzKalender\{Aktionen, Mehrere, Online, OnlineArten, TagAnsicht, Terminarten, Zeit};

$in = (array)json_decode($argv[2] ?? '{}', true); $o = (string)getenv('SPIEL_ORDNER');
$kern = static function (): array { $d = getenv('SPIEL_ORDNER') . '/var/lib/praxisherz/core'; $db = new Database($d); $db->migrate(); $z = new Zeiten($db); return [$db, $z, new Recall($db, $z, $d, Recall::praxis($db, 'Praxis Beispiel'))]; };
$lies = static fn(string $sql, string $datei, array $w = []): array => (static function () use ($sql, $datei, $w): array { $p = new PDO("sqlite:$datei", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); $s = $p->prepare($sql); $s->execute($w); return $s->fetchAll(); })();
$aus = match ($argv[1]) {
    // ---- Basis
    'verzeichnis' => (static function () use ($in, $kern): array {
        [$db, $z] = $kern(); $z->wocheSpeichern(array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12, 14-17'), []);
        foreach ($in['leute'] as $p) { $r = Verzeichnis::speichern(0, array_diff_key($p, ['einw' => 1]), 'patient', 'Test'); if ($p['einw'] ?? true) Verzeichnis::einwilligungSetzen($r, 'ja', 'muendlich', 'Test', null, 'erinnerung'); }
        return ['zeiten' => $z->paket('Praxis Beispiel'), 'texte' => (new Texte($db))->paket('Praxis Beispiel', '030 23125100')];
    })(),
    'recall-schicken' => (static function () use ($kern): array { [, , $r] = $kern(); $n = 0; foreach ($r->anlaesse() as $id => $a) if ($a['quelle'] === 'dmp') $n += $r->schicken((int)$id, 'Carla Muster'); return ['n' => $n]; })(),
    'recall-stand' => (static function () use ($kern, $lies): array {
        [, , $r] = $kern(); $l = $lies('SELECT * FROM posten ORDER BY id', getenv('SPIEL_ORDNER') . '/var/lib/praxisherz/core/recall.sqlite'); foreach ($l as &$x) $x['nummer'] = (string)(Verzeichnis::eintrag((int)$x['rid'])['nummer'] ?? '');
        unset($x); $a = []; foreach ($r->anlaesse() as $id => $y) if ($y['quelle'] === 'dmp') foreach ($r->liste((int)$id, 'anrufen') as $x) $a[] = (string)(Verzeichnis::eintrag((int)$x['rid'])['nummer'] ?? '');
        return ['posten' => $l, 'anrufen' => $a];
    })(),
    // ---- Auswertung
    'lieferung' => (static function () use ($in): array {
        require_once dirname(__DIR__, 2) . '/modules/auswertung/tests/beispiel-dmp.php';
        $k = aw_modul(); Einst::fachSetzen('hausarzt'); Einst::setzen('land', ['id' => 'BY', 'name' => 'Bayern']); $basis = ['marke' => '', 'hinweise' => '0123456789abcdef', 'rechnungen' => '', 'hinweise_neu' => false]; $kann = ['dmp2'];
        $a = Empfang::antwort($k, $basis['hinweise'], $basis, ['action' => 'bereit', 'lieferung' => 'hinweise', 'zuordnung' => str_repeat('a', 16), 'sicherung' => hash('sha256', $in['tag']), 'stand' => $in['tag'] . 'T18:00:00Z', 'marke' => '', 'kann' => $kann]);
        $leute = []; foreach ($in['leute'] as $nr => $p) $leute[] = aw_pat((string)$nr, array_map(static fn(string $x): array => aw_doku($x, $p['q']), $p['programme']));
        foreach (aw_lieferung($leute, $in['tag'] . 'T18:00:00Z', 1, str_repeat('a', 16), ['dmp2' => AW_KANN], $kann) as $i => $t) $b = Empfang::antwort($k, $basis['hinweise'], $basis, ['action' => 'teil', 'lieferung' => 'hinweise', 'lauf' => $a['lauf'], 'nr' => $i + 1, 'von' => 1, 'paket' => aw_packen($t, $a, $i + 1, 1)]);
        return $b;
    })(),
    'einladen' => (static function () use ($in): array { $k = aw_modul(); $u = ''; $t = DmpEinladung::schicken($k, array_map(static fn(string $n): string => (string)Patienten::zurNummer($k, $n), $in['nummern']), $in['ziel'] ?? 'beide', 'Carla Muster', $in['quartal'] ?? '', uebergabe: $u); return ['text' => $t, 'u' => $u]; })(),
    'zurueck' => ['n' => DmpEinladung::allesZurueck(aw_modul(), $in['u'], 'Carla Muster')],
    'dmp' => (static function (): array { $d = DmpDaten::alle(aw_modul()); return ['quartal' => Quartal::laufend(), 'zeilen' => array_column($d['zeilen'], null, 'nr'), 'zuordnung' => DmpEinladung::zuordnung()]; })(),
    'dmp-seite' => ['html' => PraxisherzAuswertung\DmpAnsicht::seite(aw_modul(), $in)],
    // ---- Kalender
    'terminarten' => (static function () use ($in): array {
        $k = kal_modul(); $woche = array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-9'); Terminarten::zeitenSpeichern($k, 'akut', $woche);
        Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'x'); $o = [];
        foreach ($in['arten'] as [$name, $zeit, $link]) {
            $o[$name] = Terminarten::speichern($k, '', ['name' => $name, 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $o[$name], array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], $zeit));
            if ($link) OnlineArten::speichern($k, $o[$name], ['online' => 'link', 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '50', 'gesperrt' => '1'], 'x');
        }
        return $o;
    })(),
    'online' => (static function (): array { Online::schritt(kal_modul()); return []; })(),
    'vergeben' => (static function () use ($in): array {
        $m = Aktionen::tun(kal_modul(), $in['mehr'] + ['aktion' => 'vergeben', 'einschieben' => '1', 'terminart' => $in['art'], 'beginn' => (string)Zeit::punkt($in['tag'], $in['minute']), 'patient' => $in['patient'], 'kennung' => bin2hex(random_bytes(16))], 'carla', 'Carla Muster'); return ['text' => $m[0]];
    })(),
    'tag' => ['html' => (static function () use ($in): string { PraxisherzKalender\Ansicht::$r = ['kalender' => true, 'einstellen' => true]; PraxisherzKalender\Ansicht::$csrf = 'x'; return TagAnsicht::seite(kal_modul(), $in['tag']); })()],
    'kalender-stand' => (static function () use ($o, $lies): array { $d = "$o/var/lib/praxisherz/kalender/kalender.db"; return ['termine' => $lies('SELECT id, terminart, tag, stand, quelle, person FROM termine ORDER BY id', $d), 'boegen' => $lies('SELECT * FROM terminboegen', $d), 'links' => $lies('SELECT id, terminart, stand, person FROM terminlinks', $d), 'einladungen' => $lies('SELECT * FROM einladungen', $d)]; })(),
    // ---- Fragebogen
    'boegen-an' => (static function () use ($in): array { $k = fb_modul(); Postfach::einrichten($k, 'https://bogen.example.org', $in['geheim']); $o = []; foreach (Boegen::alle() as $b) if (in_array($b['muster'], $in['muster'], true)) { Boegen::einschalten((int)$b['id'], true, 'Test'); $o[$b['muster']] = (int)$b['id']; } return $o; })(),
    'boegen-stand' => ['einladungen' => $lies('SELECT id, titel, status, gruppe, teile, geb_ok, telefon FROM einladungen ORDER BY rowid', "$o/var/lib/praxisherz/fragebogen/fragebogen.db")],
    // ---- Patient: öffnet den Link zum Fragebogen aus der Nachricht, füllt aus und schickt ab
    'ausfuellen' => (static function () use ($in): array {
        $frage = static function (string $pfad, array $d): array { $c = curl_init(getenv('SPIEL_BRIEFKASTEN') . $pfad); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($d), CURLOPT_HTTPHEADER => ['Content-Type: application/json', ...(isset($d['paket']) ? ['X-Test-Zeit: ' . (time() + (int)getenv('SPIEL_UHR') + 20)] : [])]]); $r = json_decode((string)curl_exec($c), true); return (array)$r + ['http' => curl_getinfo($c, CURLINFO_RESPONSE_CODE)]; };
        if (preg_match('~/f/([A-Za-z0-9_-]{22})#([A-Za-z0-9_-]+)~', $in['link'], $m) !== 1) return ['fehler' => 'Link'];
        $a = $frage("/f/$m[1]/oeffnen", ['code' => '']); if (!isset($a['paket'])) return $a;
        $b = Umschlag::oeffnen($a['paket'], $m[2], $m[1], $in['geburt']) + $a; $antworten = [];
        foreach ($b['bogen']['bausteine'] as $x) if (($w = match ($x['typ']) { 'text', 'textlang' => 'Beispielantwort', 'janein' => 'nein', 'auswahl' => 0, 'mehrfach' => [0], 'zahl' => '80', default => null }) !== null) $antworten[$x['id']] = $w;
        $js = 'require(process.argv[1].replace("formular.js", "pq.js")); const f = require(process.argv[1]); (async () => { const zahl = await f.rechnen(process.argv[2], +process.argv[3]); const paket = await f.verschluesseln(JSON.parse(process.argv[4]), process.argv[5], process.argv[6]); process.stdout.write(JSON.stringify({zahl, paket})); })();';
        $p = proc_open(['node', '-e', $js, dirname(__DIR__, 2) . '/briefkasten/public/formular.js', $b['ticket'], (string)$b['bits'], json_encode(['v' => 1, 'id' => $m[1], 'geburtsdatum' => $in['geburt'], 'antworten' => $antworten]), $b['schluessel'], $m[1]], [1 => ['pipe', 'w']], $r); $c = json_decode((string)stream_get_contents($r[1]), true); proc_close($p);
        return $frage("/f/$m[1]/senden", ['ticket' => $b['ticket'], 'zahl' => $c['zahl'], 'webseite' => '', 'paket' => $c['paket']]) + ['titel' => $b['bogen']['titel'] ?? $b['titel'] ?? '', 'bausteine' => $b['bogen']['bausteine']];
    })(),
    // ---- Homepage mit Plugin, nachgestellt: übernimmt soll.json, meldet ist.json; mit „link“ bucht der Patient die erste Zeit im Zeitraum
    'homepage' => (static function () use ($in, $o): array {
        $ordner = Online::$austausch; $s = (array)json_decode((string)@file_get_contents("$ordner/soll.json"), true); if (!$s) return []; $wp = json_decode((string)@file_get_contents("$o/homepage.json"), true) ?: []; $jetzt = time() + (int)getenv('SPIEL_UHR');
        $wp = array_diff_key($wp, array_flip($s['frei'])); $text = '';
        $legen = static function (string $datei, array $d): void { file_put_contents("$datei.neu", (string)json_encode($d)); chmod("$datei.neu", 0660); rename("$datei.neu", $datei); };
        if (isset($in['link'])) {
            $h = hash('sha256', hash('sha256', 'praxisherz-terminlink-v1|' . $in['link'])); $z = array_values(array_filter($s['links'] ?? [], static fn(array $x): bool => $x['h'] === $h && $x['bis'] > $jetzt))[0] ?? null; if ($z === null) return ['fehler' => 'Der Link gilt nicht.'];
            $l = []; foreach ($s['arten'] as $a) if ($a['nr'] === $z['nr']) foreach ($a['angebot'] as $x) if ($x['beginn'] >= $z['ab'] && $x['beginn'] < ($z['ende'] ?? PHP_INT_MAX) && date('Y-m-d', $x['beginn']) >= ($in['ab'] ?? '')) $l[$x['beginn']] = $x['platz'];
            if (!$l) return ['fehler' => 'Keine Zeit frei.']; ksort($l); $platz = (string)reset($l); $b = bin2hex(random_bytes(16)); $wp[$b] = $platz; $text = date('Y-m-d', (int)key($l)); if (!is_dir("$ordner/eingang")) { mkdir("$ordner/eingang"); chmod("$ordner/eingang", 0770); }
            $legen("$ordner/eingang/$b.json", ['format' => 1, 'buchung' => $b, 'platz' => $platz, 'eingang' => $jetzt, 'lesbar' => true, 'daten' => base64_encode(sodium_crypto_box_seal((string)json_encode(['art' => 'buchung', 'buchung' => $b, 'platz' => $platz, 'link' => $in['link'], 'einwilligung' => true]), (string)base64_decode($s['dienst'])))]);
        }
        file_put_contents("$o/homepage.json", json_encode($wp));
        $legen("$ordner/ist.json", ['ok' => true, 'meldung' => '', 'zeit' => $jetzt, 'folge' => $s['folge'], 'folge_dort' => $s['folge'], 'gilt_bis' => $jetzt + 900, 'buchungen' => array_map(static fn(string $b, string $p): array => ['buchung' => $b, 'platz' => $p], array_keys($wp), $wp), 'tabellen' => true, 'plugin' => $in['plugin'] ?? '0.23.0', 'zurueckgesetzt' => 0, 'adresse' => 'https://www.example.org']);
        return ['tag' => $text, 'soll' => $s];
    })(),
};
echo json_encode($aus, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
