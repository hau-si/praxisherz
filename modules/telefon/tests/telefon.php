<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: Einstellungen, Verschlüsselung der Passwörter, Generator-Aufruf, Seiten. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{Anlage, Ansicht, EinstAnsicht, Anrufe, Vorgaenge};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-test-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
putenv('PRAXISHERZ_ASTERISK=/bin/false');
putenv('PRAXISHERZ_PROGRAMM=/opt/praxisherz/telefon/current');
$server = ['PRAXISHERZ_BENUTZER' => 'admin', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_CSRF' => 'c' . str_repeat('0', 31),
    'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel'])), 'REQUEST_URI' => '/telefon/einstellungen'];
$k = new PraxisherzModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");

// Leer: Vorgaben
$cfg = Anlage::laden();
check($cfg['kanaele']['gesamt'] === 4 && $cfg['leitungen'] === [] && !Anlage::eingerichtet(), 'Vorgaben');
check($cfg['warteschlange']['rufversuch'] === 120 && Anlage::kanaeleSpeichern($cfg, ['rufversuch' => '45'])['warteschlange']['rufversuch'] === 45, 'Rufversuch: Vorgabe 120, einstellbar');
check(Anlage::telefoneAlle($cfg, ['weiterverbinden' => 'direkt'])['provisionierung']['weiterverbinden'] === 'direkt' && Anlage::telefoneAlle($cfg, ['weiterverbinden' => 'x'])['provisionierung']['weiterverbinden'] === 'angekuendigt', 'Weiterverbinden einstellbar');
$pv = Anlage::telefoneAlle($cfg, ['thema' => 'Light', 'telefonbuch' => 'patienten', 'privat' => 'bild'])['provisionierung'];
check([$pv['thema'], $pv['telefonbuch'], $pv['privat']] === ['Light', 'patienten', 'bild'], 'Farbschema, Telefonbuch und Privat einstellbar');
$pv = Anlage::telefoneAlle($cfg, ['thema' => 'x', 'telefonbuch' => 'x', 'privat' => 'x'])['provisionierung'];
check([$pv['thema'], $pv['telefonbuch'], $pv['privat']] === ['Dark', 'fest', 'aus'], 'Farbschema, Telefonbuch und Privat: Vorgaben');
check(Anlage::ueberblick()[0]['state'] === 'open', 'Überblick: Leitung fehlt');

// Leitung: Passwort verschlüsselt gespeichert, leer behält das alte
$cfg = Anlage::leitungSpeichern($cfg, ['anbieter' => '1und1', 'name' => '1&1 Praxis', 'benutzer' => '4930123456', 'passwort' => 'SIP;geheim'], $k);
$l = $cfg['leitungen'][0];
check(preg_match('/^l[0-9a-f]{6}$/', $l['id']) === 1 && str_starts_with($l['passwort'], 'v1:') && !str_contains(json_encode($cfg), 'SIP;geheim'), 'Passwort verschlüsselt');
$cfg = Anlage::leitungSpeichern($cfg, ['id' => $l['id'], 'anbieter' => '1und1', 'name' => '1&1 Hauptnummer', 'benutzer' => '4930123456', 'passwort' => ''], $k);
check(count($cfg['leitungen']) === 1 && $cfg['leitungen'][0]['passwort'] === $l['passwort'] && $cfg['leitungen'][0]['name'] === '1&1 Hauptnummer', 'Bearbeiten behält Passwort');
wirft(fn() => Anlage::leitungSpeichern($cfg, ['anbieter' => 'gibtsnicht', 'passwort' => 'x'], $k), 'Anbieter geprüft', 'Anbieter');
wirft(fn() => Anlage::leitungSpeichern($cfg, ['anbieter' => '1und1', 'benutzer' => 'x'], $k), 'neues Passwort Pflicht', 'Passwort');
check(Anlage::klartext($cfg, $k)['leitungen'][0]['passwort'] === 'SIP;geheim', 'Entschlüsseln für den Generator');
check(Anlage::klartext($cfg, $k)['praxis'] === 'Praxis Dr. med. Erika Beispiel', 'Praxisname der Basis');

// Zwecke, Nebenstellen, Netz; Speichern prüft mit lib/anlage.py
$cfg = Anlage::zweckeSpeichern($cfg, ['tel_leitung_ein' => $l['id'], 'tel_nummer_ein' => '4930123456', 'tel_aus_zaehlt' => '1']);
$cfg = Anlage::nebenstellenAnlegen($cfg, 3, $k);
check(array_column($cfg['nebenstellen'], 'nummer') === ['201', '202', '203'], 'Nummern ab 201');
check(strlen(Anlage::nebenstellePasswort($cfg, '202', $k)) === 24, 'Passwort je Telefon');
wirft(fn() => Anlage::speichern($cfg, $k), 'ohne Netz abgelehnt', 'Netz der Telefone');
check(!Anlage::eingerichtet(), 'ungültige Einstellungen nicht gespeichert');
$cfg = Anlage::netzSpeichern($cfg, ['lokal' => '192.0.2.0/24']);
$r = Anlage::speichern($cfg, $k);
check(($r['ok'] ?? false) && !$r['laeuft'] && Anlage::eingerichtet(), 'gespeichert und angewendet');
$pjsip = (string)file_get_contents("$dir/daten/asterisk/etc/pjsip.conf");
$telefone = (string)file_get_contents("$dir/daten/asterisk/etc/pjsip-kfx-telefonie.conf");
check(str_contains($pjsip, 'password=SIP\;geheim') && str_contains($telefone, '[203]') && (fileperms("$dir/daten/asterisk/etc/pjsip.conf") & 0777) === 0600, 'pjsip.conf erzeugt (0600)');
check(!str_contains((string)file_get_contents("$dir/daten/anlage.json"), 'SIP;geheim'), 'anlage.json ohne Klartext');
check((fileperms("$dir/daten/anlage.json") & 0777) === 0600, 'anlage.json 0600');
$alt = Anlage::nebenstellePasswort($cfg, '202', $k);
$cfg = Anlage::nebenstellePasswortNeu($cfg, '202', $k);
check(Anlage::nebenstellePasswort($cfg, '202', $k) !== $alt, 'neues Telefonpasswort');
$cfg = Anlage::nebenstelleSpeichern($cfg, ['nummer' => '203', 'name' => 'Labor', 'warteschlange' => '']);
check($cfg['nebenstellen'][2]['name'] === 'Labor' && $cfg['nebenstellen'][2]['warteschlange'] === false, 'Nebenstelle bearbeitet');
$cfg = Anlage::nebenstelleLoeschen($cfg, '201');
check(array_column($cfg['nebenstellen'], 'nummer') === ['202', '203'], 'Nebenstelle gelöscht');
wirft(fn() => Anlage::leitungLoeschen($cfg, $l['id']), 'benutzte Leitung nicht löschbar', 'verwendet');
// Direktdurchwahl rund um die Uhr (Wunsch des Nutzers 21.12.2026)
$p = ['tel_leitung_ein' => $l['id'], 'tel_nummer_ein' => '4930123456', 'tel_aus_zaehlt' => '1', 'dw_leitung' => [$l['id'], ''], 'dw_nummer' => ['4930123458', '123'], 'dw_ziel' => ['203', '202']];
$cfg = Anlage::zweckeSpeichern($cfg, $p);
check($cfg['durchwahlen'] === [['leitung' => $l['id'], 'nummer' => '4930123458', 'ziel' => '203']], 'Direktdurchwahl gespeichert, leere Zeile entfällt');
$r = Anlage::speichern($cfg, $k);
check(($r['ok'] ?? false) && str_contains((string)file_get_contents("$dir/daten/asterisk/etc/extensions.conf"), 'Goto(ph-durchwahl,203,1)'), 'Direktdurchwahl im Wählplan');
wirft(fn() => Anlage::nebenstelleLoeschen($cfg, '203'), 'Telefon mit Direktdurchwahl nicht löschbar', 'Direktdurchwahl');
wirft(fn() => Anlage::zweckeSpeichern($cfg, ['dw_leitung' => array_fill(0, 11, $l['id'])]), 'höchstens zehn', 'Höchstens');
$cfg = Anlage::zweckeSpeichern($cfg, ['tel_leitung_ein' => $l['id'], 'tel_nummer_ein' => '4930123456', 'tel_aus_zaehlt' => '1']);
check($cfg['durchwahlen'] === [], 'Direktdurchwahl entfernt');
Anlage::speichern($cfg, $k);
$cfg = Anlage::nebenstellenAnlegen(Anlage::laden(), 1, $k);
check(end($cfg['nebenstellen'])['nummer'] === '201', 'freie Nummer wird wieder vergeben');
$u = Anlage::ueberblick(['laeuft' => false]);
check($u[0]['state'] === 'done' && $u[1]['state'] === 'done' && $u[2]['state'] === 'done' && $u[3]['state'] === 'error', 'Überblick nach Einrichtung');
check(Anlage::status() === ['laeuft' => false], 'Status ohne Asterisk');
wirft(fn() => Anlage::sprachmenueSpeichern($cfg, ['aktiv' => '1', 'tts' => 'espeak'], $k), 'Sprachausgabe geprüft', 'Sprachausgabe');
$g = Anlage::sprachmenueSpeichern($cfg, ['aktiv' => '1', 'tts' => 'google', 'google_schluessel' => 'AIza' . str_repeat('x', 35), 'google_tempo' => '1,1'], $k)['kienzlefon'];
check($g['aktiv'] === true && $g['tts'] === 'google' && str_starts_with($g['google']['schluessel'], 'v1:') && $g['google']['tempo'] === '1,1', 'Sprachmenü-Schalter, Google-Schlüssel verschlüsselt');
$cfg2 = $cfg; $cfg2['kienzlefon'] = $g;
check(Anlage::sprachmenueSpeichern($cfg2, ['aktiv' => '1', 'tts' => 'google', 'google_schluessel' => ''], $k)['kienzlefon']['google']['schluessel'] === $g['google']['schluessel'], 'leerer Schlüssel behält den alten');
check(Anlage::sprachmenueSpeichern($cfg2, ['tts' => 'piper', 'google_entfernen' => '1'], $k)['kienzlefon']['google']['schluessel'] === '', 'Schlüssel löschen');
check(Anlage::klartext($cfg2, $k)['kienzlefon']['google']['schluessel'] === 'AIza' . str_repeat('x', 35), 'Schlüssel für den Generator entschlüsselt');
check(Anlage::laden()['kienzlefon']['aktiv'] === false && Anlage::laden()['kienzlefon']['tts'] === 'piper', 'Vorgabe: Sprachmenü aus, Piper');

// Seiten
$status = ['laeuft' => true, 'leitungen' => [$l['id'] => 'Registered'], 'telefone' => ['202' => 'Avail'], 'gespraeche' => 1, 'wartend' => 0];
$cfg = Anlage::laden();
$html = Ansicht::uebersicht($cfg, $status, true, false, 'Gespeichert.', null);
check(str_contains($html, 'angemeldet') && str_contains($html, '1&amp;1 Hauptnummer') && str_contains($html, 'Gespräche gerade: 1'), 'Übersicht');
check(!str_contains($html, 'leitung-verbinden'), 'ohne Formularschutz kein Knopf');
$weg = ['leitungen' => [$l['id'] => 'Rejected']] + $status;
foreach (['still' => 'Anbieter antwortet nicht', '403' => 'abgelehnt (Zugangsdaten?)', '' => 'nicht angemeldet', '503' => 'Fehler beim Anbieter (503)'] as $grund => $text) {
    $html = Ansicht::uebersicht($cfg, $weg + ['gruende' => [$l['id'] => (string)$grund]], true, false, null, null, '/anlage', null, 'marke');
    check(str_contains($html, $text) && preg_match('#<form method="post" action="/telefon/anlage" class="tf-verbinden">.*value="leitung-verbinden".*name="id" value="' . $l['id'] . '".*Neu verbinden</button></form>#', $html) === 1, "Leitung weg: $text");
}
check(!str_contains(Ansicht::uebersicht($cfg, $weg, false, false, null, null, '/anlage', null, 'marke'), 'leitung-verbinden'), 'nur ansehen: ohne Knopf');
$alt = Anlage::$runner; $antwort = []; $auftrag = null;
Anlage::$runner = static function (string $a, ?array $e) use (&$antwort, &$auftrag): array { $auftrag = [$a, $e]; return $antwort; };
$antwort = ['ok' => true, 'angemeldet' => true]; check(str_contains(Anlage::leitungVerbinden($cfg, $l['id']), 'Neu verbunden') && $auftrag === ['leitung-verbinden', ['id' => $l['id']]], 'neu verbunden');
$antwort = ['ok' => true, 'angemeldet' => false, 'grund' => 'still', 'neustart' => true]; check(str_contains(Anlage::leitungVerbinden($cfg, $l['id']), 'startet neu, sobald kein Gespräch'), 'hängende Verbindung');
foreach (['still' => 'Bitte das Internet prüfen', '403' => 'Bitte die Zugangsdaten prüfen', '503' => 'Fehler (503)', '' => 'Internet und Zugangsdaten'] as $grund => $text) {
    $antwort = ['ok' => true, 'angemeldet' => false, 'grund' => (string)$grund, 'neustart' => false];
    try { Anlage::leitungVerbinden($cfg, $l['id']); check(false, 'nicht angemeldet ist kein Erfolg'); } catch (RuntimeException $e) { check(str_contains($e->getMessage(), $text), "Grund: $text"); }
}
$auftrag = null; try { Anlage::leitungVerbinden($cfg, 'fremd'); check(false, 'fremde Leitung'); } catch (InvalidArgumentException) { check($auftrag === null, 'fremde Leitung: nichts an die Anlage'); }
$sperre = fopen(Anlage::fluechtig() . '/leitung-verbinden.sperre', 'c'); flock($sperre, LOCK_EX); check(str_contains(Anlage::leitungVerbinden($cfg, $l['id']), 'gerade schon') && $auftrag === null, 'zweiter Klick meldet nicht noch einmal ab'); fclose($sperre);
Anlage::$runner = $alt;
$html = EinstAnsicht::einstellungen($cfg, $status, $k->csrf(), true, $l['id'], ['nummer' => '202', 'passwort' => 'Testpasswort123456789012'], 'praxisherz.praxis.example.org', null, 'Fehler <b>');
// Seit dem Umbau auf Bereiche (links die Leiste, rechts ein Bereich) zeigt die Seite genau einen Bereich: mit Zugang die Telefone, mit Leitung die Leitungen.
check(str_contains($html, 'Testpasswort123456789012') && str_contains($html, 'Fehler &lt;b&gt;') && !str_contains($html, 'value="leitung-speichern"') && str_contains($html, 'id="telefone"'), 'Einstellungen mit Zugang');
Ansicht::$admin = true;
Ansicht::$einstellungen = true;
$html = EinstAnsicht::einstellungen($cfg, $status, $k->csrf(), true, $l['id'], null, 'praxisherz.praxis.example.org', null, null);
check(str_contains($html, 'action="/telefon/einstellungen?b=leitungen&amp;leitung=' . $l['id'] . '" class="tf-verbinden"'), 'Einstellungen: Neu verbinden an der Leitung');
check(str_contains($html, 'value="leitung-speichern"') && str_contains($html, 'class="einst-nav"') && str_contains($html, '>Anrufe von außen</a>')
    && str_contains($html, 'href="/telefon/einstellungen?b=leitungen" data-b="leitungen" class="an" aria-current="page"') && !str_contains($html, 'id="telefone"'), 'Einstellungen: Bereich Leitungen, Leiste links');
