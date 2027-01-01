<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Zusatzwerte am Termintag: Wunsch an die Kasse, nächster Schritt, „Blut abgenommen“, „Werte ändern“, Laborliste mit Ausdruck. Die Kasse ist nachgestellt (Schlüssel, labor.json, Stand); mit den echten Modulen:
// tests/php/labor_zusammen.php. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Ansicht, Anliegen, Karte, LaborAnsicht, Laborauftrag, Laborliste, Laborwunsch, Nachricht, Pflege, Speicher, TagAnsicht, Terminarten, Termine, Zeit};

$dir = einrichten();
foreach (['patienten', 'meldungen', 'austausch', 'kasse', 'kasse/stand'] as $o) mkdir("$dir/$o", 0770);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch"; Laborauftrag::$austausch = "$dir/kasse";
verbinden($dir, [['art' => 'urlaub', 'titel' => 'Fortbildung', 'von' => '2027-01-13', 'bis' => '2027-01-13']], [], ['texte' => ['rueck' => 0]]);
Speicher::$data = "$dir/daten"; $menue = rawurlencode((string)json_encode(['apps' => ['/kasse/' => 'Kasse'], 'ids' => ['/kasse/' => 'kasse']]));
$k = $GLOBALS['kal_test_modul'] = modul($dir, ['PRAXISHERZ_MENUE' => $menue]); $ohneKasse = modul($dir);
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
foreach ([['4711', 'Max', 'Mustermann', '1970-04-01', 'male'], ['4712', 'Eva', 'Beispiel', '1980-02-03', 'female'], ['4713', 'Kim', 'Probe', '1990-05-05', '']] as [$n, $v, $na, $g, $ge]) $rid[$n] = Verzeichnis::speichern(0, ['nummer' => $n, 'vorname' => $v, 'nachname' => $na, 'geburt' => $g], 'patient');
foreach (['4711' => 'male', '4712' => 'female'] as $n => $g) (new PDO('sqlite:' . $dir . '/patienten/patienten.sqlite'))->prepare('UPDATE patienten SET geschlecht = ? WHERE nummer = ?')->execute([$g, (string)$n]);
Verzeichnis::zuruecksetzen();
const EVA = ['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-02-03'];
const KIM = ['nummer' => '4713', 'vorname' => 'Kim', 'nachname' => 'Probe', 'geburtsdatum' => '1990-05-05'];
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$ja = static function (bool $gut, string $msg = ''): void { check($gut, $msg ?: 'Zeile ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']); };
$fehler = static fn(array $in, string $msg): string => scheitert(static fn() => $tun($in), InvalidArgumentException::class, $msg);

$art = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 5]); Speicher::tun('UPDATE terminarten SET labor = 1, aktiv = 1 WHERE kennung = ?', [$art]);
Terminarten::zeitenSpeichern($k, $art, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-12')); Terminarten::zeitenSpeichern($k, 'akut', WOCHE); Speicher::tun("UPDATE terminarten SET aktiv = 1");
$gibt = static function (string $tag, string $uhr, array $p, string $a = '') use ($k, $art): int { return Termine::vergeben($k, ['terminart' => $a ?: $art, 'beginn' => (string)uhr($tag, $uhr), 'patient' => $p, 'einschieben' => '1', 'mehr' => '1', 'schon' => '1'], 'Carla')['id']; };
$heute = $gibt('2027-01-12', '10:00', MAX); $nurkasse = $gibt('2027-01-12', '10:05', EVA); $akut = $gibt('2027-01-12', '10:10', KIM, 'akut'); $morgen = $gibt('2027-01-14', '08:00', EVA); $spaet = $gibt('2027-01-14', '08:05', KIM);
$t = static fn(int $id): array => (array)Termine::eins($k, $id);
$text = static fn(string $html): string => trim((string)preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $html))));

// ---- Kasse fehlt: Terminart und „Blut abgenommen“ gehen, keine Zusatzwerte ---------------------------------------------------
check(LaborAnsicht::schritte($t($akut)) === '' && Laborauftrag::lage($k, $t($akut)) === null, 'andere Terminart: nichts');
$s = LaborAnsicht::schritte($t($heute)); check(str_contains($s, 'labor-blut') && !str_contains($s, '/kasse/') && !str_contains($s, 'Werte ändern'), 'ohne Kasse nur „Blut abgenommen“');
$ja(str_contains(LaborAnsicht::werte($k, $t($heute)), 'brauchen das Modul Kasse')); $ja(str_contains($fehler(['aktion' => 'labor-speichern', 'id' => (string)$heute, 'fassung' => '0'], 'speichern ohne Kasse'), 'Modul Kasse'));
Laborauftrag::abgleichen($k); check(!is_dir("$dir/kasse/wunsch"), 'ohne Schlüssel der Kasse geht nichts hinaus');

