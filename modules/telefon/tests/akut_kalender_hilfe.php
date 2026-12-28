<?php
declare(strict_types=1);
// Gehilfe von test_akut_kalender.py: das echte Modul Kalender und das echte Modul Telefon in einem Testordner. Nur erfundene Daten.
//   php akut_kalender_hilfe.php <Ordner> <was> [Angaben …]
// Der Kalender ist hier nicht nachgestellt: echte Datenbank, echter Dienst (lib/haken.php menue). Nachgestellt sind nur WordPress (kalender/tests/bote.php) und der Versand der SMS.
[, $dir, $was] = $argv;
$wurzel = dirname(__DIR__, 3);
putenv("PRAXISHERZ_KALENDER_TELEFON=$dir/austausch"); putenv("PRAXISHERZ_TELEFON_KALENDER=$dir/austausch"); putenv("PRAXISHERZ_KALENDER_HOMEPAGE=$dir/homepage"); putenv("PRAXISHERZ_AUSTAUSCH=$dir/dokumente");
putenv("PRAXISHERZ_KALENDER_PERSONAL=$dir/personal"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); putenv("PRAXISHERZ_PATIENTEN_MELDUNGEN=$dir/meldungen");
ini_set('error_log', "$dir/fehler.log");
require $wurzel . '/modules/kalender/tests/hilfe.php';                                                  // check(), verbinden(), uhr(), Zeiten der Woche; dazu Modulhilfe und Autoloader des Kalenders
require $wurzel . '/modules/kalender/tests/bote.php';
require $wurzel . '/modules/kalender/src/OnlineEingang.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzKalender\{Belegt, Frei, Menue, Oeffnung, Online, Speicher, Terminarten, Termine, Zeit};
use PraxisherzTelefon\{Akut, AkutAnsicht, Anlage, Kalendertermin, Vorgaenge};

Zeit::$jetzt = null;                                                                                    // die wirkliche Uhr, denn das Telefon benutzt sie auch
Speicher::$data = "$dir/kalender"; Anlage::$data = "$dir/telefon";
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
Vorgaenge::$austauschHomepage = Vorgaenge::$austauschDokumente = "$dir/dokumente"; PraxisherzTelefon\Wiedervorlage::$austausch = "$dir/tasks"; PraxisherzTelefon\Rueckfragen::$austausch = "$dir/personal";
$menue = rawurlencode((string)json_encode(['apps' => ['/telefon/' => 'Telefon', '/kalender/' => 'Kalender'], 'ids' => ['/telefon/' => 'telefon', '/kalender/' => 'kalender']]));
$m = static fn(string $id, string $rechte): PraxisherzModul => new PraxisherzModul($id, ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'PRAXISHERZ_MENUE' => $menue,
    'PRAXISHERZ_PRAXIS' => rawurlencode((string)json_encode(['name' => 'Praxis Dr. Beispiel']))], "$dir/verb", "$dir/schluessel");