// Meldungen nennen den Weg: Admins mit Link, alle anderen „Bitte den Admin fragen.“ (einmal)
foreach (['Telefon 203 ist für „Normal“ noch nicht zugelassen.' => '/telefon/rufgruppen">Telefon zulassen', 'Die Telefonanlage ist noch nicht eingerichtet.' => '?b=uebersicht">Telefon einrichten',
    'Die Telefonanlage hat nicht geantwortet.' => '/telefon/anlage">Zustand ansehen', 'An Telefon 203 hängt eine Direktdurchwahl. Bitte erst ein anderes Telefon dafür wählen.' => '?b=rufnummern">Anrufe von außen öffnen',
    'Das Sprachmenü ist aus.' => '?b=sprachmenue">Sprachmenü öffnen', 'Für das Gespräch mit der KI bitte den einfachen Ablauf wählen.' => '/telefon/sprachmenue?b=e-ablauf">'] as $text => $weg) {
    check(str_contains(Ansicht::uebersicht($cfg, $status, true, false, null, $text), $weg), "Weg zu: $text");
    Ansicht::$admin = false;
    $html = Ansicht::uebersicht($cfg, $status, true, false, null, $text);
    check(!str_contains($html, $weg) && preg_match('#role="alert">[^<]*Bitte den Admin fragen\.</p>#', $html) === 1, "ohne Admin: $text");
    Ansicht::$admin = true;
}
check(!str_contains(Ansicht::uebersicht($cfg, $status, true, false, null, 'Bitte den API-Schlüssel prüfen (Einrichtung → T2med → API-Schlüssel).'), 'T2med öffnen'), 'Weg in Worten: core.js macht den Link, kein zweiter');
check(!str_contains(Ansicht::uebersicht($cfg, $status, true, false, null, 'SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).'), 'SMS einrichten</a>'), 'Weg in Worten: auch bei SMS kein zweiter Link');
$html = Ansicht::uebersicht($cfg, $status, true, false, null, 'Ihr Telefon 203 ' . Anrufe::NICHT_DA . '. Ist es eingeschaltet und verbunden?');
check(str_contains($html, 'data-tf-telefonwahl>Anderes Telefon auswählen</button>'), 'eigenes Telefon weg: gleich ein anderes wählen');
$fragen = new ReflectionMethod(Ansicht::class, 'arztFragen');
check(str_contains($fragen->invoke(null, [], static fn() => ''), '/verwaltung/gruppen?name=Arzt'), 'niemand für Rückfragen: Admin sieht die Stelle');
Ansicht::$admin = false;
check(str_contains($fragen->invoke(null, [], static fn() => ''), 'beantworten. Bitte den Admin fragen.'), 'niemand für Rückfragen: sonst den Admin fragen');
Ansicht::$admin = true;
Ansicht::$bereich = 'netz';
$html = EinstAnsicht::einstellungen($cfg, $status, $k->csrf(), true, null, null, 'praxisherz.praxis.example.org', null, null);
check(str_contains($html, 'id="netz"') && str_contains($html, 'name="lokal"') && !str_contains($html, 'id="leitungen"'), 'Einstellungen: gewählter Bereich');
Ansicht::$bereich = 'gibt-es-nicht';
check(str_contains(EinstAnsicht::einstellungen($cfg, $status, $k->csrf(), false, null, null, 'praxisherz.praxis.example.org', null, null), 'id="telefone"'), 'Ohne Admin nur die Telefone');
Ansicht::$bereich = '';
check(!str_contains($html, 'SIP;geheim') && !str_contains($html, $cfg['leitungen'][0]['passwort']), 'Leitungspasswort nie in der Seite');
$html = EinstAnsicht::einstellungen($cfg, ['laeuft' => false], $k->csrf(), false, null, null, 'x', null, null);
check(!str_contains($html, 'id="leitungen"') && str_contains($html, 'id="telefone"') && !str_contains($html, 'zugang-zeigen'), 'Mitarbeiter sieht nur Telefone');
// Eigene Wartemusik: leere, zu große und fremde Dateien werden vor dem Umwandeln abgelehnt.
wirft(fn() => Anlage::wartemusikHochladen(Anlage::laden(), '', $k), 'Wartemusik leer', 'auswählen');
wirft(fn() => Anlage::wartemusikHochladen(Anlage::laden(), str_repeat('a', Anlage::WARTEMUSIK_MAX + 1), $k), 'Wartemusik zu groß', '7 MB');
wirft(fn() => Anlage::wartemusikHochladen(Anlage::laden(), "%PDF-1.7\n" . str_repeat('x', 100), $k), 'Wartemusik kein Audio', 'Musikdatei');
check(!file_exists("$dir/daten/kienzlefon/wartemusik-upload"), 'Abgelehnte Datei nicht abgelegt');
check(Anlage::wartemusik() === ['bereit' => false, 'quelle' => '', 'dauer' => 0], 'Keine Wartemusik');
// Vorgänge: Schlüsselpaar des Moduls; Kienzlefon (crypto.py) verschlüsselt mit dem öffentlichen Teil, PHP entschlüsselt.
Vorgaenge::schluesselSicherstellen($k);
$pub = "$dir/daten/kienzlefon/telepraxis-public.pem";
check(str_contains((string)file_get_contents($pub), 'BEGIN PUBLIC KEY') && str_starts_with((string)file_get_contents("$dir/daten/vorgaenge-schluessel"), 'v1:'), 'Schlüsselpaar, geheimer Teil verschlüsselt');
check(decoct(fileperms("$dir/daten/vorgaenge-schluessel") & 0777) === '600', 'Geheimer Schlüssel 0600');
$alt = (string)file_get_contents($pub);
Vorgaenge::schluesselSicherstellen($k);
check((string)file_get_contents($pub) === $alt, 'Schlüssel bleibt');
check(Vorgaenge::liste($k) === [] && Vorgaenge::anzahlOffen() === 0, 'Noch keine Vorgänge');
$py = 'import sys, json; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]);'
    . ' from kienzlefon.crypto import TelepraxisEncryptor;'
    . ' e = TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin"));'
    . ' e.write_payload({"typ": "rezeptbestellung", "id": "+4930123456", "telefon": "+4930123456", "vorname": "Max", "nachname": "Mustermann", "geburtsdatum": "1. April 1970",'
    . ' "medikamente": "Ibuprofen 400\nPantoprazol 20", "_kienzlefon": {"vorgang_id": "20261126_091400_000001", "erstellt_am": "2026-11-26T09:14:00+01:00"}}, "20261126_091400_000001");'
    . ' e.write_payload({"typ": "mehrere_anliegen", "id": "unbekannt", "telefon": "unbekannt", "anliegen_liste": [{"typ": "termin", "vorname": "Erika", "grund": "Kontrolle"}],'
    . ' "_kienzlefon": {"vorgang_id": "20261126_101500_000002", "erstellt_am": "2026-11-26T10:15:00+01:00"}}, "20261126_101500_000002")';
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus, $rc);
check($rc === 0, 'Kienzlefon verschlüsselt: ' . implode("\n", $aus));
check(!str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/20261126_091400_000001.json.enc"), 'Mustermann'), 'Vorgang verschlüsselt abgelegt');
$l = Vorgaenge::liste($k);
check(count($l) === 2 && $l[1]['id'] === '20261126_101500_000002' && $l[0]['daten']['nachname'] === 'Mustermann' && $l[0]['typ'] === 'rezeptbestellung', 'Vorgänge entschlüsselt, älteste zuerst');
// Startseite (Entwurf A) zeigt rechts ein Anliegen; für die Tests jedes Anliegen einzeln darstellen und zusammensetzen.
$alle = static fn(array $l, string $bereich, string $csrf, array $sms = []) => implode('', array_map(fn($v) => Ansicht::start($l, $bereich, ['neu' => 0, 'bearbeitung' => 0], $v,
    ['csrf' => $csrf, 'sms' => $sms, 'ich' => 'admin', 'waehlen' => false], null, null), $l ?: [null]));
$html = $alle($l, 'neu', $k->csrf());
check(str_contains($html, 'Mustermann, Max') && str_contains($html, 'id="tf-blasen-weg" role="status" hidden') && str_contains($html, '>Alle zeigen</button>') && str_contains($html, '<strong>Ibuprofen') && str_contains($html, 'data-kopieren="Pantoprazol 20"') && str_contains($html, 'Rezept') && preg_match('/Anruf 26\.11\.(2026)? 09:14 · \+4930123456/', $html) === 1
    && str_contains($html, '1. Termin') && str_contains($html, 'Kontrolle') && str_contains($html, 'Name nicht verstanden'), 'Vorgänge-Seite');
Vorgaenge::verschieben('20261126_091400_000001');
check(Vorgaenge::anzahlOffen() === 1 && count(Vorgaenge::liste($k, 'erledigt')) === 1, 'Erledigt');
Vorgaenge::verschieben('20261126_091400_000001', 'offen');
check(Vorgaenge::anzahlOffen() === 2, 'Wieder offen');
Vorgaenge::loeschen('20261126_101500_000002');
check(Vorgaenge::anzahlOffen() === 1, 'Gelöscht');
wirft(fn() => Vorgaenge::verschieben('../anlage'), 'Pfad im Vorgang');
wirft(fn() => Vorgaenge::loeschen('gibtsnicht'), 'Unbekannter Vorgang');
// Fremd verschlüsselter Vorgang (anderer Schlüssel): wird als Fehler gezeigt, nichts bricht.
file_put_contents("$dir/daten/kienzlefon/vorgaenge/20261126_120000_000003.json.enc", json_encode(['v' => 1, 'cipher' => 'AES-256-CBC', 'ek' => base64_encode(random_bytes(384)), 'iv' => base64_encode(random_bytes(16)), 'ct' => base64_encode(random_bytes(32)), 'sha256' => '']));
$l = Vorgaenge::liste($k);
check(count($l) === 2 && count(array_filter($l, fn($v) => ($v['fehler'] ?? '') !== '')) === 1, 'Unlesbarer Vorgang als Fehler');
// Online-Anfrage von der Homepage (Format 2: RSA-OAEP + AES-256-GCM) über den Austauschordner homepage_telefon
Vorgaenge::$austauschHomepage = "$dir/austausch-hp";
check(Vorgaenge::einsammeln() === 0, 'ohne Austauschordner nichts');
mkdir("$dir/austausch-hp/anfragen", 0770, true);
check(Vorgaenge::einsammeln() === 0 && file_get_contents("$dir/austausch-hp/telefon-schluessel.pem") === file_get_contents($pub), 'öffentlicher Schlüssel für die Homepage bereitgestellt');
$hpId = '20261130_071200_web-0a1b2c3d';
$roh = json_encode(['typ' => 'rezeptbestellung', 'received_at' => '2026-11-30T07:12:00+01:00', 'payload' => ['quelle' => 'homepage', 'vorname' => 'Max', 'nachname' => 'Mustermann',
    'geburtsdatum' => '01.02.1960', 'telefon' => '0123 456789', 'medikamente' => "Ramipril 5 mg – N3\nMetformin 1000 mg – N3", 'abgabe' => 'E-Rezept auf die Versichertenkarte',
    'pruefen' => 'Bitte prüfen: Geburtsdatum ungültig.', '_kienzlefon' => ['erstellt_am' => '2026-11-30T07:12:00+01:00']]]);
$sk = random_bytes(32);
$iv = random_bytes(12);
openssl_public_encrypt($sk, $ek, openssl_pkey_get_public((string)file_get_contents($pub)), OPENSSL_PKCS1_OAEP_PADDING);
$ct = openssl_encrypt($roh, 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
$paket = ['v' => 2, 'cipher' => 'AES-256-GCM', 'ek' => base64_encode($ek), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct), 'tag' => base64_encode($tag)];
file_put_contents("$dir/austausch-hp/anfragen/$hpId.json.enc", json_encode($paket));
file_put_contents("$dir/austausch-hp/anfragen/..x.json.enc", 'x');
$l = Vorgaenge::liste($k);
$hp = array_values(array_filter($l, fn($v) => $v['id'] === $hpId));
check(count($hp) === 1 && ($hp[0]['daten']['nachname'] ?? '') === 'Mustermann' && Vorgaenge::typText($hp[0]) === 'Homepage · Rezept' && glob("$dir/austausch-hp/anfragen/*") === []
    && decoct(fileperms("$dir/daten/kienzlefon/vorgaenge/$hpId.json.enc") & 0777) === '600', 'Anfrage von der Homepage übernommen: ' . json_encode($hp));
$html = $alle($hp, 'neu', $k->csrf());
check(str_contains($html, 'Homepage · Rezept') && str_contains($html, 'Metformin 1000 mg') && str_contains($html, 'E-Rezept auf die Versichertenkarte') && !str_contains($html, 'Anruf von')
    && str_contains($html, 'class="tf-pruefen-hinweis"') && str_contains($html, 'Bitte prüfen: Geburtsdatum ungültig.'), 'Anfrage auf der Seite (mit Hinweis „Bitte prüfen“)');
// Geöffnete Anliegen werden schneller wieder geöffnet: Der Zwischenspeicher liegt nur verschlüsselt da, ohne Angaben zum Patienten; beschädigt oder weg = wie vorher.
$zw = "$dir/daten/vorgaenge-zwischen";
$gemerkt = static fn() => (new ReflectionProperty(Vorgaenge::class, 'inhaltsschluessel'))->setValue(null, null);   // wie bei der nächsten Anfrage
$roh1 = (string)file_get_contents($zw);
$inhalt = $k->entschluesseln($roh1, 'vorgaenge-zwischen');
check(str_starts_with($roh1, 'v1:') && decoct(fileperms($zw) & 0777) === '600' && !str_contains($inhalt, 'Mustermann') && !str_contains($inhalt, $hpId)
    && count(json_decode($inhalt, true)) >= 1, 'Zwischenspeicher verschlüsselt, ohne Namen und Kennungen');
foreach (['aus dem Zwischenspeicher' => null, 'beschädigter Zwischenspeicher' => 'v1:kaputt', 'falscher Schlüssel im Zwischenspeicher' => $k->verschluesseln('{"x":"y"}', 'vorgaenge-zwischen')] as $fall => $setzen) {
    if ($setzen !== null) file_put_contents($zw, $setzen);
    $gemerkt();
    check(array_column(Vorgaenge::liste($k), 'daten', 'id') === array_column($l, 'daten', 'id'), "Liste gleich: $fall");
}
// Mehr Anliegen als sonst gemerkt werden: Der nächste Aufruf öffnet keines mit RSA neu und schreibt die Datei nicht noch einmal.
$ordner = "$dir/daten/kienzlefon/vorgaenge";
$viele = [];
for ($i = 0; $i < 6; $i++) {
    openssl_public_encrypt($sk, $ekN, openssl_pkey_get_public((string)file_get_contents($pub)), OPENSSL_PKCS1_OAEP_PADDING);
    file_put_contents($viele[] = "$ordner/20261130_07130{$i}_web-0a1b2c3d.json.enc", json_encode(['ek' => base64_encode($ekN)] + $paket));
}
$grenzen = new ReflectionProperty(Vorgaenge::class, 'inhaltsschluesselGrenzen');
$aufruf = static function () use ($gemerkt, $k, $zw): array {
    $gemerkt();
    (new ReflectionProperty(Vorgaenge::class, 'inhaltsschluesselGebraucht'))->setValue(null, []);
    $n = count(Vorgaenge::liste($k));
    clearstatcache();
    return [$n, (string)file_get_contents($zw), array_keys(json_decode($k->entschluesseln((string)file_get_contents($zw), 'vorgaenge-zwischen'), true))];
};
// Eines mehr ist erlaubt: Zum absichtlich beschädigten Anliegen liefert OpenSSL ab 3.2 statt eines Fehlers Zufallsdaten, selten gerade 32 Byte lang.
foreach (['ein Schlüssel je Anliegen' => [[2, 100], 8], 'Höchstzahl erreicht' => [[2, 5], 5]] as $fall => [$g, $soll]) {
    $grenzen->setValue(null, $g);
    file_put_contents($zw, $k->verschluesseln('{"alt1":"eA==","alt2":"eA==","alt3":"eA=="}', 'vorgaenge-zwischen'));
    [$n, $datei, $marken] = $aufruf();
    check($n === count($l) + 6 && count($marken) <= $g[1] && in_array(count(array_diff($marken, ['alt1', 'alt2', 'alt3'])), [$soll, min($soll + 1, $g[1])], true), "$fall: Gebrauchte bleiben, Unbenutzte gehen zuerst: " . json_encode([$n, count($l), $marken]));
    foreach ([1, 2] as $_) check($aufruf() === [$n, $datei, $marken], "$fall: nächster Aufruf gleich, Datei nicht neu geschrieben");
}
$grenzen->setValue(null, [1500, 10000]);
array_map('unlink', $viele);
$falsch = $paket;
$falsch['tag'] = base64_encode(random_bytes(16));
try {
    Vorgaenge::entschluesseln((string)json_encode($falsch), openssl_pkey_get_private($k->entschluesseln(trim((string)file_get_contents("$dir/daten/vorgaenge-schluessel")), 'vorgaenge')));
    check(false, 'veränderte Anfrage abgelehnt');
} catch (RuntimeException) {
}
Vorgaenge::loeschen($hpId);
Vorgaenge::loeschen($hpId);
// Systemfehler (z. B. abstürzender Whisper-Dienst): gleiche Meldungen werden zu einer Karte, die Ursache steht auf der Karte.
$py = 'import sys; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]);'
    . ' from kienzlefon.crypto import TelepraxisEncryptor;'
    . ' e = TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin"));'
    . ' f = lambda n, typ, msg: e.write_payload(e.error_payload(call_id=n, caller_id="unbekannt", phone="unbekannt", source_type=typ,'
    . ' error={"code": "WORKER_FATAL", "phase": "worker", "meldung": msg, "zeit": "2026-11-28T22:59:00+01:00"}), n + "_error_20261128T225900_0100_000001");'
    . ' [f("20261128_22%02d00_00000%d" % (50 + i, i), "kienzlefon_error", "Modell fehlt") for i in range(1, 5)];'
    . ' f("20261128_230000_000006", "kienzlefon_error", "Anderer Fehler"); f("20261128_230100_000007", "termin", "Modell fehlt")';
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', $pub, "$dir/daten/kienzlefon/vorgaenge"])) . ' 2>&1', $aus2, $rc);
check($rc === 0, 'Fehlervorgänge angelegt: ' . implode("\n", $aus2));
Vorgaenge::dringend('20261128_225100_000001_error_20261128T225900_0100_000001', true);   // angefasste Karte bleibt
$vorher = Vorgaenge::anzahl();
$l = Vorgaenge::fehlerZusammenfassen(Vorgaenge::liste($k, 'neu'));
$fehler = array_values(array_filter($l, fn($v) => $v['typ'] === 'kienzlefon_error'));
$nach = Vorgaenge::anzahl();
check(count($fehler) === 4 && $vorher['neu'] - $nach['neu'] === 2 && $nach['papierkorb'] - $vorher['papierkorb'] === 2, 'Gleiche Systemfehler zusammengefasst: ' . json_encode([$vorher, $nach]));
$neueste = array_values(array_filter($fehler, fn($v) => str_starts_with($v['id'], '20261128_225400_')))[0] ?? null;
check($neueste !== null && $neueste['stand']['mal'] === 3 && Vorgaenge::stand($neueste['id'])['mal'] === 3, 'Neueste Karte zählt mit');
check(count(Vorgaenge::fehlerZusammenfassen(Vorgaenge::liste($k, 'neu'))) === count($l) && Vorgaenge::stand($neueste['id'])['mal'] === 3, 'Zweiter Lauf ändert nichts');
$html = $alle($l, 'neu', $k->csrf(), ['bereit' => true]);
check(str_contains($html, 'Meldung der Telefonanlage') && str_contains($html, 'Modell fehlt') && str_contains($html, 'WORKER_FATAL · worker') && str_contains($html, '3-mal gemeldet')
    && str_contains($html, 'Bitte zurückrufen') && substr_count($html, 'vorgang-sms') === count(array_filter($l, fn($v) => $v['typ'] !== 'kienzlefon_error' && !isset($v['fehler'])
        && (Vorgaenge::handynummer((string)($v['daten']['telefon'] ?? '')) ?: Vorgaenge::handynummer((string)($v['daten']['id'] ?? ''))) !== '')), 'Ursache und Häufigkeit auf der Karte, SMS nur beim Anruf mit Handynummer');
foreach ($l as $v) if ($v['typ'] === 'kienzlefon_error') { Vorgaenge::loeschen($v['id']); }
foreach (Vorgaenge::liste($k, 'papierkorb') as $v) if ($v['typ'] === 'kienzlefon_error') Vorgaenge::loeschen($v['id']);
// SMS an Anrufer: Handynummer erkennen, Vorlage ohne Gesundheitsangaben, Auftrag im Nachrichten-Ausgang (nachgestellt).
check(Vorgaenge::handynummer('01701234567') === '+491701234567' && Vorgaenge::handynummer('004915112345678') === '+4915112345678'
    && Vorgaenge::handynummer('49 170 1234567') === '+491701234567' && Vorgaenge::handynummer('+4930123456') === '' && Vorgaenge::handynummer('unbekannt') === '', 'Handynummer');
check(Vorgaenge::smsVorlage('rezeptbestellung', 'Praxis Dr. med. Erika Beispiel') === 'Ihr Rezept liegt zur Abholung bereit. Ihre Praxis Dr. med. Erika Beispiel'
    && Vorgaenge::smsVorlage('termin', 'Dr. Beispiel') === 'Bitte rufen Sie uns wegen Ihres Terminwunsches zurück. Ihre Praxis Dr. Beispiel', 'SMS-Vorlage');
mkdir("$dir/verbindungen", 0700);
mkdir("$dir/nachrichten", 0770);
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => false]]));
$ks = new PraxisherzModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");
Vorgaenge::smsSenden($ks, '20261126_091400_000001', '0170 1234567', 'Ihr Rezept liegt zur Abholung bereit.');
$smsJobs = glob("$dir/nachrichten/*.json");
check(count($smsJobs) === 1 && json_decode((string)file_get_contents($smsJobs[0]), true)['an'] === '+491701234567', 'SMS-Auftrag abgelegt');
$liste = Vorgaenge::smsListe();
check(count($liste['20261126_091400_000001']) === 1 && !str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/sms.json"), '1701234567'), 'SMS gemerkt ohne Nummer');
wirft(fn() => Vorgaenge::smsSenden($ks, '20261126_091400_000001', '030 1234567', 'x'), 'SMS an Festnetznummer');
wirft(fn() => Vorgaenge::smsSenden($ks, 'gibtsnicht', '+491701234567', 'x'), 'SMS zu unbekanntem Vorgang');
// „Rückgängig“ (Wunsch des Nutzers 22.12.2026): SMS zurücknehmen; Bereich, Bearbeitung und Wiedervorlage wie vorher
$rid = '20261126_091400_000001';
$texte = static fn(): array => array_column(Vorgaenge::kommentare($ks, $rid), 'text');
$wv = ['tag' => '2026-12-28', 'fuer' => '', 'fuer_name' => '', 'von' => 'x', 'von_name' => 'X', 'seit' => 1];
if (Vorgaenge::ort($rid) !== 'offen') Vorgaenge::verschieben($rid, 'offen');
Vorgaenge::uebernehmen($ks, $rid); Vorgaenge::wiedervorlageSetzen($rid, $wv);
$vorStand = Vorgaenge::stand($rid); $vorTexte = $texte(); $vorListe = Vorgaenge::smsListe();
$rjob = Vorgaenge::smsSenden($ks, $rid, '0170 1234567', 'Ihr Rezept liegt zur Abholung bereit.', 12);
Vorgaenge::erledigen($ks, $rid, $rjob);
check(Vorgaenge::ort($rid) === 'erledigt' && Vorgaenge::stand($rid)['wv'] === null && isset(json_decode((string)file_get_contents("$dir/nachrichten/$rjob.json"), true)['ab']), 'SMS wartet, Anliegen erledigt');
check(!str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/erledigt/$rid.stand.json"), 'Rezept liegt'), 'Stand ohne Text');
check(Vorgaenge::zuruecknehmen($ks, $rid, $rjob) === ['art' => 'sms', 'geoeffnet' => true, 'akte' => false, 'schon' => false] && Vorgaenge::ort($rid) === 'offen' && Vorgaenge::stand($rid) === $vorStand && Vorgaenge::smsListe() === $vorListe && !is_file("$dir/nachrichten/$rjob.json"), 'alles wie vorher');
check(Vorgaenge::zuruecknehmen($ks, $rid, $rjob) === ['art' => 'sms', 'akte' => false, 'geoeffnet' => false, 'schon' => true] && Vorgaenge::stand($rid) === $vorStand, 'zweiter Klick: schon zurückgenommen, nichts geändert');
check($texte() === [...$vorTexte, 'hat die SMS zurückgenommen, nicht verschickt'], 'Verlauf ehrlich: ' . json_encode($texte(), JSON_UNESCAPED_UNICODE));
// Zu spät: die Basis verschickt schon – nichts wird behauptet, nichts geändert
$rjob = Vorgaenge::smsSenden($ks, $rid, '0170 1234567', 'Zweite Nachricht', 12);
Vorgaenge::erledigen($ks, $rid, $rjob);
$a = json_decode((string)file_get_contents("$dir/nachrichten/$rjob.json"), true);
file_put_contents("$dir/nachrichten/$rjob.json", json_encode(['ab' => time() + 1] + $a));
wirft(fn() => Vorgaenge::zuruecknehmen($ks, $rid, $rjob), 'zu spät');
check(Vorgaenge::ort($rid) === 'erledigt' && in_array('hat eine SMS geschickt: Zweite Nachricht', $texte(), true) && is_file("$dir/nachrichten/$rjob.json"), 'zu spät: bleibt erledigt und verschickt');
unlink("$dir/nachrichten/$rjob.json");
Vorgaenge::verschieben($rid, 'offen'); Vorgaenge::freigeben($rid);
// SMS von Patienten (eigenes Gerät mit SIM-Karte, Wunsch des Nutzers 24.12.2026): Die Basis legt sie verschlüsselt in nachrichten/telefon/eingang – hier mit ihrem echten Programm.
Vorgaenge::$eingangSms = "$dir/ausgang-sms/eingang";
check(Vorgaenge::einsammeln() === 0 && !is_dir("$dir/ausgang-sms"), 'ohne Nachrichten-Ausgang kein Eingang');
mkdir("$dir/ausgang-sms", 0770); chmod("$dir/ausgang-sms", 02770);
check(Vorgaenge::einsammeln() === 0 && (fileperms("$dir/ausgang-sms/eingang") & 07777) === 02770 && file_get_contents("$dir/ausgang-sms/eingang/telefon-schluessel.pem") === file_get_contents($pub), 'Eingang mit Schlüssel angelegt');
$smsRein = static function (string $bezug, string $text, int $zeit) use ($dir): void {
    @mkdir("$dir/sms-basis", 0700); @symlink("$dir/ausgang-sms", "$dir/sms-basis/telefon");
    $prog = 'import sys, pathlib; sys.path.insert(0, sys.argv[1]); from praxisherz import sms_geraet as g; g.SPOOL = pathlib.Path(sys.argv[2]); g.STATE = pathlib.Path(sys.argv[2])' . "\n"
        . 'm = g.Merkzettel(); m.d["letzte"][m.pruefwert("nr:+491701234567")] = [0, "telefon", sys.argv[3]]; g._anliegen([{"von": "+491701234567", "text": sys.argv[4], "zeit": int(sys.argv[5]), "schluessel": "a" + sys.argv[5]}], "+491701234567", m)';
    exec('PYTHONDONTWRITEBYTECODE=1 python3 -c ' . escapeshellarg($prog) . ' ' . implode(' ', array_map('escapeshellarg', [dirname(__DIR__, 3) . '/core/lib', "$dir/sms-basis", $bezug, $text, (string)$zeit])) . ' 2>&1', $aus, $rc);
    check($rc === 0, 'SMS der Basis: ' . implode("\n", $aus));
};
$sJob = Vorgaenge::smsSenden($ks, $rid, '0170 1234567', 'Ihr Rezept ist fertig.');
$smsRein($sJob, "Danke 😊\nBrauche ich <b>die Karte</b>?", time() - 60);
file_put_contents("$dir/ausgang-sms/eingang/.20261220_080500_sms-0a1b2c3d4e5f.ab", 'x'); touch("$dir/ausgang-sms/eingang/.20261220_080500_sms-0a1b2c3d4e5f.ab", time() - 7200);
$ls = array_values(array_filter(Vorgaenge::liste($ks), static fn($v) => Vorgaenge::herkunft($v['id']) === 'sms'));
check(count($ls) === 1 && $ls[0]['daten']['anliegen'] === "Danke 😊\nBrauche ich <b>die Karte</b>?" && $ls[0]['daten']['telefon'] === '+491701234567' && Vorgaenge::typText($ls[0]) === 'SMS'
    && array_values(array_diff(scandir("$dir/ausgang-sms/eingang"), ['.', '..'])) === ['telefon-schluessel.pem'], 'SMS als Anliegen übernommen, Eingang leer: ' . json_encode($ls));
check(Vorgaenge::zumSmsAuftrag($sJob) === $rid && Vorgaenge::zumSmsAuftrag('20261220-080500-000000000000') === null && Vorgaenge::zumSmsAuftrag('../x') === null, 'Bezug zur letzten SMS der Praxis');
$html = $alle($ls, 'neu', $ks->csrf());
check(str_contains($html, '&lt;b&gt;die Karte') && str_contains($html, '/?id=' . $rid . '">früheres Anliegen öffnen') && str_contains($html, 'data-quelle="sms"'), 'SMS auf der Seite mit Verweis auf das frühere Anliegen');
$smsWeg = \PraxisherzTelefon\Sofort::weg($ls[0], null, ['bereit' => true]);
check(array_slice((array)$smsWeg, 0, 3) === ['weg' => 'sms', 'an' => '+491701234567', 'wem' => ''] && $smsWeg['hinterlegt'] === false && \PraxisherzTelefon\Ki::fuerAntwort($ls[0]), 'Antwort geht als SMS an den Absender');
check(str_starts_with(\PraxisherzTelefon\Akte::text($ls[0]), 'Nachricht an die Praxis – SMS: Anliegen: Danke') && \PraxisherzTelefon\Uebersicht::titel($ls[0]) === 'SMS', 'Text für die Akte');
Vorgaenge::loeschen($ls[0]['id']); Vorgaenge::loeschen($ls[0]['id']);
// E-Mail-Anliegen (Auftrag des Nutzers 19./20.12.2026): Dokumente legt E-Mails von Patienten verschlüsselt in dokumente_telefon/anfragen ab.
Vorgaenge::$austauschDokumente = "$dir/austausch-dok";
mkdir("$dir/austausch-dok/anfragen", 0770, true);
$mailRein = function (string $id, array $payload) use ($dir, $pub): void {
    $roh = json_encode(['typ' => 'email', 'received_at' => '2026-12-20T08:05:00+01:00', 'payload' => $payload + ['quelle' => 'email', '_kienzlefon' => ['erstellt_am' => '2026-12-20T08:05:00+01:00']]]);
    $sk = random_bytes(32);
    $iv = random_bytes(12);
    openssl_public_encrypt($sk, $ek, openssl_pkey_get_public((string)file_get_contents($pub)), OPENSSL_PKCS1_OAEP_PADDING);
    $ct = openssl_encrypt($roh, 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
    file_put_contents("$dir/austausch-dok/anfragen/$id.json.enc", json_encode(['v' => 2, 'cipher' => 'AES-256-GCM', 'ek' => base64_encode($ek), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct), 'tag' => base64_encode($tag)]));
};
$mId = '20261220_080500_mail-0a1b2c3d4e5f';
$sId = '20261220_080600_mails-0a1b2c3d4e60';
$mailRein($mId, ['email' => 'erika@example.org', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'betreff' => 'Bitte um Rückruf', 'anliegen' => "Guten Tag,\nich brauche einen Termin.\nhttps://example.org/x",
    'anhaenge' => [['nr' => 1, 'name' => 'befund.pdf', 'groesse' => 20480, 'seiten' => 2]], 'gesperrt' => ['rechnung.exe'], 'echt' => 'nein', 'spam' => ['punkte' => 1, 'spam' => false, 'gruende' => []], 'mail_kennung' => $mId, 'an' => ['rezept@example.org'], 'antwort_id' => '<abc.123@mail.example.org>']);
$vId = '20261220_080700_mails-0a1b2c3d4e61';
$mailRein($vId, ['email' => 'x@example.org', 'vorname' => '', 'nachname' => '', 'betreff' => 'Rechnung', 'anliegen' => 'Anbei', 'anhaenge' => [], 'gesperrt' => [], 'viren' => ['Rechnung.pdf'], 'echt' => '',
    'spam' => ['punkte' => 6, 'spam' => true, 'gruende' => ['Virus im Anhang']], 'mail_kennung' => $vId]);
$mailRein($sId, ['email' => 'gewinn@example.org', 'vorname' => '', 'nachname' => '', 'betreff' => 'Sie haben gewonnen', 'anliegen' => 'Jetzt klicken', 'anhaenge' => [], 'gesperrt' => [], 'echt' => '',
    'spam' => ['punkte' => 8, 'spam' => true, 'gruende' => ['Kurzlink', 'typische Werbewörter']], 'mail_kennung' => $sId]);
$vorMail = Vorgaenge::anzahl();
$lm = Vorgaenge::liste($ks);
$em = array_values(array_filter($lm, fn($v) => $v['id'] === $mId));
check(count($em) === 1 && Vorgaenge::typText($em[0]) === 'E-Mail' && Vorgaenge::herkunft($mId) === 'email' && Vorgaenge::herkunft('20261130_071200_web-0a1b2c3d') === 'homepage'
    && Vorgaenge::herkunft('20261126_091400_000001') === 'anruf' && !array_filter($lm, fn($v) => $v['id'] === $sId), 'E-Mail als Anliegen unter „Neu“, Spam nicht: ' . json_encode(array_column($lm, 'id')));
$ls = Vorgaenge::liste($ks, 'spam');
$lv = array_values(array_filter($ls, fn($v) => $v['id'] === $vId));
check(count($lv) === 1 && str_contains(Ansicht::start($lv, 'spam', Vorgaenge::anzahl(), $lv[0], ['csrf' => $ks->csrf(), 'sms' => [], 'ich' => 'admin', 'waehlen' => false], null, null), 'Rechnung.pdf <small>Virus gefunden – der Anhang wurde gelöscht</small>'), 'befallener Anhang steht mit Namen am Anliegen');
Vorgaenge::loeschen($vId); Vorgaenge::loeschen($vId);
$ls = Vorgaenge::liste($ks, 'spam');
check(count($ls) === 1 && $ls[0]['id'] === $sId && Vorgaenge::anzahl()['spam'] === 1 && Vorgaenge::anzahl()['neu'] === $vorMail['neu'], 'Spam liegt im eigenen Bereich und zählt nicht unter „Neu“');
$html = Ansicht::start($lm, 'neu', Vorgaenge::anzahl(), $em[0], ['csrf' => $ks->csrf(), 'sms' => ['bereit' => true, 'mail_bereit' => true, 'praxis' => 'Praxis Beispiel'], 'ich' => 'admin', 'waehlen' => false], null, null);
check(str_contains($html, 'data-quelle="email"') && str_contains($html, 'data-quelle="anruf"') && str_contains($html, 'class="vg-chips tf-blasen"') && str_contains($html, 'data-gruppe="email"') && preg_match('/<button[^>]*data-gruppe="email"[^>]*>.*?E-Mail <span class="n">\d+<\/span>/s', $html) === 1 && !str_contains($html, 'data-art="">Alle') && str_contains($html, 'Bitte um Rückruf')
    && str_contains($html, 'ich brauche einen Termin.<br />') && !str_contains($html, '<a href="https://example.org/x"') && str_contains($html, 'befund.pdf') && str_contains($html, '2 Seiten')
    && str_contains($html, 'rechnung.exe') && str_contains($html, 'Absender nicht bestätigt') && str_contains($html, 'value="vorgang-anhaenge"') === false && str_contains($html, 'name="aktion" value="vorgang-mail"')
    && !str_contains($html, 'value="vorgang-sms"') && str_contains($html, 'rows="12"') && str_contains($html, 'maxlength="' . Vorgaenge::MAIL_MAX . '"') && str_contains($html, 'Mit freundlichen Grüßen<br />')
    && str_contains($html, 'Als Spam einordnen') && str_contains($html, '>Spam <span class="n">1</span></a>') && str_contains($html, 'von erika@example.org'), 'E-Mail-Anliegen auf der Seite: Blasen, Text ohne Verweise, Anhänge, Antwort per E-Mail statt SMS');
$html = Ansicht::start($ls, 'spam', Vorgaenge::anzahl(), $ls[0], ['csrf' => $ks->csrf(), 'sms' => ['bereit' => true, 'mail_bereit' => true], 'ich' => 'admin', 'waehlen' => false], null, null);
check(str_contains($html, 'Spam-Verdacht') && str_contains($html, 'Kurzlink · typische Werbewörter') && str_contains($html, 'Kein Spam') && !str_contains($html, 'value="vorgang-mail"') && str_contains($html, 'gewinn@example.org'), 'Spam-Ansicht ohne Antwortfeld');
Vorgaenge::spamSetzen($sId, false);
check(count(Vorgaenge::liste($ks, 'spam')) === 0 && count(array_filter(Vorgaenge::liste($ks), fn($v) => $v['id'] === $sId)) === 1, '„Kein Spam“ holt die Nachricht nach „Neu“');
Vorgaenge::spamSetzen($mId, true);
check(array_column(Vorgaenge::liste($ks, 'spam'), 'id') === [$mId], 'von Hand als Spam eingeordnet');
Vorgaenge::spamSetzen($mId, false);
wirft(fn() => Vorgaenge::spamSetzen('20261126_091400_000001', true), 'Anruf als Spam');
// Stufe 2: jede Entscheidung geht als Rückmeldung an den lernenden Spamfilter in Dokumente (nur Kennung und ja/nein)
$lern = fn(string $id) => json_decode((string)@file_get_contents("$dir/austausch-dok/spam-lernen/$id.json"), true);
check($lern($sId) === ['kennung' => $sId, 'spam' => false] && $lern($mId) === ['kennung' => $mId, 'spam' => false] && !is_file("$dir/austausch-dok/spam-lernen/20261126_091400_000001.json")
    && decoct(fileperms("$dir/austausch-dok/spam-lernen/$sId.json") & 0777) === '660', 'Rückmeldung an den Spamfilter: ' . json_encode($lern($mId)));
Vorgaenge::spamSetzen($sId, true);
check($lern($sId)['spam'] === true, 'geänderte Entscheidung überschreibt die Rückmeldung');
Vorgaenge::spamSetzen($sId, false);
array_map('unlink', glob("$dir/austausch-dok/spam-lernen/*.json"));
// Ganzes Anliegen nach Dokumente geben und zurück (Zusage vom 20.12.2026): der Knopf erst, wenn Dokumente es annimmt (Ordner „wieder“)
$gId = '20261220_081000_mail-0a1b2c3d4e70';
$mailRein($gId, ['email' => 'erika@example.org', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'betreff' => 'Befund', 'anliegen' => 'Anbei mein Befund.', 'anhaenge' => [], 'gesperrt' => [], 'echt' => '', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []], 'mail_kennung' => $gId]);
$gSeite = static function () use ($ks, $gId): string { Vorgaenge::liste($ks); $x = Vorgaenge::eins($ks, $gId); return Ansicht::start([$x], 'neu', Vorgaenge::anzahl(), $x, ['csrf' => $ks->csrf(), 'sms' => [], 'ich' => 'admin', 'waehlen' => false], null, null); };
$gSeite();
check(!str_contains($gSeite(), 'vorgang-dokumente'), 'ältere Fassung von Dokumente: kein Knopf');
wirft(fn() => Vorgaenge::nachDokumente($ks, $gId, null), 'ältere Fassung von Dokumente');
mkdir("$dir/austausch-dok/wieder", 0770);
check(str_contains($gSeite(), 'value="vorgang-dokumente"') && is_file("$dir/austausch-dok/wieder/bereit"), 'Knopf „Nach Dokumente geben“; Dokumente weiß, dass es auch andersherum geht');
Vorgaenge::kommentieren($ks, $gId, 'Bitte in die Akte legen.');
Vorgaenge::nachDokumente($ks, $gId, ['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburt' => '1960-05-04', 'nummer' => '812']);
$gm = glob("$dir/austausch-dok/mail-stand/$gId-*.json");
$g = json_decode((string)file_get_contents($gm[0] ?? ''), true);
check(count($gm) === 1 && $g['stand'] === 'abgegeben' && $g['patient'] === ['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '1960-05-04', 'nummer' => '812'] && count($g['notizen']) === 1 && str_ends_with($g['notizen'][0], ': Bitte in die Akte legen.')
    && Vorgaenge::ort($gId) === 'papierkorb', 'Meldung mit Patient und Notiz, hier im Papierkorb: ' . json_encode($g, JSON_UNESCAPED_UNICODE));
wirft(fn() => Vorgaenge::nachDokumente($ks, $gId, null), 'nicht zweimal');
wirft(fn() => Vorgaenge::nachDokumente($ks, '20261126_091400_000001', null), 'Anruf');
// zurück: dasselbe Anliegen geht wieder auf, ohne Dokumente noch einmal etwas zu melden; Fremdes und Unbekanntes bewirkt nichts
foreach ([[$gId, $gId], ['x', '../x'], ['y', '20261220_081000_mail-ffffffffffff']] as [$n, $kn]) file_put_contents("$dir/austausch-dok/wieder/$n.json", json_encode(['kennung' => $kn]));
Vorgaenge::liste($ks);
check(Vorgaenge::ort($gId) === 'offen' && glob("$dir/austausch-dok/mail-stand/$gId-*.json") === $gm && !glob("$dir/austausch-dok/wieder/*.json") && count(Vorgaenge::kommentare($ks, $gId)) >= 1, 'aus Dokumente zurück: wieder offen');
// Dokumente hat die E-Mail nicht (mehr): Das Anliegen geht wieder auf und sagt, warum
unlink($gm[0]);
Vorgaenge::nachDokumente($ks, $gId, null);
file_put_contents("$dir/austausch-dok/wieder/$gId.json", json_encode(['kennung' => $gId, 'grund' => 'fehlt']));
$vorModul = $GLOBALS['tf_test_modul'] ?? null; $GLOBALS['tf_test_modul'] = $ks;
Vorgaenge::liste($ks);
$GLOBALS['tf_test_modul'] = $vorModul;
check(Vorgaenge::ort($gId) === 'offen' && str_contains(implode('|', array_column(Vorgaenge::kommentare($ks, $gId), 'text')), 'Dort gibt es diese E-Mail nicht mehr'), 'mit Grund zurück');
array_map('unlink', glob("$dir/austausch-dok/mail-stand/$gId-*.json") ?: []);
Vorgaenge::loeschen($gId); Vorgaenge::loeschen($gId);
array_map('unlink', glob("$dir/austausch-dok/mail-stand/$gId-*.json") ?: []);
@unlink("$dir/austausch-dok/spam-lernen/$gId.json");
// Antwort per E-Mail: geht an die Absenderadresse, mit Signatur; steht danach im Verlauf
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => true,
    'konten' => [['id' => '', 'absender' => 'praxis@example.org'], ['id' => '0a1b2c3d', 'absender' => 'Rezept@example.org'], ['id' => '0a1b2c3e', 'absender' => 'bogen@example.org']], 'standard' => '0a1b2c3e'], 'texte' => ['liste' => [], 'signatur' => "Ihr Praxisteam\nTel. 030 000000", 'uebernommen' => ['telefon']]]));