// ---- Kasse da ---------------------------------------------------------------------------------------------------------------
$paar = sodium_crypto_box_keypair(); file_put_contents("$dir/kasse/schluessel", base64_encode(sodium_crypto_box_publickey($paar)));
$p = static fn(string $id, string $name, string $r, int $c, array $m = []): array => $m + ['id' => $id, 'name' => $name, 'satz' => '', 'hinweis' => '', 'rechnung' => $r, 'preis_cents' => $c, 'alter_von' => 18, 'alter_bis' => null, 'geschlecht' => '', 'gespraech' => false];
$labor = static fn(int $preis = 1273) => file_put_contents("$dir/kasse/labor.json", json_encode(['format' => 1, 'stand' => '0123456789abcdef', 'anlaesse' => [['id' => 'gu', 'name' => 'Gesundheitsuntersuchung', 'pakete' => ['leber-niere'], 'kasse' => 'Blutfette, Zucker'], ['id' => 'kontrolle', 'name' => 'Kontrolle Diabetes oder Herz', 'pakete' => [], 'kasse' => '']],
    'pakete' => [$p('leber-niere', 'Leber und Niere', 'praxis', $preis), $p('blutbild', 'Blutbild', 'praxis', 536), $p('tsh', 'Schilddrüse', 'labor', 1676), $p('psa', 'PSA', 'labor', 2011, ['alter_von' => 45, 'geschlecht' => 'm', 'gespraech' => true])],
    'dazu' => [], 'werte' => [['ziffer' => '3560', 'name' => 'Glukose', 'preis_cents' => 268], ['ziffer' => '3612', 'name' => 'Glukosetoleranztest', 'preis_cents' => 1], ['ziffer' => '3613', 'name' => 'Glukosetoleranztest', 'preis_cents' => 2]], 'versicherungen' => ['kasse' => 'Kasse', 'hzv' => 'Hausarztvertrag', 'privat' => 'Privat', 'andere' => 'Anderer Hausarzt']], JSON_UNESCAPED_UNICODE)); $labor();
$box = static function (string $kennung) use ($dir, $paar): ?array { $d = json_decode((string)@file_get_contents("$dir/kasse/wunsch/$kennung.json"), true); return $d ? (array)json_decode((string)sodium_crypto_box_seal_open((string)base64_decode($d['box']), $paar), true) + ['pruef' => $d['pruef']] : null; };
// Wie die Kasse: erst eine Zwischendatei, dann umbenennen; nur so ändert sich die Zeit des Ordners
$legen = static function (string $kennung, int $fassung, string $vertrag, string $zahlung) use ($dir): void { file_put_contents($f = "$dir/kasse/stand/.neu", json_encode(['format' => 1, 'kennung' => $kennung, 'fassung' => $fassung, 'vertrag' => $vertrag, 'zahlung' => $zahlung, 'am' => 1])); rename($f, "$dir/kasse/stand/$kennung.json"); };
$meldet = static function (string $kennung, int $fassung, string $vertrag, string $zahlung) use ($legen, $k): void { $legen($kennung, $fassung, $vertrag, $zahlung); Laborauftrag::abgleichen($k); };