$GLOBALS['kal_test_modul'] = $k = $m('kalender', 'kalender,absagen_alle,einstellen');
$GLOBALS['tf_test_modul'] = $t = $m('telefon', 'vorgaenge,patienten,waehlen');
$zeige = static function (mixed $x): void { echo json_encode($x, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n"; };
$bis = is_numeric($argv[3] ?? '') ? (float)$argv[3] : 0.0;                                              // homepage, team: Uhrzeit, bis zu der sie weitermachen

switch ($was) {
    case 'einrichten':                                                                                  // $argv[3] = Akutzeiten je Tag als JSON, $argv[4] = Höchstzahl der Anteile online ('' = aus)
        foreach (['austausch', 'homepage', 'ausgang', 'arbeitsplatz', 'kalender', 'schluessel', 'verb', 'patienten', 'meldungen', 'personal', 'dokumente', 'tasks', 'telefon'] as $o) @mkdir("$dir/$o", 0770);
        foreach (['kalender' => 'ab', 'telefon' => 'cd'] as $wer => $h) file_put_contents("$dir/schluessel/$wer.key", str_repeat($h, 32));
        verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]);
        copy("$dir/verb/kalender.json", "$dir/verb/telefon.json");
        zentral("$dir/patienten", static fn(string $v) => $v::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'nummer' => '4711', 'handy' => '0170 1234567'], 'patient'));
        Terminarten::zeitenSpeichern($k, 'akut', json_decode($argv[3], true));
        Vorgaenge::schluesselSicherstellen($t);
        if (($argv[4] ?? '') !== '') Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '0', 'vorlauf_min' => '15', 'homepage_anteil' => $argv[4], 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
        break;
    case 'schalter': $zeige(Menue::speichern($k, ($argv[3] === 'an' ? ['telefon' => '1'] : []) + ['gesperrt' => '1'], 'Carla Muster')); break;
    case 'weitere':                                                                                     // zweite Terminart anlegen und am Telefon einschalten; $argv[3] = Zeiten je Tag
        $a = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10, 'takt' => 10]);
        Terminarten::zeitenSpeichern($k, $a, json_decode($argv[3], true));
        Menue::speichern($k, ['telefon' => '1', 'gesperrt' => '1'], 'Carla Muster', $a);
        $zeige((int)((array)Terminarten::eine($a))['nr']); break;
    case 'arten': Akut::melden($t); $zeige([Akut::menue(), array_map(static fn(array $a): bool => Menue::gesprochen($a), Menue::arten())]); break;
    case 'zustand': Akut::melden($t); $zeige([Akut::zustand(), Menue::zustand($k)['text'], Menue::zustand($k)['art']]); break;
    case 'viele': $zeige(array_map(Menue::zuViele(...), json_decode((string)file_get_contents("$dir/listen.json"), true))); break;
    case 'dienst':                                                                                      // der Dienst, wie ihn systemd startet
        $argv = [$argv[0], 'menue'];
        require $wurzel . '/modules/kalender/lib/haken.php';
        break;
    case 'angebot':                                                                                     // alles, was von außen zu sehen ist: Homepage und freie Zeiten des Teams
        for ($i = 0; $i < 2; $i++) { Online::schritt($k); if (is_file("$dir/homepage/soll.json")) bote(); }
        $s = soll();
        $tage = PraxisherzKalender\OnlineAngebot::tage((array)Terminarten::eine('akut'), Oeffnung::paket($k));
        $zeige(['soll' => array_column($s['angebot'] ?? [], 'beginn'), 'frei' => array_combine($tage, array_map(static fn(string $tag): array => array_column(array_filter(Frei::tag('akut', $tag, Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['frei']), 'uhr'), $tage))]);
        break;
    case 'homepage':                                                                                    // Dienst für die Homepage und jemand, der dort bucht
        for ($n = $i = 0; microtime(true) < $bis; $i++) {
            Online::schritt($k); bote();
            if ($i % 3 === 0 && $wp['angebot']) {
                $z = $wp['angebot'][array_rand($wp['angebot'])]; $b = bin2hex(random_bytes(16));
                unset($wp['angebot'][$z['platz']]); $wp['buchungen'][$b] = $z['platz'];
                eingang($b, $z['platz'], ['buchung' => $b, 'platz' => $z['platz'], 'handy' => '+49170' . random_int(2000000, 2999999), 'nachname' => 'Web' . $n] + PATIENT); melden(); $n++;
            }
            usleep(random_int(20, 250) * 1000);
        }
        for ($i = 0; $i < 3; $i++) { Online::schritt($k); bote(); }
        $zeige($n); break;
    case 'team':                                                                                        // MFA, die immer die früheste freie Zeit vergibt – dieselbe, die auch das Telefon anbietet
        for ($n = $belegt = 0; microtime(true) < $bis;) {
            $frei = [];
            foreach (PraxisherzKalender\OnlineAngebot::tage((array)Terminarten::eine('akut'), $p = Oeffnung::paket($k)) as $tag) foreach (Frei::tag('akut', $tag, $p)['plaetze'] as $z) if ($z['frei'] || $z['grund'] === Frei::TELEFON) $frei[] = $z['beginn'];
            if ($frei) try { Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => $frei[random_int(0, min(3, count($frei) - 1))], 'patient' => ['nachname' => 'Team' . getmypid() . 'x' . $n]], 'Carla Muster'); $n++; } catch (Belegt) { $belegt++; }
            // Die festen Grenzen (10 Buchungen je halbe Stunde, 30 am Tag) prüft kalender/tests/menue.php; hier sollen viele zugleich buchen: ältere Buchungen gelten als von gestern
            Speicher::schreiben(static fn() => Speicher::tun("UPDATE menue SET zeit = zeit - 90000 WHERE stand = 'gebucht' AND zeit BETWEEN CAST(? AS INTEGER) AND CAST(? AS INTEGER)", [time() - 80000, time() - 5]));
            // Wen es mitten im Anruf hart trifft, der hält seine Zeiten bis zum Ablauf der Frist, und mehr als drei halten nie zugleich: hier zwölf Sekunden statt fünf Minuten
            Speicher::schreiben(static fn() => Speicher::tun("UPDATE menue SET bis = CAST(? AS INTEGER) WHERE stand = 'gehalten' AND zeit < CAST(? AS INTEGER)", [time() - 1, time() - 12]));
            usleep(random_int(300, 900) * 1000);
        }
        $zeige([$n, $belegt]); break;
    case 'sms':                                                                                         // Bestätigungen warten bis zu drei Minuten im gemeinsamen Takt; hier sind sie gleich fällig
        Speicher::schreiben(static fn() => Speicher::tun("UPDATE nachrichten SET ab = CAST(? AS INTEGER) WHERE stand = 'wartet' AND ab > 0", [time() - 1])); break;
    case 'bestand':                                                                                     // nach Ablauf aller Fristen: alles, woran sich ablesen lässt, ob der Bestand stimmt
        if (($argv[3] ?? '') === 'spaeter') { Zeit::$jetzt = time() + Menue::HALTEN + 1; Menue::abgelaufen(); Zeit::$jetzt = null; }
        $paket = Oeffnung::paket($k);
        $gebucht = Speicher::zeilen("SELECT t.id, t.terminart, t.beginn, t.ende, t.tag, t.stand, t.quelle, t.menue, t.eingeschoben, v.vorgang FROM termine t LEFT JOIN vorgaenge v ON v.termin = t.id ORDER BY t.id");
        $sicht = [];                                                                                    // Tagesseite, wie sie das Team sieht
        PraxisherzKalender\Ansicht::$r = ['kalender' => true];
        foreach (array_unique(array_column($gebucht, 'tag')) as $tag) $sicht[$tag] = array_column(array_filter(Termine::amTag($k, $tag), static fn(array $x): bool => $x['menue']), 'id');
        $klaeren = array_map('intval', array_column(array_filter(PraxisherzKalender\Klaeren::offen(), static fn(array $z): bool => $z['grund'] === 'telefon'), 'termin'));
        $zeige(['termine' => $gebucht, 'sicht' => $sicht, 'klaeren' => $klaeren,
            'ohne_kaestchen' => Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht' AND id NOT IN (SELECT termin FROM zellen WHERE termin IS NOT NULL)"),
            'gehalten' => Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten'"),
            'gesperrt' => Speicher::zahl("SELECT COUNT(*) FROM zellen WHERE termin IS NULL AND art = 'gesperrt'"),
            'menue_gebucht' => Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gebucht' AND termin IS NOT NULL"),
            'sms' => Speicher::zeilen("SELECT termin, art, stand, meldung FROM nachrichten ORDER BY id"), 'pruefung' => Speicher::zeile('PRAGMA integrity_check')]);
        break;
    case 'anliegen':                                                                                    // Seite des Telefons: Anrufe übernehmen, Stände des Kalenders einlesen
        Vorgaenge::liste($t, 'neu'); Kalendertermin::einsammeln($t);
        $o = [];
        foreach (['neu', 'offen', 'erledigt', 'papierkorb'] as $b) foreach (Vorgaenge::liste($t, $b) as $v) {
            $v = (array)Vorgaenge::eins($t, $v['id']);
            $o[$v['id']] = ['ort' => $v['ort'], 'art' => Vorgaenge::typText($v), 'akut' => Akut::marke($v['daten'] ?? null), 'termin' => Akut::termin($v['stand']), 'dringend' => $v['stand']['dringend'], 'ohne_namen' => Akut::ohneNamen($v),
                'kasten' => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', AkutAnsicht::kasten($v, Kalendertermin::pfad($t)))), ENT_QUOTES))), 'aufnahmen' => array_column(Vorgaenge::aufnahmen($v), 'feld')];
        }
        $zeige($o); break;
    case 'zuordnen': Vorgaenge::patientWaehlen($t, $argv[3], $argv[4]); break;
    case 'erledigt': Vorgaenge::abschliessen($t, $argv[3], 'erledigt', 0); break;
    case 'termin': $x = Termine::eins($k, (int)$argv[3]); $zeige($x ? ['patient' => $x['patient'], 'handy' => $x['handy'], 'handy_von' => $x['handy_von'], 'stand' => $x['stand'], 'uhr' => $x['uhr'], 'tag' => $x['tag'], 'au_fragen' => $x['au_fragen']] : null); break;
    case 'ausgang': $zeige(array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: [])); break;
    // Automatischer Anruf vor dem Termin (test_terminanruf.py). Die Uhr des Kalenders steht auf Donnerstag, 14.01.2027, 10 Uhr; Fragen und Anrufe laufen nach der wirklichen Uhr
    case 'anruf-einrichten': case 'anruf-lauf': case 'anruf-melden': case 'anruf-stand': case 'anruf-probe': case 'anruf-bereit': case 'anruf-vergessen':
        Zeit::$jetzt = uhr('2027-01-12', '09:00');
        if ($was === 'anruf-einrichten') {
            zentral("$dir/patienten", static fn(string $v) => $v::speichern(0, ['vorname' => 'Udo', 'nachname' => 'Beispielmann', 'geburt' => '1958-03-09', 'nummer' => '4792', 'tel' => ['030 23125200'], 'tel_art' => ['Privat']], 'patient'));
            (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw_erinnerung = 'ja'");
            PraxisherzKalender\Erinnerung::speichern($k, ['an' => '1', 'tage' => '1', 'uhr' => '10', 'weg' => 'sms', 'arten' => ['akut']]);
            PraxisherzKalender\Erinnerungsanruf::speichern($k, ['an' => '1', 'von' => '10', 'bis' => '17', 'versuche' => '1', 'je_tag' => '20']);
            $udo = ['nummer' => '4792', 'vorname' => 'Udo', 'nachname' => 'Beispielmann', 'geburtsdatum' => '1958-03-09'];
            PraxisherzKalender\Erinnerungsanruf::merken($k, $udo, true, 'Carla Muster');
            $zeige(Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-15', '08:00'), 'patient' => $udo, 'handy' => '', 'schon' => 1], 'Carla Muster')['id']); break;
        }
        if ($was === 'anruf-melden') { PraxisherzTelefon\Terminanruf::lauf(); $zeige(json_decode((string)@file_get_contents("$dir/austausch/ansage/telefon.json"), true)); break; }
        Zeit::$jetzt = uhr('2027-01-14', '10:00');
        if ($was === 'anruf-probe') { $zeige(PraxisherzKalender\Erinnerungsanruf::probieren($k, $argv[3])); break; }
        if ($was === 'anruf-vergessen') { Speicher::tun('DELETE FROM anrufe'); break; }
        if ($was === 'anruf-bereit') { PraxisherzKalender\ErinnerungsanrufDienst::bereitstellen($k); $zeige(null); break; }
        if ($was === 'anruf-lauf') { PraxisherzKalender\ErinnerungsanrufDienst::lauf($k); $zeige(null); break; }
        $zeige(['anrufe' => Speicher::zeilen('SELECT termin, stand, ausgang, falsch, gehoert FROM anrufe ORDER BY id'), 'termine' => array_column(Speicher::zeilen('SELECT id, stand FROM termine ORDER BY id'), 'stand'), 'klaeren' => array_column(PraxisherzKalender\Klaeren::offen(), 'grund')]);
        break;
    default: fwrite(STDERR, "unbekannt: $was\n"); exit(2);
}