$km = new PraxisherzModul('telefon', $server, "$dir/verbindungen", "$dir/schluessel");
$vorherModul = $GLOBALS['tf_test_modul'] ?? null; $GLOBALS['tf_test_modul'] = $km;   // Signatur der Praxis kommt aus der Basis
$vorJobs = glob("$dir/nachrichten/*.json");
Vorgaenge::mailSenden($km, $mId, "Guten Tag Frau Beispiel,\n\nwir rufen Sie heute zurück.", 'Praxis Beispiel');
$neuJobs = array_values(array_diff(glob("$dir/nachrichten/*.json"), $vorJobs));
$job = $neuJobs ? json_decode((string)file_get_contents($neuJobs[0]), true) : [];
check(count($neuJobs) === 1 && (array)($job['an'] ?? []) === ['erika@example.org'] && ($job['betreff'] ?? '') === 'Re: Bitte um Rückruf' && str_contains((string)($job['text'] ?? ''), 'wir rufen Sie heute zurück.')
    && str_ends_with((string)($job['text'] ?? ''), "Ihr Praxisteam\nTel. 030 000000") && ($job['von'] ?? '') === '0a1b2c3d', 'Antwort als E-Mail an den Absender mit Signatur, von der Adresse, an die geschrieben wurde: ' . json_encode($job));