// ---- „Werte ändern“ -----------------------------------------------------------------------------------------------------------
$html = LaborAnsicht::werte($k, $t($heute));
check(!str_contains($html, ' checked') && str_contains($html, 'PSA') && str_contains($html, 'nur nach Gespräch mit dem Arzt') && str_contains($html, 'value="Glukose (3560)"') && !str_contains($html, 'style='), 'nichts vorausgewählt');
check(!str_contains(LaborAnsicht::werte($k, $t($nurkasse)), 'value="psa"') && str_contains(LaborAnsicht::werte($k, $t($spaet)), 'fehlt das Geschlecht'), 'PSA nur für Männer; ohne Geschlecht gar nicht');
$form = static fn(int $id, array $m, int $f = 0): array => $m + ['aktion' => 'labor-speichern', 'id' => (string)$id, 'fassung' => (string)$f, 'anlass' => 'gu', 'versicherung' => 'hzv'];
$ja(str_contains($fehler($form($nurkasse, ['pakete' => ['psa']]), 'PSA Frau'), 'nur für Männer')); $ja(str_contains($fehler($form($heute, ['laborname' => ['PSA frei'], 'laborpreis' => ['']]), 'PSA frei'), 'als Paket wählen'));
$ja(str_contains($fehler($form($heute, ['werte' => ['Zink']]), 'fremder Wert'), 'Rechnung vom Labor')); $ja(str_contains($fehler($form($heute, ['werte' => ['glukosetoleranztest']]), 'mehrdeutig'), 'mehrmals'));
$ja(str_contains($fehler($form($heute, ['laborname' => ['Zink'], 'laborpreis' => ['viel']]), 'Preis'), 'Preis')); $ja(str_contains($fehler($form($heute, ['laborname' => [''], 'laborpreis' => ['3']]), 'Preis ohne Namen'), 'Name'));
check(!Speicher::zahl('SELECT COUNT(*) FROM laborwuensche'), 'Fehler speichern nichts');
$r = $tun($form($heute, ['pakete' => ['leber-niere', 'tsh'], 'werte' => ['Glukose (3560)', '3560', ''], 'laborname' => ['Zink', 'Selen', ''], 'laborpreis' => ['', '18,9', '']]));
check($r === ['Gespeichert.', '/?tag=2027-01-12&id=' . $heute], 'gespeichert: ' . json_encode($r));
$w = (array)Laborwunsch::am($k, $heute); $kenn = $w['kennung'];
check([array_column($w['pakete'], 'id'), $w['werte'], $w['laborwerte'], $w['eigene'], $w['quelle'], $w['versicherung'], $w['fassung']] === [['leber-niere', 'tsh'], ['3560'], [['name' => 'Zink', 'preis_cents' => null], ['name' => 'Selen', 'preis_cents' => 1890]], ['leber-niere', 'tsh'], 'team', 'hzv', 1], json_encode($w));
check($text(LaborAnsicht::zeile($t($heute))) === 'Gesundheitsuntersuchung · Wunsch: Leber und Niere, Glukose, Schilddrüse Labor , Zink Labor , Selen Labor (noch nicht unterschrieben)', $text(LaborAnsicht::zeile($t($heute))));
check($fehler($form($heute, ['pakete' => []]), 'alte Fassung') === 'Inzwischen hat sich etwas geändert. Bitte noch einmal ansehen.', 'von einem anderen Platz geändert');
check($fehler($form($heute, ['versicherung' => '', 'pakete' => ['leber-niere']], 1), 'ohne Versicherung') === 'Bitte die Versicherung wählen. Sie entscheidet, ob Beratung und Blutabnahme dazukommen.', 'Versicherung nötig');
foreach (['schilddrüse', 'Glukose', 'Leber und Niere'] as $x) $ja(str_contains($fehler($form($heute, ['pakete' => ['leber-niere', 'tsh'], 'werte' => ['3560'], 'laborname' => [$x], 'laborpreis' => ['']], 1), "$x doppelt"), 'schon gewählt'), "$x doppelt");
$db = file_get_contents("$dir/daten/kalender.db") . @file_get_contents("$dir/daten/kalender.db-wal"); foreach (['Zink', 'leber-niere', 'Schilddrüse'] as $x) check(!str_contains($db, $x), "„{$x}“ steht im Klartext in der Datenbank");
check(!preg_match('/Zink|Leber|Selen|Gesundheit/', json_encode(Speicher::zeilen('SELECT was, wer FROM verlauf'), JSON_UNESCAPED_UNICODE) . Nachricht::text($k, $t($heute), 'neu', false)), 'nie im Protokoll, nie in der SMS');

// ---- Wunsch an die Kasse ------------------------------------------------------------------------------------------------------
Laborauftrag::abgleichen($k); $b = $box($kenn); $datei = (string)file_get_contents("$dir/kasse/wunsch/$kenn.json");
check((fileperms("$dir/kasse/wunsch/$kenn.json") & 0777) === 0660 && !preg_match('/Muster|Zink|"gu"/', $datei) && array_keys((array)json_decode($datei, true)) === ['format', 'kennung', 'fassung', 'pruef', 'box'], 'verschlüsselt');
unset($b['pruef']);
check($b === ['kennung' => $kenn, 'fassung' => 1, 'gilt' => true, 'termin' => ['id' => $heute, 'tag' => '2027-01-12', 'uhr' => '10:00'], 'abgenommen' => 0, 'patient' => ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'geschlecht' => 'm'],
    'versicherung' => 'hzv', 'pakete' => [['id' => 'leber-niere', 'name' => 'Leber und Niere', 'preis_cents' => null], ['id' => 'tsh', 'name' => 'Schilddrüse', 'preis_cents' => null]], 'werte' => ['3560'], 'laborwerte' => [['name' => 'Zink', 'preis_cents' => null], ['name' => 'Selen', 'preis_cents' => 1890]], 'gespraech' => false, 'ohne' => false], 'Inhalt: ' . json_encode($b, JSON_UNESCAPED_UNICODE));
$p1 = $box($kenn)['pruef']; Laborauftrag::abgleichen($k, true); check(file_get_contents("$dir/kasse/wunsch/$kenn.json") === $datei, 'ohne Änderung nicht neu geschrieben');
unlink("$dir/kasse/wunsch/$kenn.json"); Laborauftrag::abgleichen($k); check($box($kenn) === null, 'sonst kostet es nur eine Abfrage'); Laborauftrag::abgleichen($k, true); check($box($kenn)['pruef'] === $p1, 'die Pflege holt es nach');

// ---- Schritte: Vertrag, Blut, Zahlung -------------------------------------------------------------------------------------------
$lage = static fn(int $id): string => (string)Laborauftrag::lage($k, $t($id))['naechster'];
$s = LaborAnsicht::schritte($t($heute));
check($lage($heute) === 'vertrag' && str_contains($s, 'Unterschrift fehlt') && str_contains($s, 'primary small mit-icon" href="/kasse/?labor=' . $kenn) && str_contains($s, 'data-frage="Ohne Zusatzwerte abnehmen?"') && !str_contains($s, 'Zahlung'), 'zuerst der Vertrag');
check((string)Laborauftrag::lage($ohneKasse, $t($heute))['naechster'] === 'blut' && Laborauftrag::lage($ohneKasse, $t($heute))['kasse'] === '', 'wer nicht in die Kasse darf, bekommt keinen Knopf dorthin');
check($fehler(['aktion' => 'labor-blut', 'id' => (string)$heute], 'Blut ohne Unterschrift') === 'Die Zusatzwerte sind noch nicht unterschrieben. Bitte zuerst den Vertrag unterschreiben lassen oder ohne Zusatzwerte abnehmen.', 'nachfragen');
$meldet($kenn, 9, 'unterschrieben', 'offen'); check($lage($heute) === 'vertrag', 'Stand einer anderen Fassung zählt nie');
$meldet($kenn, 1, 'unterschrieben', 'offen'); $s = LaborAnsicht::schritte($t($heute));
check($lage($heute) === 'blut' && str_contains($s, 'unterschrieben') && !str_contains($s, 'data-frage') && !str_contains($s, 'Vertrag ans Pad') && !str_contains(LaborAnsicht::zeile($t($heute)), 'noch nicht'), 'dann das Blut');
check(!Laborwunsch::uebernehmen($k, $heute, (array)Laborwunsch::pruefen(['anlass' => ['id' => '', 'name' => ''], 'pakete' => []]), time() + 9), 'nach der Unterschrift ändert eine neue Antwort nichts');
$vor = TagAnsicht::stand($k); $r = $tun(['aktion' => 'labor-blut', 'id' => (string)$heute]); check($r[0] === 'Eingetragen: Blut abgenommen.' && $lage($heute) === 'zahlung' && TagAnsicht::stand($k) !== $vor, 'dann die Zahlung');
Laborauftrag::abgleichen($k); check($box($kenn)['abgenommen'] === Zeit::jetzt() && $box($kenn)['fassung'] === 1, 'die Kasse erfährt es, gleiche Fassung');
check(str_contains(LaborAnsicht::schritte($t($heute)), 'Zahlung offen') && $tun(['aktion' => 'labor-blut', 'id' => (string)$heute])[0] === 'Schon eingetragen.', 'zweimal');
check($tun(['aktion' => 'labor-blut-zurueck', 'id' => (string)$heute])[0] === 'Zurückgenommen.' && $lage($heute) === 'blut', 'zurückgenommen'); $tun(['aktion' => 'labor-blut', 'id' => (string)$heute]);
$meldet($kenn, 1, 'unterschrieben', 'bezahlt'); check($lage($heute) === '' && str_contains(LaborAnsicht::schritte($t($heute)), 'bezahlt') && !str_contains(LaborAnsicht::schritte($t($heute)), 'Werte ändern'), 'bezahlt: fertig');
foreach ([$form($heute, ['pakete' => []], 1), ['aktion' => 'labor-blut-zurueck', 'id' => (string)$heute]] as $in) $ja(str_contains($fehler($in, 'nach der Zahlung'), 'in der Kasse stornieren'), 'gesperrt');
check(str_contains(LaborAnsicht::werte($k, $t($heute)), 'zuerst in der Kasse stornieren'), 'Seite gesperrt');
// Storno gibt frei; eine andere Auswahl braucht eine neue Unterschrift
$meldet($kenn, 1, 'unterschrieben', 'offen'); check($lage($heute) === 'zahlung', 'Storno');
check(str_contains($tun($form($heute, ['pakete' => ['leber-niere']], 1))[0], 'neu unterschreiben') && (int)Laborwunsch::am($k, $heute)['fassung'] === 2 && Laborwunsch::am($k, $heute)['vertrag'] === '' && $lage($heute) === '', 'geändert: Unterschrift gilt nicht mehr');
check($tun($form($heute, ['pakete' => ['leber-niere']], 2))[0] === 'Es hat sich nichts geändert.' && Laborwunsch::am($k, $heute)['fassung'] === 2, 'nichts geändert: gleiche Fassung');
$meldet($kenn, 2, 'unterschrieben', 'keine'); check($lage($heute) === '' && str_contains(LaborAnsicht::schritte($t($heute)), 'Rechnung kommt vom Labor'), 'nur Werte vom Labor'); $meldet($kenn, 2, 'unterschrieben', 'rechnung');