// „Rückgängig“ bei der Antwort: keine Marke, kein Verlauf, keine Meldung an Dokumente; das Anliegen steht wieder wie vorher
$meldungen = static fn(): array => array_map('basename', glob("$dir/austausch-dok/mail-stand/$mId-*.json") ?: []);
$marken = static fn(): array => json_decode((string)file_get_contents("$dir/daten/mail-marken.json"), true);
[$vorStand, $vorMeld, $vorMarken, $vorVerlauf] = [Vorgaenge::stand($mId), $meldungen(), $marken(), Vorgaenge::kommentare($km, $mId)];
$mjob = Vorgaenge::mailSenden($km, $mId, 'Zu schnell geschickt', 'Praxis Beispiel', null, null, 12);
Vorgaenge::erledigen($km, $mId, $mjob);
$neuMeld = array_map(static fn($f) => json_decode((string)file_get_contents("$dir/austausch-dok/mail-stand/$f"), true), array_values(array_diff($meldungen(), $vorMeld)));
check(array_column($neuMeld, 'stand') === ['antwort', 'erledigt'] && min(array_column($neuMeld, 'ab')) > time() + 8 && Vorgaenge::ort($mId) === 'erledigt', 'Meldungen warten, in ihrer Reihenfolge: ' . json_encode($neuMeld));
check(Vorgaenge::zuruecknehmen($km, $mId, $mjob) === ['art' => 'mail', 'geoeffnet' => true, 'akte' => false, 'schon' => false] && Vorgaenge::stand($mId) === $vorStand && $meldungen() === $vorMeld && $marken() === $vorMarken && !is_file("$dir/nachrichten/$mjob.json"), 'Antwort zurückgenommen');
$verlauf = Vorgaenge::kommentare($km, $mId);
check(count($verlauf) === count($vorVerlauf) + 1 && end($verlauf)['text'] === 'hat die E-Mail zurückgenommen, nicht verschickt', 'Verlauf der E-Mail');
check(Vorgaenge::zuruecknehmen($km, $mId, $mjob)['schon'] && $meldungen() === $vorMeld && count(Vorgaenge::kommentare($km, $mId)) === count($verlauf), 'E-Mail: zweiter Klick');
$lag = array_map(static fn($f) => [$f, (string)file_get_contents($f)], [...glob("$dir/austausch-dok/mail-stand/$mId-*.json"), "$dir/austausch-dok/spam-lernen/$mId.json"]);
// Rückmeldung an den Spamfilter wie vorher: eine liegende Wertung bleibt, sonst keine
foreach ([true, false, null] as $w) {
    $w === null ? @unlink("$dir/austausch-dok/spam-lernen/$mId.json") : Vorgaenge::spamMelden($mId, $w);
    $mjob = Vorgaenge::mailSenden($km, $mId, 'Probe', 'Praxis Beispiel', null, null, 12);
    Vorgaenge::erledigen($km, $mId, $mjob);
    Vorgaenge::zuruecknehmen($km, $mId, $mjob);
    check(($lern($mId)['spam'] ?? null) === $w, 'Spam-Wertung wieder wie vorher: ' . json_encode($w));
}
// Noch liegende Meldungen mit hoher Nummer (frühere Fassung: Zufall): keine wird ersetzt, die Reihenfolge stimmt
foreach (['f0000000', 'ffffffff'] as $i => $hoch) {
    foreach ($meldungen() as $f) unlink("$dir/austausch-dok/mail-stand/$f");
    file_put_contents("$dir/austausch-dok/mail-stand/$mId-$hoch.json", json_encode(['kennung' => $mId, 'stand' => 'offen', 'zeit' => time(), 'name' => '']));
    foreach (['antwort', 'erledigt', 'offen'] as $st) Vorgaenge::mailMelden($mId, $st, 'X', $st === 'antwort' ? 'Text' : '');
    $st = array_map(static fn($f) => json_decode((string)file_get_contents("$dir/austausch-dok/mail-stand/$f"), true)['stand'], $meldungen());
    check(count($st) === 4 && ($i === 1 || $st === ['offen', 'antwort', 'erledigt', 'offen']), "Meldungen neben $hoch: " . json_encode($st));
}
foreach ($meldungen() as $f) unlink("$dir/austausch-dok/mail-stand/$f");
foreach ($lag as [$f, $inhalt]) { file_put_contents($f, $inhalt); chmod($f, 0660); }
$html = Ansicht::start([$x = Vorgaenge::eins($km, $mId)], 'neu', Vorgaenge::anzahl(), $x, ['csrf' => $km->csrf(), 'sms' => ['bereit' => true, 'mail_bereit' => true], 'ich' => 'admin', 'waehlen' => false, 'entwurf' => ['id' => $mId, 'an' => '', 'von' => '', 'text' => 'Zu schnell geschickt']], null, null);
check(str_contains($html, '>Zu schnell geschickt</textarea>'), 'Text der Antwort wieder im Feld');
// Regel für den Absender: Adresse, an die geschrieben wurde > Standard des Moduls > erste Verbindung; von Hand wählbar
$ohneAn = ['daten' => ['an' => ['fremd@example.org']]];
check(Vorgaenge::mailAbsender($km, $nach = Vorgaenge::eins($km, $mId)) === ['0a1b2c3d', 'Rezept@example.org'] && Vorgaenge::mailAbsender($km, $ohneAn) === ['0a1b2c3e', 'bogen@example.org']
    && Vorgaenge::mailAbsender($km, $nach, '') === ['', 'praxis@example.org'] && Vorgaenge::mailAbsender($km, $nach, 'ffffffff') === ['0a1b2c3d', 'Rezept@example.org'], 'Regel für die Absenderadresse');