// ---- Antwort des Patienten und Ergänzung des Teams ------------------------------------------------------------------------------
$tun($form($morgen, ['laborname' => ['Zink'], 'laborpreis' => ['']]));
Laborwunsch::uebernehmen($k, $morgen, (array)Laborwunsch::pruefen(['stand' => '', 'anlass' => ['id' => 'gu', 'name' => 'Gesundheitsuntersuchung'], 'versicherung' => 'kasse', 'frei' => 'Eisen', 'pakete' => [['id' => 'leber-niere', 'name' => 'Leber und Niere', 'rechnung' => 'praxis', 'preis_cents' => 1200]]]), Zeit::jetzt() + 5);
$w2 = (array)Laborwunsch::am($k, $morgen); check($w2['laborwerte'][0]['name'] === 'Zink' && array_column($w2['pakete'], 'id') === ['leber-niere'] && $w2['eigene'] === [] && $w2['quelle'] === 'patient', 'eine neue Antwort lässt, was das Team ergänzt hat');
Laborauftrag::abgleichen($k); check($box($w2['kennung'])['pakete'][0]['preis_cents'] === 1200, 'der gelesene Preis geht mit'); $html = LaborAnsicht::werte($k, $t($morgen)); check(str_contains($html, '12,73 €, gelesen: 12,00 €') && str_contains($html, 'Eisen'), 'beide Preise und der Wunsch des Patienten');
check(LaborAnsicht::schritte($t($morgen)) !== '' && !str_contains(LaborAnsicht::schritte($t($morgen)), 'labor-blut') && !str_contains(LaborAnsicht::schritte($t($morgen)), 'Vertrag ans Pad'), 'vor dem Termintag nur ändern');
$ja(str_contains($fehler(['aktion' => 'labor-blut', 'id' => (string)$morgen, 'ohne' => '1'], 'zu früh'), 'erst am Do 14.01.')); $ja(str_contains($fehler(['aktion' => 'labor-blut', 'id' => (string)$akut], 'falsche Terminart'), 'gibt es nicht'));

// Ungeklärter Wunsch: bleibt überall sichtbar, bis das Team die Werte gespeichert hat
$ja(str_contains(LaborAnsicht::zeile($t($morgen)), 'anderer Wert: Eisen (noch klären)')); $ja(str_contains(Laborliste::druck($k, '2027-01-14'), 'Wunsch: Eisen, <strong>noch klären</strong>'), 'im Ausdruck'); $ja(str_contains(Laborliste::seite($k, '2027-01-14'), '<strong>noch klären</strong>'), 'auf der Laborliste');
$nurfrei = $gibt('2027-01-12', '10:20', KIM); Laborwunsch::uebernehmen($k, $nurfrei, (array)Laborwunsch::pruefen(['anlass' => ['id' => 'gu', 'name' => 'Gesundheitsuntersuchung'], 'versicherung' => 'kasse', 'frei' => 'Zink', 'pakete' => []]), Zeit::jetzt());
$z = LaborAnsicht::zeile($t($nurfrei)); check(!str_contains($z, 'keine Zusatzwerte') && str_contains($z, 'noch klären') && str_contains(LaborAnsicht::schritte($t($nurfrei)), 'data-frage="Wunsch des Patienten geklärt?"'), 'vor dem Blut noch einmal fragen: ' . $z);
$f1 = (int)Laborwunsch::am($k, $nurfrei)['fassung']; $r = $tun(['aktion' => 'labor-speichern', 'id' => (string)$nurfrei, 'fassung' => (string)$f1, 'anlass' => 'gu', 'versicherung' => 'kasse'])[0];
check(str_contains($r, 'geklärt') && (int)Laborwunsch::am($k, $nurfrei)['fassung'] === $f1 && !str_contains(LaborAnsicht::schritte($t($nurfrei)), 'geklärt?') && !str_contains(LaborAnsicht::zeile($t($nurfrei)), 'noch klären'), "geklärt: $r");
// Drei Fälle ohne Zusatzwerte
$nein = $gibt('2027-01-12', '10:25', KIM); check(Laborauftrag::keine(null) === 'noch nicht gefragt' && str_contains(LaborAnsicht::schritte($t($nein)), 'Werte wählen'), 'noch nicht gefragt');
Laborwunsch::uebernehmen($k, $nein, (array)Laborwunsch::pruefen(['anlass' => ['id' => 'kontrolle', 'name' => 'Kontrolle Diabetes oder Herz'], 'versicherung' => 'kasse', 'pakete' => []]), Zeit::jetzt());
$html = Laborliste::seite($k, '2027-01-12'); check(Laborauftrag::keine(Laborwunsch::am($k, $nein)) === 'Nein, danke' && str_contains($html, 'Nein, danke') && str_contains($html, 'noch nicht gefragt') && !str_contains(LaborAnsicht::schritte($t($nein)), 'Werte wählen') && str_contains(LaborAnsicht::zeile($t($nein)), 'möchte keine Zusatzwerte'), '„Nein, danke“ ist etwas anderes als nicht gefragt');
check(Laborauftrag::keine(Laborwunsch::am($k, $nurfrei)) === 'keine' && str_contains(Laborliste::druck($k, '2027-01-12'), 'noch nicht gefragt'), 'vom Team festgelegt; auch im Ausdruck');
$weg = $gibt('2027-01-19', '09:00', KIM); $tun($form($weg, ['anlass' => 'kontrolle'] + ['versicherung' => 'kasse']));
check(str_contains(Laborliste::seite($k, '2027-01-19'), '<a href="/kasse/zusatzwerte?ansicht=anlaesse">IGeL → Zusatzwerte zur Blutabnahme → Wer sieht was</a>'), 'Weg zu den Kassenwerten'); Speicher::tun('DELETE FROM laborwuensche WHERE termin = ?', [$weg]); Speicher::tun("UPDATE termine SET stand = 'abgesagt' WHERE id = ?", [$weg]);

// Ohne Zusatzwerte abgenommen: wird gemerkt, nichts anfordern, nichts kassieren; „Doch angefordert“ macht es rückgängig
$ohne = $gibt('2027-01-12', '10:30', KIM); $tun($form($ohne, ['pakete' => ['blutbild'], 'versicherung' => 'kasse'])); Laborauftrag::abgleichen($k); $ken3 = Laborwunsch::am($k, $ohne)['kennung'];
check($tun(['aktion' => 'labor-blut', 'id' => (string)$ohne, 'ohne' => '1'])[0] === 'Eingetragen: Blut abgenommen, ohne Zusatzwerte.' && $lage($ohne) === '', 'ohne Zusatzwerte'); Laborauftrag::abgleichen($k); $s = LaborAnsicht::schritte($t($ohne));
check($box($ken3)['ohne'] === true && $box($ken3)['fassung'] === 1 && str_contains($s, 'ohne Zusatzwerte') && !preg_match('/Unterschrift fehlt|Vertrag ans Pad/', $s) && str_contains($s, 'data-frage="Bestimmt das Labor sie doch?"') && str_contains(Laborliste::druck($k, '2027-01-12'), 'nicht anfordern'), "steht überall: $s");
$meldet($ken3, 1, 'unterschrieben', 'offen'); check($lage($ohne) === '', 'späte Unterschrift löst keine Zahlung aus');
check(str_contains($tun(['aktion' => 'labor-doch', 'id' => (string)$ohne])[0], 'doch angefordert') && $lage($ohne) === 'zahlung', 'doch angefordert'); Laborauftrag::abgleichen($k); check($box($ken3)['ohne'] === false, 'die Kasse erfährt es');
$meldet($ken3, 1, 'unterschrieben', 'laeuft'); $s = LaborAnsicht::schritte($t($ohne)); check($lage($ohne) === '' && str_contains($s, 'Karte läuft') && !str_contains($s, 'Werte ändern'), 'Karte läuft: gesperrt');
foreach ([$form($ohne, ['pakete' => []], 1), ['aktion' => 'labor-blut-zurueck', 'id' => (string)$ohne]] as $in) $ja(str_contains($fehler($in, 'während die Karte läuft'), 'läuft gerade'), 'Karte läuft');
$meldet($ken3, 1, 'offen', 'offen'); check(str_contains(LaborAnsicht::schritte($t($ohne)), 'Vertrag ans Pad'), 'Unterschrift fehlt noch: auch nach dem Blut erreichbar');
$tun(['aktion' => 'labor-blut-zurueck', 'id' => (string)$ohne]); check(!Laborwunsch::am($k, $ohne)['ohne'] && $lage($ohne) === 'vertrag', 'zurückgenommen');
// Die Kasse hat die Unterschrift schon gemeldet, der Kalender noch nicht nachgesehen: Die Antwort des Patienten kommt zu spät
$legen($ken3, 1, 'unterschrieben', 'offen'); $antwort = (array)Laborwunsch::pruefen(['anlass' => ['id' => '', 'name' => ''], 'versicherung' => 'privat', 'pakete' => []]);
check(!Laborwunsch::uebernehmen($k, $ohne, $antwort, Zeit::jetzt() + 60) && array_column(Laborwunsch::am($k, $ohne)['pakete'], 'id') === ['blutbild'], 'Unterschriebenes wird nie überschrieben');
foreach ([$nurfrei, $nein, $ohne] as $id) { Speicher::tun('DELETE FROM laborwuensche WHERE termin = ?', [$id]); Speicher::tun("UPDATE termine SET stand = 'abgesagt' WHERE id = ?", [$id]); }

// ---- Übersicht des Patienten ------------------------------------------------------------------------------------------------------
$merk = static fn(array $p): array => array_values(array_filter(Karte::uebersicht($k, '/kalender', $p)['merkmale'], static fn(array $m): bool => $m['symbol'] === 'tropfen'))[0] ?? [];
$m = $merk(EVA); check($m['text'] === 'heute, 10:05 Uhr' && $m['dazu'] === 'Zusatzwerte: noch nicht gefragt' && array_column($m['knoepfe'], 'text') === ['Blut abgenommen', 'Werte ändern'] && !empty($m['knoepfe'][0]['haupt']) && !preg_match('/Gesundheit|Leber|Zink/', json_encode($m, JSON_UNESCAPED_UNICODE)), 'heute geht vor, ohne Grund und Namen: ' . json_encode($m, JSON_UNESCAPED_UNICODE));
$akt = Karte::aktionen($k, 'Carla'); check($akt['labor-blut'](EVA, ['kennung' => (string)$nurkasse]) === 'Eingetragen: Blut abgenommen.' && $merk(EVA)['marken'][0]['stufe'] === 'ok', 'Schritt in der Übersicht');
check((array)Laborwunsch::am($k, $nurkasse) !== [] && $box(Laborwunsch::am($k, $nurkasse)['kennung']) === null && LaborAnsicht::zeile($t($nurkasse)) === '', 'ohne Zusatzwerte erfährt die Kasse nichts');
scheitert(static fn() => $akt['labor-blut'](EVA, ['kennung' => (string)$heute]), InvalidArgumentException::class, 'Termin eines anderen');
$m = $merk(MAX); check($m['dazu'] === '1 Zusatzwert' && array_column($m['marken'], 'text') === ['unterschrieben', 'Blut abgenommen 09:00', 'Rechnung offen'] && $m['knoepfe'] === [], 'fertig: ' . json_encode($m, JSON_UNESCAPED_UNICODE));