$html = Ansicht::start([$nach], 'neu', Vorgaenge::anzahl(), $nach, ['csrf' => $km->csrf(), 'sms' => ['bereit' => true, 'mail_bereit' => true, 'mail_konten' => $km->mailKonten(), 'mail_von' => '0a1b2c3d'], 'ich' => 'admin', 'waehlen' => false], null, null);
check(str_contains($html, '<select name="von"') && str_contains($html, '<option value="0a1b2c3d" selected>Rezept@example.org</option>'), 'Auswahl der Absenderadresse an der Antwort');
// Empfänger wählbar (Wunsch des Nutzers 20.12.2026): Absender vorgewählt, Adresse des Patienten, im Text genannte; nie die Adresse der Praxis
$ev = ['daten' => ['quelle' => 'email', 'email' => 'erika@example.org', 'an' => ['rezept@example.org'],
    'anliegen' => "Bitte an meine neue Adresse <erika.neu@example.org> antworten, nicht an Rezept@example.org. Kopie: ERIKA@example.org."]];
check(Vorgaenge::mailEmpfaenger($ev, ['email' => 'e.beispiel@example.org']) === [['adresse' => 'erika@example.org', 'grund' => 'absender'], ['adresse' => 'e.beispiel@example.org', 'grund' => 'patient'],
    ['adresse' => 'erika.neu@example.org', 'grund' => 'text']] && Vorgaenge::mailEmpfaenger(['daten' => ['quelle' => 'telefon', 'email' => 'a@example.org']]) === [], 'mögliche Empfänger der Antwort');
check(str_contains(Ansicht::start([$ev + $nach], 'neu', Vorgaenge::anzahl(), ['daten' => $ev['daten'] + $nach['daten']] + $nach, ['csrf' => $km->csrf(), 'sms' => ['bereit' => true, 'mail_bereit' => true], 'ich' => 'admin', 'waehlen' => false], null, null),
    '<option value="erika@example.org" selected data-sms-frage="Nicht hinterlegt – senden?">erika@example.org (Absender)</option><option value="erika.neu@example.org" data-sms-frage="Nicht hinterlegt – senden?">'), 'Auswahl des Empfängers, Absender vorgewählt; keine Adresse beim Patienten hinterlegt: der Knopf fragt nach');
wirft(fn() => Vorgaenge::mailSenden($km, $mId, 'Text', '', null, 'fremd@example.org'), 'Antwort an eine fremde Adresse');
$nach = Vorgaenge::eins($km, $mId);
check(count((array)($nach['stand']['mail']['antworten'] ?? [])) === 1 && count(array_filter($nach['kommentare'], fn($x) => ($x['art'] ?? '') === 'mail' && str_contains((string)$x['text'], 'wir rufen Sie heute zurück'))) === 1, 'Antwort im Stand und im Verlauf');
check($lern($mId) === ['kennung' => $mId, 'spam' => false], 'beantwortete E-Mail zählt als erwünscht');
// Gesprächsfaden und Zustellfehler: Die Antwort trägt In-Reply-To und eine Marke; kommt sie als unzustellbar zurück, steht das am Anliegen
$marke = (string)($job['marke'] ?? '');
check(preg_match('/^[0-9a-f]{16}$/', $marke) === 1 && ($job['antwort_auf'] ?? '') === '<abc.123@mail.example.org>' && Vorgaenge::zurMarke($marke) === $mId && Vorgaenge::zurMarke('0000000000000000') === null
    && decoct(fileperms("$dir/daten/mail-marken.json") & 0777) === '600' && !str_contains((string)file_get_contents("$dir/daten/mail-marken.json"), 'example.org'), 'Antwort im selben Gesprächsfaden mit Marke: ' . json_encode($job));
Vorgaenge::verschieben($mId, 'erledigt');
@mkdir("$dir/austausch-dok/zustellfehler", 0770, true);
file_put_contents("$dir/austausch-dok/zustellfehler/$marke.json", json_encode(['marke' => $marke, 'code' => '5.1.1', 'zeit' => time()]));
file_put_contents("$dir/austausch-dok/zustellfehler/ffffffffffffffff.json", json_encode(['marke' => 'ffffffffffffffff', 'code' => '5.1.1', 'zeit' => time()]));
Vorgaenge::einsammeln();
$zf = Vorgaenge::eins($km, $mId);
check(($zf['ort'] ?? '') === 'offen' && ($zf['stand']['mail']['fehler']['code'] ?? '') === '5.1.1' && $zf['stand']['status'] === 'neu' && !glob("$dir/austausch-dok/zustellfehler/*.json")
    && Vorgaenge::zustellfehlerOffen() === 1, 'Zustellfehler: erledigtes Anliegen kommt mit Vermerk zurück: ' . json_encode($zf['stand']['mail'] ?? null));
check(count(array_filter(Vorgaenge::hinweise('/telefon', 'admin'), fn($x) => ($x['marke'] ?? '') === 'unzustellbar' && $x['stufe'] === 'err')) === 1, 'Hinweis „E-Mail kam nicht an“');
$html = Ansicht::start([$zf], 'neu', Vorgaenge::anzahl(), $zf, ['csrf' => $km->csrf(), 'sms' => ['bereit' => true, 'mail_bereit' => true], 'ich' => 'admin', 'waehlen' => false], null, null);
check(str_contains($html, 'Unzustellbar') && str_contains($html, 'Die Adresse gibt es nicht (mehr).') && str_contains($html, 'value="vorgang-zustell-gesehen"') && str_contains($html, '>unzustellbar</span>'), 'Zustellfehler steht am Anliegen und in der Liste');
Vorgaenge::zustellfehlerGesehen($mId);
// E-Mail-Archiv in Dokumente: Antwort und Stand werden gemeldet; legt Dokumente eine E-Mail in einen Ordner, verschwindet das unberührte Anliegen hier
$gemeldet = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/austausch-dok/mail-stand/$mId-*.json") ?: []);
$staende = array_column($gemeldet, 'stand');
sort($staende);
check(in_array('antwort', $staende, true) && in_array('erledigt', $staende, true) && in_array('offen', $staende, true) && !glob("$dir/austausch-dok/mail-stand/$sId-*.json"), 'Stand ans E-Mail-Archiv: ' . json_encode($staende));
$antwortMeldung = array_values(array_filter($gemeldet, fn($g) => $g['stand'] === 'antwort'))[0];
check(($antwortMeldung['text'] ?? '') !== '' && $antwortMeldung['kennung'] === $mId && decoct(fileperms(glob("$dir/austausch-dok/mail-stand/$mId-*.json")[0]) & 0777) === '660', 'Antwort mit Text an das Archiv');
array_map('unlink', glob("$dir/austausch-dok/mail-stand/*.json"));
$rId = '20261220_081500_mail-0a1b2c3d4e70';
$mailRein($rId, ['email' => 'rechnung@example.org', 'vorname' => '', 'nachname' => '', 'betreff' => 'Rechnung 12', 'anliegen' => 'Rechnung anbei.', 'anhaenge' => [], 'gesperrt' => [], 'echt' => 'ja', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []], 'mail_kennung' => $rId]);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($rId) === 'offen', 'neue E-Mail liegt offen');
@mkdir("$dir/austausch-dok/zurueck", 0770, true);
file_put_contents("$dir/austausch-dok/zurueck/$rId.json", json_encode(['kennung' => $rId, 'ab' => time() + 17]));
Vorgaenge::einsammeln();
check(Vorgaenge::ort($rId) === 'offen' && is_file("$dir/austausch-dok/zurueck/$rId.json"), 'in Dokumente eben erledigt: erst abholen, wenn „Rückgängig“ dort vorbei ist');
file_put_contents("$dir/austausch-dok/zurueck/$rId.json", json_encode(['kennung' => $rId]));
file_put_contents("$dir/austausch-dok/zurueck/$mId.json", json_encode(['kennung' => $mId]));
file_put_contents("$dir/austausch-dok/zurueck/x.json", '{"kennung": "20261126_091400_000001"}');
Vorgaenge::einsammeln();
check(Vorgaenge::ort($rId) === 'papierkorb' && Vorgaenge::ort($mId) === 'offen' && Vorgaenge::ort('20261126_091400_000001') !== 'papierkorb' && !glob("$dir/austausch-dok/zurueck/*.json")
    && !glob("$dir/austausch-dok/mail-stand/$rId-*.json"), 'Rücknahme: nur das unberührte E-Mail-Anliegen, ohne Rückmeldung an Dokumente');