// ---- Laborliste ---------------------------------------------------------------------------------------------------------------------
check(Laborliste::vorgabe($k) === '2027-01-14', 'nächster Praxistag, der freie Mittwoch zählt nicht: ' . Laborliste::vorgabe($k));
$tagkopf = static fn(string $tag): string => explode('</div>', explode('class="zeitkopf">', TagAnsicht::seite($k, $tag))[1])[0];
foreach (['2027-01-12' => '/laborliste" title="Laborliste für den nächsten Praxistag"', '2027-01-14' => '/laborliste?tag=2027-01-14" title="Laborliste für diesen Tag"'] as $tag => $x) check(str_contains($tagkopf($tag), $x), "Laborliste im Kopf des $tag");
Speicher::tun('UPDATE terminarten SET labor = 0'); check(!str_contains($tagkopf('2027-01-14'), '/laborliste'), 'ohne Terminart zur Blutabnahme kein Knopf'); Speicher::tun('UPDATE terminarten SET labor = 1 WHERE kennung = ?', [$art]);
$z = Laborliste::zeilen($k, '2027-01-14'); check(count($z) === 2 && $z[0]['kasse'] === 'Blutfette, Zucker' && $z[0]['zusatz'] === [['name' => 'Leber und Niere', 'labor' => false], ['name' => 'Zink', 'labor' => true]] && $z[1]['zusatz'] === [], json_encode($z[0]['zusatz']));
check(array_column(array_column(Laborliste::zeilen($k, '2027-01-12'), 't'), 'id') === [$heute, $nurkasse], 'der Akuttermin steht nicht auf der Liste');
$html = Laborliste::seite($k, '2027-01-14'); foreach (['Laborvorbereitung für Do 14.01.', 'Gesundheitsuntersuchung', 'Zink (Labor)', 'noch nicht anfordern', 'aria-checked="false"', 'Eisen'] as $x) check(str_contains($html, $x), "Laborliste: $x"); check(!preg_match('/style=|röhrchen/i', $html), 'keine Röhrchen');
$druck = Laborliste::druck($k, '2027-01-14'); check(str_contains($druck, 'Zink <strong>(Labor)</strong>') && str_contains($druck, 'Beispiel, Eva') && str_contains($druck, 'class="kasten"') && str_contains($druck, '<strong>fehlt</strong>') && !preg_match('/Gesundheitsuntersuchung|Diabetes|style=/', $druck), 'Ausdruck ohne Grund');
check($tun(['aktion' => 'labor-abhaken', 'id' => (string)$morgen, 'an' => '1', 'seite' => 'laborliste']) === ['', '/laborliste?tag=2027-01-14#l' . $morgen] && str_contains(Laborliste::seite($k, '2027-01-14'), 'aria-checked="true"'), 'abgehakt');
$tun(['aktion' => 'labor-abhaken', 'id' => (string)$spaet, 'an' => '1']); check($box(Laborwunsch::am($k, $spaet)['kennung']) === null, 'abgehakt ohne Zusatzwerte: nichts an die Kasse');
$tun($form($morgen, ['pakete' => ['blutbild']], 2)); check(substr_count(Laborliste::seite($k, '2027-01-14'), 'aria-checked="true"') === 1, 'nach einer Änderung wieder offen');
check(str_contains(Laborliste::seite($k, '2027-01-15'), 'keine Blutabnahme geplant') && str_contains(Laborliste::druck($k, '2027-01-15'), 'keine Blutabnahme geplant'), 'leerer Tag');