$bleibt = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/austausch-dok/mail-stand/*.json") ?: []);
check(count($bleibt) === 1 && $bleibt[0]['kennung'] === $mId && $bleibt[0]['stand'] === 'bleibt', 'schon bearbeitetes Anliegen: „bleibt“ an Dokumente');
array_map('unlink', glob("$dir/austausch-dok/mail-stand/*.json"));
// Hängt ein vergeblicher Anruf an der E-Mail, bleibt das Anliegen liegen (sonst verschwände der Anruf mit)
Vorgaenge::verschieben($rId, 'offen');
Vorgaenge::anrufDazu($rId, ['a1' => time()]);
file_put_contents("$dir/austausch-dok/zurueck/$rId.json", json_encode(['kennung' => $rId]));
Vorgaenge::einsammeln();
check(Vorgaenge::ort($rId) === 'offen', 'Rücknahme mit angehängtem Anruf: bleibt offen');
array_map('unlink', glob("$dir/austausch-dok/mail-stand/*.json"));
Vorgaenge::verschieben($rId, 'papierkorb');
array_map('unlink', glob("$dir/austausch-dok/mail-stand/*.json"));
Vorgaenge::personenMelden([['login' => 'carla', 'admin' => false, 'rechte' => ['vorgaenge']], ['login' => 'bernd', 'admin' => false, 'rechte' => ['anrufe']], ['login' => 'admin', 'admin' => true, 'rechte' => []]]);
check(json_decode((string)file_get_contents("$dir/austausch-dok/anliegen-personen.json"), true) === ['personen' => ['admin', 'carla']], 'wer Anliegen lesen darf, steht für Dokumente bereit');
check(Vorgaenge::zustellfehlerOffen() === 0 && Vorgaenge::zustellGrund('5.2.2') === 'Das Postfach des Empfängers ist voll.' && str_contains(Vorgaenge::zustellGrund(''), 'nicht angenommen'), 'Zustellfehler gesehen');
// Der Patient antwortet auf die Antwort: das neue Anliegen verweist auf das frühere
$bId = '20261220_090500_mail-0a1b2c3d4e77';
$mailRein($bId, ['email' => 'erika@example.org', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'betreff' => 'Re: Bitte um Rückruf', 'anliegen' => 'Danke.', 'anhaenge' => [], 'gesperrt' => [], 'echt' => 'ja',
    'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []], 'mail_kennung' => $bId, 'bezug' => $marke]);
Vorgaenge::einsammeln();
$bz = Vorgaenge::eins($km, $bId);
$html = Ansicht::start([$bz], 'neu', Vorgaenge::anzahl(), $bz, ['csrf' => $km->csrf(), 'sms' => ['bereit' => true, 'mail_bereit' => true], 'ich' => 'admin', 'waehlen' => false], null, null);
check(str_contains($html, 'früheres Anliegen öffnen') && str_contains($html, '/?id=' . $mId . '"'), 'Antwort des Patienten verweist auf das frühere Anliegen');
Vorgaenge::loeschen($bId); Vorgaenge::loeschen($bId);
wirft(fn() => Vorgaenge::mailSenden($km, '20261126_091400_000001', 'Text', ''), 'E-Mail-Antwort auf einen Anruf');
wirft(fn() => Vorgaenge::mailSenden($km, $mId, '', ''), 'leere E-Mail');
// Anhänge in den Posteingang von Dokumente: Wunschdatei mit dem zugeordneten Patienten, nur einmal
$n = Vorgaenge::anhaengeUebernehmen($km, $mId, ['nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburt' => '1970-03-04', 'nummer' => '4711']);
$wunsch = json_decode((string)file_get_contents("$dir/austausch-dok/uebernehmen/$mId.json"), true);
check($n === 1 && ($wunsch['kennung'] ?? '') === $mId && ($wunsch['patient']['nummer'] ?? '') === '4711' && ($wunsch['patient']['geburtsdatum'] ?? '') === '1970-03-04'
    && is_array(Vorgaenge::eins($km, $mId)['stand']['mail']['uebernommen'] ?? null), 'Wunsch „Anhänge in den Posteingang“ geschrieben: ' . json_encode($wunsch));
wirft(fn() => Vorgaenge::anhaengeUebernehmen($km, $mId, null), 'Anhänge zweimal');
wirft(fn() => Vorgaenge::anhaengeUebernehmen($km, $sId, null), 'Nachricht ohne Anhänge');
array_map('unlink', glob("$dir/austausch-dok/spam-lernen/*.json"));
Vorgaenge::loeschen($mId);
check($lern($mId) === null, 'gelöschte erwünschte E-Mail lehrt den Filter nichts');
Vorgaenge::loeschen($mId);
Vorgaenge::spamSetzen($sId, true);
array_map('unlink', glob("$dir/austausch-dok/spam-lernen/*.json"));
Vorgaenge::loeschen($sId);
check($lern($sId) === ['kennung' => $sId, 'spam' => true], 'Spam in den Papierkorb = Spam gelernt');
Vorgaenge::loeschen($sId);
$sms = ['bereit' => true, 'praxis' => 'Praxis Beispiel', 'stand' => ['20261126_091400_000001' => ['stand' => 'gesendet', 'meldung' => '', 'zeit' => time()]]];
$v = Vorgaenge::liste($k);
$html = $alle($v, 'neu', $k->csrf(), $sms);
check(str_contains($html, 'SMS verschickt') && str_contains($html, 'value="+4930123456"') === false, 'Stand der SMS sichtbar, bei Festnetz kein SMS-Formular');
check(!str_contains($alle($v, 'neu', $k->csrf(), ['bereit' => false]), 'vorgang-sms'), 'ohne SMS-Zugang kein Formular');
// Rufgruppen-Seite (Entwurf C) mit erfundenem Stand.
$rg = ['bereit' => true, 'bestaetigt' => true, 'stand' => str_repeat('a', 64), 'revision' => 'r1:e:3', 'telefone' => [
    ['nummer' => '201', 'name' => 'Empfang', 'normal' => ['zugelassen' => true, 'standard' => true, 'stufe' => 0, 'jetzt' => true], 'specialist' => ['zugelassen' => true, 'standard' => true, 'stufe' => 0, 'jetzt' => false]],
    ['nummer' => '299', 'name' => 'Rotes <Telefon>', 'normal' => ['zugelassen' => false, 'standard' => false, 'stufe' => 0, 'jetzt' => false], 'specialist' => ['zugelassen' => true, 'standard' => true, 'stufe' => 0, 'jetzt' => true]]]];
Ansicht::$bereich = 'reihenfolge';
$reihe = Ansicht::rufgruppen($rg, 'x', true, null, null);
Ansicht::$bereich = '';
$html = Ansicht::rufgruppen($rg, 'x', true, null, null);
check(substr_count($html, 'tf-chip an') === 2 && str_contains($html, 'tf-chip aus') && str_contains($html, 'Rotes &lt;Telefon&gt;') && str_contains($html, '1 klingelt')
    && str_contains($reihe, 'name="tel[201][normal]" value="1" checked') && !str_contains($html, 'name="tel[201]') && str_contains($html, 'name="an" value="1"') && !str_contains($html, 'Steuerung startet'), 'Rufgruppen-Ansicht');
check(!str_contains(Ansicht::rufgruppen($rg, 'x', false, null, null), 'rufgruppen-speichern'), 'Standards nur für Admins sichtbar');
check(str_contains($html, 'value="rufgruppe-zulassen"><input type="hidden" name="gruppe" value="normal"><input type="hidden" name="nummer" value="299">') && str_contains($html, 'Ein Klick lässt sie zu')
    && !str_contains(Ansicht::rufgruppen($rg, 'x', false, null, null), 'rufgruppe-zulassen'), 'Graues Telefon: Admin lässt es mit einem Klick zu, andere nicht');
// Teilanliegen abhaken (ohne Patientendaten im Klartext-Stand) und Darstellung.
Vorgaenge::anliegenAbhaken($k, '20261126_091400_000001', 1, true);
$stand = Vorgaenge::stand('20261126_091400_000001');
check(isset($stand['anliegen']['1']['von']) && $stand['status'] === 'neu', 'Teilanliegen abgehakt');
$v = ['id' => '20261126_091400_000001', 'zeit' => '2026-11-26T09:14:00+01:00', 'typ' => 'mehrere_anliegen', 'ort' => 'offen', 'stand' => $stand, 'kommentare' => [],
    'daten' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'anliegen_liste' => [['typ' => 'rezeptbestellung', 'medikamente' => 'Ibuprofen 400'], ['typ' => 'termin', 'grund' => 'Kontrolle']]]];
$html = $alle([$v], 'neu', 'x', ['bereit' => false]);
check(substr_count($html, 'class="tf-haken"') === 1 && substr_count($html, 'class="tf-haken an"') === 1 && str_contains($html, 'tf-abgehakt') && str_contains($html, 'Ich übernehme</button>') && substr_count($html, '<section class="tf-einzeln') === 2, 'Teilanliegen in der Karte');
Vorgaenge::anliegenAbhaken($k, '20261126_091400_000001', 1, false);
check(Vorgaenge::stand('20261126_091400_000001')['anliegen'] === [], 'Haken entfernt');
wirft(fn() => Vorgaenge::kommentieren($k, '20261126_091400_000001', ' '), 'Leerer Kommentar');
// Anrufe: Auswertung der AMI-Antworten, Nummern, eigenes Telefon, Wählen (AMI nachgestellt).
$neb = [['nummer' => '201', 'name' => 'Empfang'], ['nummer' => '202', 'name' => 'Labor'], ['nummer' => '203', 'name' => 'Büro'], ['nummer' => '204', 'name' => 'Dr. Beispiel']];
$kan = [['response' => 'Success', 'eventlist' => 'start'],
    ['event' => 'CoreShowChannel', 'channel' => 'PJSIP/201-00000001', 'connectedlinenum' => '+491701234567', 'duration' => '00:04:12', 'channelstatedesc' => 'Up', 'context' => 'kfx-phone-queue'],
    ['event' => 'CoreShowChannel', 'channel' => 'PJSIP/kfx-leitung-l1-00000002', 'context' => 'kienzlefon-entry'],
    ['event' => 'CoreShowChannel', 'channel' => 'PJSIP/202-00000003', 'connectedlinenum' => '<unknown>', 'exten' => 's', 'channelstatedesc' => 'Ringing'],
    ['event' => 'CoreShowChannelsComplete']];
$ger = [['event' => 'DeviceStateChange', 'device' => 'PJSIP/201', 'state' => 'INUSE'], ['event' => 'DeviceStateChange', 'device' => 'PJSIP/202', 'state' => 'RINGING'],
    ['event' => 'DeviceStateChange', 'device' => 'PJSIP/203', 'state' => 'NOT_INUSE'], ['event' => 'DeviceStateChange', 'device' => 'PJSIP/204', 'state' => 'UNAVAILABLE']];
$que = [['event' => 'QueueEntry', 'queue' => 'praxis', 'position' => '2', 'calleridnum' => '0301112223', 'wait' => '75'],
    ['event' => 'QueueEntry', 'queue' => 'praxis', 'position' => '1', 'calleridnum' => '+491701234500', 'wait' => '160'],
    ['event' => 'QueueEntry', 'queue' => 'kienzlefon-sonder', 'position' => '1', 'calleridnum' => 'anonymous', 'wait' => '5']];
$a = Anrufe::auswerten($neb, $kan, $ger, $que);
check(array_column($a['telefone'], 'art') === ['belegt', 'klingelt', 'frei', 'aus'] && $a['telefone'][0]['partner'] === '+491701234567' && $a['telefone'][0]['dauer'] === '4:12', 'Telefone ausgewertet');
check($a['sprachmenue'] === 1 && array_column($a['warteschlange'], 'nummer') === ['+491701234500', '0301112223', 'unbekannt'] && $a['warteschlange'][0]['warten'] === '2:40'
    && $a['warteschlange'][0]['wahl'] === '01701234500' && $a['warteschlange'][2]['wahl'] === '', 'Warteschlange ausgewertet');
check(Anrufe::nummerNormal('+49 30 123-456') === '030123456' && Anrufe::nummerNormal('+33 1 23456') === '0033123456' && Anrufe::nummerNormal('030;rm') === null && Anrufe::nummerNormal('12') === null, 'Nummern');
$html = Ansicht::anrufeStand(['laeuft' => true] + $a, 'x', true);
check(str_contains($html, '2 warten') === false && str_contains($html, '3 warten') && str_contains($html, 'value="01701234500"') && str_contains($html, 'ROT') && str_contains($html, 'tf-tel-klingelt')
    && str_contains($html, 'Im Sprachmenü: 1') && str_contains($html, '<strong>+491701234567</strong><small>4:12</small>'), 'Live-Teil');
check(!str_contains(Ansicht::anrufeStand(['laeuft' => true] + $a, 'x', false), 'name="aktion" value="anrufen"'), 'Ohne Recht kein Rückruf-Knopf');
check(str_contains(Ansicht::anrufeStand(['laeuft' => false, 'fehler' => 'Die Telefonanlage antwortet nicht.'], 'x', true), 'keine Verbindung'), 'Anlage aus');
$gesendet = [];
Anrufe::$ami = function (string $name, array $felder) use (&$gesendet) { $gesendet[] = [$name, $felder]; return [['response' => 'Success']]; };
$cfgA = ['nebenstellen' => $neb];
wirft(fn() => Anrufe::waehlen($k, $cfgA, '0301234567'), 'Wählen ohne eigenes Telefon', 'Ihr Telefon auswählen');
wirft(fn() => Anrufe::meinTelefonSetzen($k, $cfgA, '999'), 'Unbekanntes Telefon');
Anrufe::meinTelefonSetzen($k, $cfgA, '203');
check(Anrufe::meinTelefon($k, $cfgA) === '203', 'Mein Telefon gespeichert');
// Hot Desking: Das Telefon gehört zum Arbeitsplatz und gilt dort für jede Person; ohne Zuordnung bleibt das eigene Telefon.
wirft(fn() => Anrufe::meinTelefonSetzen($k, $cfgA, '203', true), 'Platz-Telefon ohne Arbeitsplatz', 'Arbeitsplatz');
$amPlatz = fn(string $wer, string $platz) => new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => $wer, 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => $platz, 'name' => 'Empfang 1', 'online' => true]))] + $server, "$dir/verbindungen", "$dir/schluessel");
$andere = array_values(array_filter(array_column($neb, 'nummer'), fn($n) => (string)$n !== '203'))[0];
Anrufe::meinTelefonSetzen($amPlatz('admin', 'p1'), $cfgA, (string)$andere, true);
check(Anrufe::meinTelefon($amPlatz('admin', 'p1'), $cfgA) === (string)$andere && Anrufe::platzTelefon($amPlatz('admin', 'p1'), $cfgA) === (string)$andere, 'Hot Desking: Telefon des Arbeitsplatzes geht vor');
check(Anrufe::meinTelefon($amPlatz('carla', 'p1'), $cfgA) === (string)$andere, 'Hot Desking: gilt für jede Person an diesem Platz');
check(Anrufe::meinTelefon($amPlatz('admin', 'p2'), $cfgA) === '203' && Anrufe::meinTelefon($k, $cfgA) === '203', 'Hot Desking: anderer Platz ohne Zuordnung → eigenes Telefon');
check(str_contains(Ansicht::anrufe(['laeuft' => false], ['csrf' => 'x', 'waehlen' => true, 'cfg' => $cfgA, 'mein' => (string)$andere, 'platz' => ['id' => 'p1', 'name' => 'Empfang 1', 'online' => true], 'platz_telefon' => (string)$andere], null, null), 'Telefon am Arbeitsplatz „Empfang 1“'), 'Hot Desking: Auswahl auf der Seite Anrufe');
Anrufe::meinTelefonSetzen($amPlatz('admin', 'p1'), $cfgA, '', true);
check(Anrufe::meinTelefon($amPlatz('carla', 'p1'), $cfgA) === '', 'Hot Desking: Zuordnung entfernt');
// Telefon je PC aus der Basis (Einrichtung → Arbeitsplätze, Wunsch des Nutzers 21.12.2026): pc-telefon.json ersetzt die eigene Zuordnung
Anrufe::meinTelefonSetzen($amPlatz('admin', 'p2'), $cfgA, '203', true);
Anrufe::$basisOrdner = "$dir/ap-telefon";
mkdir(Anrufe::$basisOrdner);
Anrufe::telefoneMelden($cfgA);
$tm = json_decode((string)file_get_contents("$dir/ap-telefon/telefone.json"), true);
check($tm['format'] === 1 && in_array('203', array_column($tm['telefone'], 'nummer'), true) && $tm['plaetze'] === ['p2' => '203'], 'Telefone und bisherige Zuordnung an die Basis');
check(Anrufe::basisTelefone() === null && Anrufe::meinTelefon($amPlatz('carla', 'p2'), $cfgA) === '203', 'ohne Datei der Basis gilt die eigene Zuordnung');
file_put_contents("$dir/ap-telefon/pc-telefon.json", json_encode(['format' => 1, 'telefone' => ['p1' => (string)$andere, '../x' => '203']]));
check(Anrufe::basisTelefone() === ['p1' => (string)$andere], 'Datei der Basis geprüft');
check(Anrufe::meinTelefon($amPlatz('carla', 'p1'), $cfgA) === (string)$andere && Anrufe::platzTelefon($amPlatz('carla', 'p2'), $cfgA) === '', 'Zuordnung der Basis gilt, die eigene nicht mehr');
wirft(fn() => Anrufe::meinTelefonSetzen($amPlatz('admin', 'p1'), $cfgA, '203', true), 'Platz-Telefon nur noch in der Basis', 'legt ein Admin');
check(str_contains(Ansicht::anrufe(['laeuft' => false], ['csrf' => 'x', 'waehlen' => true, 'cfg' => $cfgA, 'mein' => (string)$andere, 'platz' => ['id' => 'p1', 'name' => 'Empfang 1', 'online' => true], 'platz_telefon' => (string)$andere], null, null), 'Telefon an diesem PC („Empfang 1“)'), 'Seite Anrufe zeigt das Telefon des PCs nur an');
unlink("$dir/ap-telefon/pc-telefon.json");
Anrufe::meinTelefonSetzen($amPlatz('admin', 'p2'), $cfgA, '', true);
Anrufe::$basisOrdner = '';
check(str_contains(Anrufe::waehlen($k, $cfgA, '+49 30 1234567'), 'Telefon 203 wählt'), 'Wählen');
$gesendet = array_values(array_filter($gesendet, fn($g) => $g[0] !== 'CoreShowChannels'));
check($gesendet[0][0] === 'Originate' && $gesendet[0][1]['Channel'] === 'PJSIP/203' && $gesendet[0][1]['Exten'] === '0301234567' && $gesendet[0][1]['Context'] === 'kfx-phone-local', 'Originate-Auftrag');
// Wählen vom PC (Wunsch des Nutzers 20.12.2026): Das Telefon nimmt selbst an (Vermerk im Anruf der Anlage), je Telefon abschaltbar
check(($gesendet[0][1]['Variable'] ?? null) === Anrufe::DIREKT && count(Anrufe::DIREKT) === 2, 'Wählen: Vermerk „selbst annehmen“');
$cfgOhne = ['nebenstellen' => array_map(fn($n) => (string)$n['nummer'] === '203' ? ['direkt' => false] + $n : $n, $neb)];
$gesendet = [];
check(str_contains(Anrufe::waehlen($k, $cfgOhne, '0301234567'), 'klingelt gleich') && !isset($gesendet[1][1]['Variable']), 'Wählen ohne „selbst annehmen“: Telefon klingelt zuerst');
// Rauswählen, während die Warteschlange klingelt (Wunsch des Nutzers 21.12.2026): Klingeln hindert nicht, ein Gespräch schon
$kanaele = [];
$vorher = Anrufe::$ami;
Anrufe::$ami = function (string $name, array $felder) use (&$gesendet, &$kanaele) { $gesendet[] = [$name, $felder]; return $name === 'CoreShowChannels' ? $kanaele : [['response' => 'Success']]; };
$kanaele = [['event' => 'CoreShowChannel', 'channel' => 'PJSIP/203-0000001a', 'channelstatedesc' => 'Ringing']];
$gesendet = [];
check(str_contains(Anrufe::waehlen($k, $cfgA, '0301234567'), 'wählt') && $gesendet[1][0] === 'Originate', 'Wählen vom PC, während die Warteschlange am Telefon klingelt');
$kanaele = [['event' => 'CoreShowChannel', 'channel' => 'PJSIP/203-0000001b', 'channelstatedesc' => 'Up'], ['event' => 'CoreShowChannel', 'channel' => 'PJSIP/2030-0000001c', 'channelstatedesc' => 'Up']];
$gesendet = [];
wirft(fn() => Anrufe::waehlen($k, $cfgA, '0301234567'), 'Wählen vom PC im Gespräch', 'im Gespräch');
check(count($gesendet) === 1, 'Im Gespräch kein Originate');
$kanaele = [['event' => 'CoreShowChannel', 'channel' => 'PJSIP/2030-0000001c', 'channelstatedesc' => 'Up']];
check(str_contains(Anrufe::waehlen($k, $cfgA, '0301234567'), 'wählt'), 'Gespräch an einem anderen Telefon hindert nicht');
Anrufe::$ami = $vorher;
// Link tel:… vom PC (Agent): Telefon des Arbeitsplatzes wählt; ohne Telefon am Platz nur der Link zur Seite, nie ein fremdes Telefon
Anrufe::meinTelefonSetzen($amPlatz('admin', 'p1'), $cfgA, (string)$andere, true);
$gesendet = [];
check(Anrufe::telLink($cfgA, ['action' => 'waehlen', 'nummer' => '+49 30 1234567', 'arbeitsplatz' => 'p1'], 'praxisherz.example.org') === ['ok' => true]
    && $gesendet[1][1]['Channel'] === 'PJSIP/' . $andere && $gesendet[1][1]['Exten'] === '0301234567' && $gesendet[1][1]['Variable'] === Anrufe::DIREKT, 'tel-Link: Telefon des Arbeitsplatzes wählt direkt');
$gesendet = [];
$tl = Anrufe::telLink($cfgA, ['action' => 'waehlen', 'nummer' => '0301234567', 'arbeitsplatz' => 'p2'], 'praxisherz.example.org');
check(!$gesendet && str_starts_with($tl['url'] ?? '', 'https://praxisherz.example.org/') && str_ends_with($tl['url'], '/?waehlen=0301234567'), 'tel-Link ohne Telefon am Platz: Seite mit der Nummer, nichts gewählt');
check(!$gesendet && isset(Anrufe::telLink($cfgA, ['nummer' => '0301234567', 'arbeitsplatz' => '../x'], 'praxisherz.example.org')['url']), 'tel-Link: ungültige Kennung des PCs wählt nicht');
// Warum kam am PC kein Fenster „Akte öffnen“? (Wunsch des Nutzers 21.12.2026) – Anzeige ohne Nummern
check(str_contains(Ansicht::anrufStand(), 'Noch kein Anruf von außen'), 'Anrufstand leer');
file_put_contents(Anlage::$data . '/anruf-stand.json', json_encode([['zeit' => 1_766_300_000, 'telefon' => '201', 'plaetze' => 1, 'grund' => 'unbekannt'],
    ['zeit' => 1_766_299_000, 'telefon' => '202', 'plaetze' => 0, 'grund' => 'kein_platz'], ['zeit' => 1, 'telefon' => '<x>', 'grund' => 'angeboten'], ['zeit' => 2, 'telefon' => '203', 'grund' => 'erfunden']]));
$as = Ansicht::anrufStand();
check(str_contains($as, 'Nummer zu keinem Patienten') && str_contains($as, 'gehört noch zu keinem PC') && substr_count($as, '<tr><td>') === 2 && !str_contains($as, '&lt;x&gt;'), 'Anrufstand: Gründe, Ungültiges weggelassen');
$adm = Ansicht::$admin;
Ansicht::$admin = true;
check(str_contains(Ansicht::anrufStand(), 'href="/hilfe/arbeitsplatz#zuordnung">PC zuordnen</a>'), 'Anrufstand: direkter Weg zur Zuordnung');
Ansicht::$admin = $adm;
@unlink(Anlage::$data . '/anruf-stand.json');
check(Anrufe::pcFavoriten() === ['kurztaste' => true, 'favoriten' => []], 'ohne Einstellung: keine Favoriten, Tastenkürzel an');
Anrufe::pcFavoritenSpeichern([['Labor', '030 123456'], ['', '']], false);
check(Anrufe::pcFavoriten() === ['kurztaste' => false, 'favoriten' => [['name' => 'Labor', 'nummer' => '030123456']]], 'Favoriten gespeichert');
wirft(fn() => Anrufe::pcFavoritenSpeichern(array_fill(0, Anrufe::PC_FAVORITEN_MAX + 1, ['x', '030123']), true), 'zu viele Favoriten');
wirft(fn() => Anrufe::telLink($cfgA, ['nummer' => '*21*030#', 'arbeitsplatz' => 'p1'], 'praxisherz.example.org'), 'tel-Link: ungültige Nummer');
Anrufe::meinTelefonSetzen($amPlatz('admin', 'p1'), $cfgA, '', true);
$gesendet = [[null, []]];
wirft(fn() => Anrufe::waehlen($k, $cfgA, '0301234567;Hangup'), 'Ungültige Nummer');
// Warteschlange an/ab: Zustand aus QueueStatus, Umschalten für das eigene Telefon (wie die Taste am Telefon)
$mit = Anrufe::auswerten($neb, $kan, $ger, [['event' => 'QueueMember', 'queue' => 'praxis', 'location' => 'PJSIP/201', 'stateinterface' => 'PJSIP/201', 'paused' => '0'],
    ['event' => 'QueueMember', 'queue' => 'praxis', 'location' => 'PJSIP/203', 'stateinterface' => 'PJSIP/203', 'paused' => '1'], ['event' => 'QueueMember', 'queue' => 'andere', 'location' => 'PJSIP/204', 'paused' => '1']]);
check(array_column($mit['telefone'], 'schlange') === ['an', 'aus', 'ab', 'aus'], 'Warteschlange: angemeldet, abgemeldet, kein Mitglied');
// Ohne DeviceStateList (Modul res_manager_devicestate fehlte): Zustand aus der Warteschlange statt „nicht angemeldet“.
$ohne = Anrufe::auswerten($neb, [], [['response' => 'Error', 'message' => 'Invalid/unknown command']], [['event' => 'QueueMember', 'queue' => 'praxis', 'location' => 'Local/201@kienzlefon-queue-member', 'stateinterface' => 'PJSIP/201', 'paused' => '0', 'status' => '1'],
    ['event' => 'QueueMember', 'queue' => 'kienzlefon-sonder', 'location' => 'Local/202@kienzlefon-queue-member', 'stateinterface' => 'PJSIP/202', 'paused' => '0', 'status' => '6'],
    ['event' => 'QueueMember', 'queue' => 'praxis', 'location' => 'Local/203@kienzlefon-queue-member', 'stateinterface' => 'PJSIP/203', 'paused' => '0', 'status' => '5']]);
check(array_column($ohne['telefone'], 'art') === ['frei', 'klingelt', 'aus', 'aus'] && array_column($ohne['telefone'], 'schlange') === ['an', 'aus', 'an', 'aus'], 'Gerätezustand aus der Warteschlange');
// Mitglieder der Warteschlange (Anlage nachgestellt): mit Sprachmenü Local-Kanäle von Kienzlefon – gepaust wird mit dieser Schnittstelle
$wsMitglieder = ['203' => 'Local/203@kienzlefon-queue-member'];
$wsAmi = function (string $name, array $felder) use (&$gesendet, &$wsMitglieder) {
    $gesendet[] = [$name, $felder];
    if ($name === 'QueueStatus') {
        $z = [['response' => 'Success']];
        foreach ($wsMitglieder as $nr => $ort) $z[] = ['event' => 'QueueMember', 'queue' => 'praxis', 'location' => $ort, 'stateinterface' => 'PJSIP/' . $nr, 'paused' => '0'];
        return $z;
    }
    if ($name === 'QueueAdd') $wsMitglieder[substr((string)$felder['Interface'], 6)] = (string)$felder['Interface'];
    return [['response' => 'Success']];
};
Anrufe::$ami = $wsAmi;
$gesendet = [];
check(str_contains(Anrufe::warteschlange($k, $cfgA, false), 'Telefon 203 ist von der Warteschlange abgemeldet') && $gesendet[0] === ['QueueStatus', ['Queue' => 'praxis']]
    && $gesendet[1] === ['QueuePause', ['Interface' => 'Local/203@kienzlefon-queue-member', 'Paused' => 'true', 'Reason' => 'Praxisherz']], 'Warteschlange abmelden (Schnittstelle von Kienzlefon)');
check(str_contains(Anrufe::warteschlange($k, $cfgA, true), 'angemeldet') && $gesendet[3][1]['Paused'] === 'false', 'Warteschlange anmelden');
$wsMitglieder = ['203' => 'PJSIP/203'];
$gesendet = [];
Anrufe::warteschlange($k, $cfgA, false);
check($gesendet[1][1]['Interface'] === 'PJSIP/203', 'ohne Sprachmenü: PJSIP');
// Nicht in der Warteschlange: „Anmelden“ nimmt es auf – ohne Rufgruppen direkt, mit Rufgruppen über „Normal“ (nur wenn zugelassen)
$wsMitglieder = [];
$gesendet = [];
check(str_contains(Anrufe::warteschlange($k, $cfgA, false), 'steht nicht in der Warteschlange') && count($gesendet) === 1, 'nicht Mitglied: abmelden tut nichts');
Anrufe::$gruppen = fn(string $was, array $p) => $was === 'lesen' ? ['bereit' => false] : 'x';
check(str_contains(Anrufe::warteschlange($k, $cfgA, true), 'angemeldet') && $gesendet[2] === ['QueueAdd', ['Queue' => 'praxis', 'Interface' => 'PJSIP/203', 'StateInterface' => 'PJSIP/203', 'MemberName' => 'Telefon 203', 'Paused' => 'false']], 'ohne Rufgruppen: direkt aufgenommen');
$wsMitglieder = [];
$wsGeschaltet = [];
Anrufe::$gruppen = function (string $was, array $p) use (&$wsGeschaltet) {
    if ($was !== 'lesen') { $wsGeschaltet[] = $p; return 'ok'; }
    return ['bereit' => true, 'revision' => 'r7', 'telefone' => [['nummer' => '203', 'normal' => ['zugelassen' => true, 'jetzt' => false]], ['nummer' => '204', 'normal' => ['zugelassen' => false, 'jetzt' => false]]]];
};
check(str_contains(Anrufe::warteschlange($k, $cfgA, true), 'angemeldet') && $wsGeschaltet === [['gruppe' => 'normal', 'nummer' => '203', 'an' => '1', 'revision' => 'r7']], 'mit Rufgruppen: über „Normal“');
Anrufe::meinTelefonSetzen($k, $cfgA, '204');
wirft(fn() => Anrufe::warteschlange($k, $cfgA, true), 'nicht zugelassen', 'nicht zugelassen');
Anrufe::meinTelefonSetzen($k, $cfgA, '203');
Anrufe::$gruppen = null;
$wsMitglieder = ['203' => 'Local/203@kienzlefon-queue-member'];
Anrufe::$ami = fn(string $name) => $name === 'QueueStatus' ? [['event' => 'QueueMember', 'queue' => 'praxis', 'location' => 'Local/203@kienzlefon-queue-member', 'stateinterface' => 'PJSIP/203']] : [['response' => 'Error', 'message' => 'Interface not found']];
$abgelehnt = ''; try { Anrufe::warteschlange($k, $cfgA, false); } catch (RuntimeException $e) { $abgelehnt = $e->getMessage(); }
check(str_contains($abgelehnt, 'gehört nicht zur Warteschlange'), 'Anlage lehnt ab');
// Beim Abmelden am PC: nur mit eingeschalteter Einstellung; die nächste Anmeldung an dem Telefon meldet es wieder an
$gesendet = [];
Anrufe::$ami = $wsAmi;
check(!Anrufe::abmeldenAn() && Anrufe::beimAbmelden($k, $cfgA) === '' && $gesendet === [], 'Abmelden am PC: ohne Einstellung nichts');
Anrufe::abmeldenSetzen(true);
check(Anrufe::abmeldenAn() && Anrufe::beimAbmelden($k, $cfgA) === '203' && $gesendet[1] === ['QueuePause', ['Interface' => 'Local/203@kienzlefon-queue-member', 'Paused' => 'true', 'Reason' => 'Praxisherz']], 'Abmelden am PC meldet das Telefon ab');
check(Anrufe::nachAnmeldung($k, $cfgA) === '203' && $gesendet[3][1]['Paused'] === 'false' && Anrufe::nachAnmeldung($k, $cfgA) === '', 'Nächste Anmeldung meldet es einmal wieder an');
Anrufe::beimAbmelden($k, $cfgA);
Anrufe::warteschlange($k, $cfgA, false);
check(Anrufe::nachAnmeldung($k, $cfgA) === '', 'Von Hand abgemeldet bleibt abgemeldet');
check(strlen(Anrufe::abmeldenMarke('abc')) === 64 && Anrufe::abmeldenMarke('abc') !== Anrufe::abmeldenMarke('abd'), 'Marke je Sitzung');
Anrufe::abmeldenSetzen(false);
check(!Anrufe::abmeldenAn(), 'Einstellung wieder aus');
// Rufgruppen folgen der Person: Wunsch je Person; Telefon des Arbeitsplatzes wird an-, das vorige abgemeldet (Anlage nachgestellt)
$grStand = ['201' => ['normal' => false, 'specialist' => false], '202' => ['normal' => true, 'specialist' => false], '203' => ['normal' => false, 'specialist' => false], '204' => ['normal' => false, 'specialist' => false]];
$grAuftraege = [];
Anrufe::$gruppen = function (string $was, array $p) use (&$grStand, &$grAuftraege) {
    if ($was === 'lesen') {
        $t = [];
        foreach ($grStand as $nr => $g) $t[] = ['nummer' => (string)$nr, 'name' => 'x', 'normal' => ['zugelassen' => true, 'standard' => (string)$nr === '202', 'jetzt' => $g['normal']],
            'specialist' => ['zugelassen' => (string)$nr !== '204', 'standard' => false, 'jetzt' => $g['specialist']]];
        return ['ok' => true, 'bereit' => true, 'revision' => 'r' . count($grAuftraege), 'telefone' => $t];
    }
    $grAuftraege[] = $p['nummer'] . ':' . $p['gruppe'] . ':' . $p['an'] . ':' . $p['revision'];
    $grStand[$p['nummer']][$p['gruppe']] = $p['an'] === '1';
    return 'ok';
};
check(Anrufe::folgen($k, $cfgA) === '' && $grAuftraege === [], 'Rufgruppen folgen: ohne Wunsch nichts');
check(str_contains(Anrufe::folgenSetzen($k, $cfgA, true, true), 'Telefon 203 klingelt jetzt') && $grAuftraege === ['203:normal:1:r0', '203:specialist:1:r1'], 'Rufgruppen folgen: eigenes Telefon angemeldet (je Schritt neue Revision)');
check(Anrufe::folgen($k, $cfgA) === '203' && count($grAuftraege) === 2, 'Rufgruppen folgen: gleiches Telefon, nichts zu tun');
// Platzwechsel: Telefon des Arbeitsplatzes p3 ist 204 (ROT dort nicht zugelassen); das vorige 203 wird abgemeldet
Anrufe::meinTelefonSetzen($amPlatz('admin', 'p3'), $cfgA, '204', true);
check(Anrufe::folgen($amPlatz('admin', 'p3'), $cfgA) === '204' && array_slice($grAuftraege, 2) === ['203:normal:0:r2', '203:specialist:0:r3', '204:normal:1:r4'] && $grStand['204']['specialist'] === false, 'Rufgruppen folgen: Platzwechsel');
// Zweite Person mit demselben Wunsch am selben Telefon: Abmelden der ersten lässt es angemeldet; Standard-Telefone bleiben immer
Anrufe::folgenSetzen($amPlatz('carla', 'p3'), $cfgA, true, false);
$vorher = count($grAuftraege);
check(Anrufe::folgenEnde($amPlatz('admin', 'p3')) === '204' && count($grAuftraege) === $vorher && $grStand['204']['normal'] === true, 'Rufgruppen folgen: andere Person sitzt noch dort');
check(Anrufe::folgenEnde($amPlatz('carla', 'p3')) === '204' && $grStand['204']['normal'] === false && Anrufe::folgenEnde($amPlatz('carla', 'p3')) === '', 'Rufgruppen folgen: Abmelden am PC meldet das Telefon ab');
Anrufe::meinTelefonSetzen($amPlatz('carla', 'p4'), $cfgA, '202', true);
Anrufe::folgen($amPlatz('carla', 'p4'), $cfgA);
$vorher = count($grAuftraege);
check(Anrufe::folgenEnde($amPlatz('carla', 'p4')) === '202' && count($grAuftraege) === $vorher && $grStand['202']['normal'] === true, 'Rufgruppen folgen: Standard-Telefon bleibt angemeldet');
check(str_contains(Anrufe::folgenSetzen($k, $cfgA, false, false), 'folgen Ihnen nicht mehr') && Anrufe::folgenWunsch('admin') === ['normal' => false, 'specialist' => false, 'telefon' => ''], 'Rufgruppen folgen: ausgeschaltet');
Anrufe::meinTelefonSetzen($amPlatz('admin', 'p3'), $cfgA, '', true); Anrufe::meinTelefonSetzen($amPlatz('carla', 'p4'), $cfgA, '', true);
Anrufe::$gruppen = null;
$html = Ansicht::rufgruppen(['bereit' => true, 'bestaetigt' => true, 'revision' => 'r', 'stand' => 's', 'telefone' => [], 'folgen' => ['normal' => true, 'specialist' => false], 'mein' => '203'], 'x', false, null, null);
check(str_contains($html, 'name="aktion" value="rufgruppen-folgen"') && str_contains($html, 'name="normal" value="1" checked') && !str_contains($html, 'name="specialist" value="1" checked') && str_contains($html, 'Ihr Telefon jetzt: 203'), 'Rufgruppen folgen: Karte auf der Seite');
$html = Ansicht::anrufe(['laeuft' => true] + $mit, ['csrf' => 'x', 'waehlen' => true, 'cfg' => $cfgA, 'mein' => '203', 'schlange' => 'ab'], null, null);
check(str_contains($html, 'name="aktion" value="warteschlange"') && str_contains($html, 'Ich nehme keine Anrufe an') && str_contains($html, 'name="an" value="1"') && str_contains($html, 'role="switch" aria-checked="false"'), 'Schalter Warteschlange an/ab');
$html = Ansicht::anrufe(['laeuft' => true] + $mit, ['csrf' => 'x', 'waehlen' => true, 'cfg' => $cfgA, 'mein' => '203', 'schlange' => 'aus'], null, null);
check(str_contains($html, 'name="an" value="1"') && str_contains($html, 'title="Telefon 203 an der Warteschlange anmelden"'), 'Schalter auch ohne Mitgliedschaft');
$html = Ansicht::anrufe(['laeuft' => true] + $mit, ['csrf' => 'x', 'waehlen' => true, 'cfg' => $cfgA, 'mein' => '203', 'schlange' => 'an'], null, null);
check(str_contains($html, 'class="tf-annahme an"') && str_contains($html, 'name="an" value="0"') && str_contains($html, 'Ich nehme Anrufe an'), 'Schalter angemeldet');
check(!str_contains(Ansicht::anrufe(['laeuft' => true] + $mit, ['csrf' => 'x', 'waehlen' => true, 'cfg' => $cfgA, 'mein' => '203'], null, null), 'value="warteschlange"'), 'Ohne Recht oder Mitgliedschaft kein Knopf');
Anrufe::$ami = null;
// Seite „Telefonanlage“ für Admins: offene Kanäle (ohne Rufnummern) und Knopf mit Rückfrage.
$html = Ansicht::uebersicht(Anlage::laden(), ['laeuft' => true, 'gespraeche' => 2], true, false, null, null, '/anlage',
    [['kanal' => 'PJSIP/l2-0000000a', 'kontext' => 'kfx-trunk-in', 'zustand' => 'Up', 'dauer' => 5400]], $k->csrf());
check(str_contains($html, 'Offene Kanäle (1)') && str_contains($html, 'PJSIP/l2-0000000a') && str_contains($html, '1 Std. 30 Min.') && str_contains($html, 'value="kanaele-beenden"')
    && str_contains($html, 'data-frage="Alle offenen Gespräche und Faxe beenden?"'), 'Offene Kanäle mit Knopf');
check(!str_contains(Ansicht::uebersicht(Anlage::laden(), ['laeuft' => true], true, false, null, null, '/anlage'), 'kanaele-beenden'), 'Ohne Admin kein Knopf');
check(str_contains(Ansicht::uebersicht(Anlage::laden(), ['laeuft' => true], true, false, null, null, '/anlage', [], $k->csrf()), 'Keine offenen Kanäle.'), 'Keine offenen Kanäle');

// Zustand der Anlage: Eine Auskunft gilt einige Sekunden für alle Seiten und Leisten (jede frische startet mehrere Prozesse);
// nach einer Änderung an der Anlage und nach Ablauf der Frist wird frisch gefragt.
$fragen = 0;
$antwort = ['laeuft' => true, 'leitungen' => ['l1' => 'Registered'], 'telefone' => ['202' => 'Avail'], 'gespraeche' => 1, 'wartend' => 2];
Anlage::$runner = function (string $aktion, ?array $ein) use (&$fragen, &$antwort) { if ($aktion === 'status') { $fragen++; return $antwort; } return ['ok' => true, 'beendet' => 0, 'kanaele' => []]; };
Anlage::statusVergessen();
check(Anlage::status() === $antwort && Anlage::status() === $antwort && Anlage::status(Anlage::STATUS_GENAU) === $antwort && $fragen === 1, 'Zustand: drei Abfragen, eine Auskunft der Anlage');
check((fileperms("$dir/daten/status-zwischen.json") & 0777) === 0600, 'Zustand gemerkt (0600)');
$antwort['gespraeche'] = 0;
check(Anlage::status()['gespraeche'] === 1 && Anlage::status(0)['gespraeche'] === 0 && $fragen === 2 && Anlage::status()['gespraeche'] === 0 && $fragen === 2, 'Zustand: 0 fragt frisch und merkt das Ergebnis');
$alt = fn(int $s) => file_put_contents("$dir/daten/status-zwischen.json", json_encode(['zeit' => time() - $s, 'status' => ['laeuft' => true, 'gespraeche' => 7]]));
$alt(Anlage::STATUS_GENAU + 1);
check(Anlage::status()['gespraeche'] === 7 && Anlage::status(Anlage::STATUS_GENAU)['gespraeche'] === 0 && $fragen === 3, 'Zustand: Seiten mit Einzelheiten nehmen nur eine fast frische Auskunft');
$alt(Anlage::STATUS_FRIST + 1);
check(Anlage::status()['gespraeche'] === 0 && $fragen === 4, 'Zustand: nach der Frist frisch');
$alt(-60);
check(Anlage::status()['gespraeche'] === 0 && $fragen === 5, 'Zustand: Auskunft aus der Zukunft (Uhr verstellt) zählt nicht');
file_put_contents("$dir/daten/status-zwischen.json", '{"zeit":' . time() . ',"status":"kaputt"}');
check(Anlage::status()['laeuft'] === true && $fragen === 6, 'Zustand: beschädigte Datei zählt nicht');
Anlage::kanaele();
check(Anlage::status()['laeuft'] === true && $fragen === 6, 'Zustand: Lesen der Kanäle verwirft nichts');
Anlage::telefonDetails();
check(Anlage::status()['laeuft'] === true && $fragen === 6, 'Zustand: Angaben der Telefone lesen verwirft nichts');
Anlage::kanaeleBeenden();
check(!is_file("$dir/daten/status-zwischen.json") && Anlage::status()['laeuft'] === true && $fragen === 7, 'Zustand: nach einer Änderung an der Anlage frisch');
// Fragt gerade ein anderer Aufruf (Sperre gehalten), reicht dessen Vorgänger-Auskunft: Hängt die Anlage, stauen sich die Aufrufe nicht.
$halter = fopen("$dir/daten/status-zwischen.json.sperre", 'c');
check(flock($halter, LOCK_EX), 'Sperre für den Test');
$alt(Anlage::STATUS_FRIST + 5);
check(Anlage::status()['gespraeche'] === 7 && $fragen === 7, 'Zustand: während ein anderer fragt, die letzte Auskunft');
fclose($halter);
// Einstellungsseiten, die nur eine Marke zeigen, warten nicht: alte Auskunft sofort, frische erst nach der Antwort.
$spaeter = [];
Anlage::$nachher = function (Closure $f) use (&$spaeter): void { $spaeter[] = $f; };
check(Anlage::statusGleich()['gespraeche'] === 7 && $fragen === 7 && count($spaeter) === 1, 'Zustand: Marke sofort aus der letzten Auskunft');
$spaeter[0]();
check($fragen === 8 && Anlage::statusGleich()['gespraeche'] === 0 && $fragen === 8 && count($spaeter) === 1, 'Zustand: nach der Antwort frisch geholt, die nächste Seite zeigt ihn');
$alt(Anlage::STATUS_ALT + 1);
check(Anlage::statusGleich()['gespraeche'] === 0 && $fragen === 9 && count($spaeter) === 1, 'Zustand: zu alte Auskunft gilt nicht');
Anlage::$nachher = null;
// Leiste aus der Live-Auskunft: gleiche Zahl der Wartenden (nur „praxis“) und keine eigene Frage an anlage.py; antwortet die Live-Auskunft nicht,
// entscheidet die genaue Auskunft, nie eine gemerkte „läuft“ von vor dem Ausfall.
$leisteAmi = Anrufe::$ami;
$live = true;
$wartet = fn(string $q, int $p): array => ['event' => 'QueueEntry', 'queue' => $q, 'position' => (string)$p, 'calleridnum' => '0301234599', 'wait' => '5'];
Anrufe::$ami = function (string $name) use (&$live, $wartet): array {
    if (!$live) throw new RuntimeException('antwortet nicht');
    return $name === 'QueueStatus' ? [['response' => 'Success'], $wartet('praxis', 1), $wartet('kienzlefon-sonder', 1), $wartet('praxis', 2)] : [['response' => 'Success']];
};
$antwort['wartend'] = 2;
Anlage::statusVergessen();
$fragen = 0;
check(Anrufe::leiste($k, $cfg) === ['laeuft' => true, 'wartend' => 2] && Anrufe::leiste($k, $cfg)['wartend'] === 2 && $fragen === 0, 'Leiste: Zahl der Wartenden ohne eigene Auskunft der Anlage');
check(Anlage::status()['wartend'] === Anrufe::leiste($k, $cfg)['wartend'] && $fragen === 1, 'Leiste: gleiche Zahl wie die genaue Auskunft');
$live = false;
$antwort = ['laeuft' => false];
Anrufe::standVergessen();
$alt(Anlage::STATUS_GENAU + 1);
check(Anrufe::leiste($k, $cfg) === ['laeuft' => false] && $fragen === 2, 'Leiste: Anlage steht, die gemerkte Auskunft „läuft“ zählt nicht');
check(Anrufe::leiste($k, $cfg) === ['laeuft' => false] && $fragen === 2, 'Leiste: „läuft nicht“ wird nicht jedes Mal neu erfragt');
$antwort = ['laeuft' => true, 'gespraeche' => 0, 'wartend' => 1];
Anlage::statusVergessen();
check(Anrufe::leiste($k, $cfg)['wartend'] === 1 && $fragen > 2, 'Leiste: Live-Auskunft fehlt, die Anlage läuft aber');
$fragen = 0;
$live = true;
Anrufe::standVergessen();
check(Anrufe::leiste($k, $cfg)['wartend'] === 2 && $fragen === 0, 'Leiste: Anlage ist wieder da');
Anlage::kanaeleBeenden();
check(!is_file("$dir/daten/anrufe-zwischen"), 'Leiste: nach einer Änderung an der Anlage gilt auch der Live-Stand nicht mehr');
Anrufe::$ami = $leisteAmi;
Anlage::$runner = fn() => throw new RuntimeException('antwortet nicht');
Anlage::statusVergessen();
check(Anlage::status() === ['laeuft' => false], 'Zustand: Anlage antwortet nicht');
Anlage::$runner = null;
Anlage::statusVergessen();

// Gleichzeitig am selben Anliegen: Acht Aufrufe kommentieren, haken ab und wählen ihr Telefon im selben Augenblick – nichts geht verloren.
$vid = '20261126_101500_000009';
file_put_contents("$dir/daten/kienzlefon/vorgaenge/$vid.json.enc", '{}');
$los = microtime(true) + 1.0;
$arbeiter = [];
for ($n = 0; $n < 8; $n++) {
    $code = 'require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
        . ' use PraxisherzTelefon\{Anlage, Anrufe, Vorgaenge}; Anlage::$data = ' . var_export("$dir/daten", true) . ';'
        . ' $k = new PraxisherzModul("telefon", ' . var_export(['PRAXISHERZ_BENUTZER' => "person$n"] + $server, true) . ', ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' while (microtime(true) < ' . var_export($los, true) . ') usleep(500);'
        . ' for ($i = 0; $i < 5; $i++) { Vorgaenge::kommentieren($k, ' . var_export($vid, true) . ', "Notiz ' . $n . '-$i"); Vorgaenge::anliegenAbhaken($k, ' . var_export($vid, true) . ', ' . $n . ' * 5 + $i, true);'
        . ' Vorgaenge::dringend(' . var_export($vid, true) . ', true); Anrufe::meinTelefonSetzen($k, ' . var_export($cfgA, true) . ', "20" . ($i % 4 + 1)); }';
    $ob = dirname(__DIR__, 3) . PATH_SEPARATOR . $dir;
    $arbeiter[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . $ob, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes), $pipes];
}
foreach ($arbeiter as [$p, $pipes]) {
    $err = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    check(proc_close($p) === 0 && $err === '', 'Gleichzeitig: Aufruf ohne Fehler (' . $err . ')');
}
$texte = array_column(Vorgaenge::kommentare($k, $vid), 'text');
$st = Vorgaenge::stand($vid);
check(count($texte) === 40 && count(array_unique($texte)) === 40, 'Gleichzeitig: alle 40 Kommentare da (' . count($texte) . ')');
check(count($st['anliegen']) === 40 && $st['dringend'] === true, 'Gleichzeitig: alle 40 Haken da (' . count($st['anliegen']) . ')');
$pl = json_decode((string)file_get_contents("$dir/daten/plaetze.json"), true);
check(count(array_filter(array_keys($pl), fn($w) => str_starts_with((string)$w, 'person'))) === 8 && ($pl['admin'] ?? '') === '203', 'Gleichzeitig: Telefon jeder Person gemerkt');
check((fileperms("$dir/daten/plaetze.json") & 0777) === 0600 && (fileperms("$dir/daten/kienzlefon/vorgaenge/$vid.stand.json") & 0777) === 0600
    && (fileperms("$dir/daten/kienzlefon/vorgaenge/$vid.kommentare") & 0777) === 0600, 'Gleichzeitig: Dateien bleiben 0600');
check(glob("$dir/daten/kienzlefon/vorgaenge/.*.neu.*") === [] && glob("$dir/daten/.*.neu.*") === [], 'Keine Zwischendateien übrig');
// Verschieben nimmt Stand und Kommentare mit; eine Sperre darf im selben Aufruf verschachtelt genommen werden (Rücksprache = Kommentar + Stand).
Vorgaenge::verschieben($vid, 'erledigt');
check(Vorgaenge::ort($vid) === 'erledigt' && count(Vorgaenge::kommentare($k, $vid)) === 40 && count(Vorgaenge::stand($vid)['anliegen']) === 40, 'Erledigt: Stand und Kommentare ziehen mit');
check(Anlage::gesperrt('vorgaenge', fn() => Anlage::gesperrt('vorgaenge', fn() => 'innen')) === 'innen', 'Sperre verschachtelt');
wirft(fn() => Anlage::gesperrt('../x', fn() => 1), 'Name der Sperre geprüft');
try { Anlage::gesperrt('vorgaenge', fn() => throw new RuntimeException('x')); } catch (RuntimeException) {}
$frei = fopen("$dir/daten/vorgaenge.sperre", 'c');
check(flock($frei, LOCK_EX | LOCK_NB), 'Sperre nach einem Fehler wieder frei');
fclose($frei);
check(Vorgaenge::loeschen($vid) === false && Vorgaenge::loeschen($vid) === true && Vorgaenge::ort($vid) === null, 'Löschen: erst Papierkorb, dann endgültig');
// Rechte einer vorhandenen Datei bleiben beim Ersetzen erhalten.
file_put_contents("$dir/daten/probe.txt", 'a'); chmod("$dir/daten/probe.txt", 0640);
Anlage::atomar("$dir/daten/probe.txt", 'b');
check(file_get_contents("$dir/daten/probe.txt") === 'b' && (fileperms("$dir/daten/probe.txt") & 0777) === 0640, 'Ersetzen behält die Rechte');
// Gemeinsamer Zwischenstand der Anrufe: eine Auskunft für alle Browser, verschlüsselt, nach dem Schalten neu
$fragen = 0;
Anrufe::$ami = function (string $name, array $felder) use (&$fragen) { $fragen++; return $name === 'CoreShowChannels'
    ? [['event' => 'CoreShowChannel', 'channel' => 'PJSIP/201-0000001', 'channelstatedesc' => 'Up', 'connectedlinenum' => '0301234599', 'exten' => '201', 'duration' => '00:00:10']] : [['response' => 'Success']]; };
Anrufe::standVergessen();
$s1 = Anrufe::standGemerkt($k, $cfg);
$n1 = $fragen;
$s2 = Anrufe::standGemerkt($k, $cfg);
check($n1 > 0 && $fragen === $n1 && $s1 === $s2, 'Stand der Anrufe: zweite Abfrage aus dem Zwischenstand');
$roh = (string)file_get_contents("$dir/daten/anrufe-zwischen");
check($roh !== '' && !str_contains($roh, '0301234599') && !str_contains($roh, 'laeuft') && (fileperms("$dir/daten/anrufe-zwischen") & 0777) === 0600, 'Zwischenstand verschlüsselt und nur für das Modul lesbar');
touch("$dir/daten/anrufe-zwischen", time() - 60);
Anrufe::standGemerkt($k, $cfg);
check($fragen > $n1, 'alter Zwischenstand gilt nicht');
$n1 = $fragen;
Anrufe::standVergessen();
Anrufe::standGemerkt($k, $cfg);
check($fragen > $n1, 'nach dem Schalten neu gefragt');
echo "telefon.php: alles in Ordnung\n";
// Grund einer abgelehnten Anmeldung am Telefon (Wunsch des Nutzers 21.12.2026)
$ab = new ReflectionMethod(EinstAnsicht::class, 'ablehnung');
check(str_contains($ab->invoke(null, ['zeit' => 1766300000, 'grund' => 'Netz nicht erlaubt (Netz der Telefone)', 'adresse' => '198.51.100.7'], true), 'Netz nicht erlaubt')
    && str_contains($ab->invoke(null, [], true), 'keine Anmeldung') && $ab->invoke(null, [], false) === '', 'Grund der Ablehnung bzw. Hinweis auf Firewall/VPN');
echo "telefon.php: Ablehnung ok\n";