// ---- Verlegen, absagen, anderer Patient, löschen --------------------------------------------------------------------------------------
$ken2 = Laborwunsch::am($k, $morgen)['kennung']; $tun(['aktion' => 'verlegen', 'id' => (string)$morgen, 'tag' => '2027-01-15', 'uhr' => '08:00']); Laborauftrag::abgleichen($k);
$neu = Speicher::zahl('SELECT termin FROM laborwuensche WHERE kennung = ?', [$ken2]); check($neu !== $morgen && $box($ken2)['termin'] === ['id' => $neu, 'tag' => '2027-01-15', 'uhr' => '08:00'] && $box($ken2)['gilt'] === true, 'verlegt: derselbe Auftrag');
Termine::absagen($k, $neu, 'x'); Laborauftrag::abgleichen($k); $b = $box($ken2); unset($b['pruef']); check($b === ['kennung' => $ken2, 'fassung' => 0, 'gilt' => false], 'abgesagt: gilt nicht mehr, ohne Angaben: ' . json_encode($b));
unlink("$dir/kasse/wunsch/$ken2.json"); Laborauftrag::abgleichen($k, true); check($box($ken2) === null, 'von der Kasse abgeholt: nicht noch einmal'); Termine::zurueckholen($k, $neu, 'x'); Laborauftrag::abgleichen($k); check($box($ken2)['gilt'] === true, 'zurückgeholt');
Speicher::schreiben(static fn() => Termine::zuordnen($k, $neu, KIM, 'Carla')); Laborauftrag::abgleichen($k); check($box($ken2)['gilt'] === false && Laborwunsch::am($k, $neu) === null, 'anderer Patient: Der Auftrag gilt nicht mehr');
// Zuordnen: Gesundheitsangaben bleiben nur bei sicher demselben Patienten
$minute = 0; $zwilling = ['nummer' => '', 'vorname' => 'Anna', 'nachname' => 'Zwilling', 'geburtsdatum' => '1990-03-03'];
foreach (['Zwilling, gleiches Geburtsdatum' => [['vorname' => 'Berta', 'nummer' => '4720'], false], 'Namensvetter' => [['geburtsdatum' => '1950-01-01', 'nummer' => '4721'], false], 'nur die Nummer ergänzt' => [['nummer' => '4722'], true], 'aufgehoben' => [null, false]] as $was => [$anders, $bleibt]) {
    $id = $gibt('2027-01-18', '09:' . str_pad((string)(5 * ++$minute), 2, '0', STR_PAD_LEFT), $zwilling); $tun($form($id, ['pakete' => ['blutbild']]));
    Speicher::schreiben(static fn() => Termine::zuordnen($k, $id, $anders === null ? null : $anders + $zwilling, 'Carla')); check((Laborwunsch::am($k, $id) !== null) === $bleibt, "Zuordnen: $was");
}
$id = $gibt('2027-01-18', '09:40', ['geburtsdatum' => ''] + $zwilling); $tun($form($id, ['laborname' => ['Zink'], 'laborpreis' => ['']])); Speicher::schreiben(static fn() => Termine::zuordnen($k, $id, $zwilling, 'Carla')); check(Laborwunsch::am($k, $id) !== null, 'fehlendes Geburtsdatum ergänzt');
Speicher::tun("UPDATE termine SET stand = 'gebucht' WHERE id = ?", [$heute]); $r = $tun(['aktion' => 'absagen', 'id' => (string)$heute]); check(str_contains($r[0], 'Bitte Rückzahlung prüfen'), 'schon berechnet: ' . $r[0]);
$m = $merk(MAX); check($m['marken'][0]['text'] === 'Bitte Rückzahlung prüfen' && $m['knoepfe'][0]['link'] === '/kasse/?labor=' . $kenn, 'steht auch in der Übersicht');
Termine::zurueckholen($k, $heute, 'x'); Laborauftrag::abgleichen($k); check($box($kenn) !== null, 'wieder da');
// Am Folgetag nachtragen: mit der Uhrzeit des Termins, danach die Zahlung
$gestern = $gibt('2027-01-12', '10:40', KIM); $tun($form($gestern, ['pakete' => ['blutbild'], 'versicherung' => 'kasse'])); $ken4 = Laborwunsch::am($k, $gestern)['kennung']; $meldet($ken4, 1, 'unterschrieben', 'offen');
Zeit::$jetzt = uhr('2027-01-13', '09:00'); $s = LaborAnsicht::schritte($t($gestern)); check($lage($gestern) === 'blut' && str_contains($s, 'Blut abgenommen nachtragen') && str_contains($s, 'data-frage="Am Di 12.01. abgenommen?"'), "vergessen: $s");
check(array_column($merk(KIM)['knoepfe'], 'text')[0] === 'Blut abgenommen nachtragen', 'auch in der Übersicht');
$tun(['aktion' => 'labor-blut', 'id' => (string)$gestern]); check(Laborwunsch::am($k, $gestern)['abgenommen'] === uhr('2027-01-12', '10:40') && $lage($gestern) === 'zahlung' && str_contains(json_encode(Speicher::zeilen('SELECT was FROM verlauf WHERE termin = ?', [$gestern]), JSON_UNESCAPED_UNICODE), 'nachgetragen'), 'nachgetragen');
Zeit::$jetzt = uhr('2027-03-20', '09:00'); Pflege::loeschen(); check($box($kenn) === null && !Speicher::zahl('SELECT COUNT(*) FROM laborwuensche'), 'mit dem Termin gelöscht, die Kasse führt ihre Belege selbst');
echo "Kalender: Zusatzwerte am Termintag und Laborliste in Ordnung.\n";
