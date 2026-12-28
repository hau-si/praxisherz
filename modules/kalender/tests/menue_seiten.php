<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Seiten zum Akuttermin im Telefonmenü: Einstellungen (Haken, Einschalten, Zustand), Tagesliste, „Bitte klären“, Notschalter, Woche, Druck, Hinweise und Rechte.
// Nur erfundene Daten; dort ist es Dienstag, 12.01.2027, 10:02 Uhr.
require __DIR__ . '/seitenhilfe.php';
require __DIR__ . '/menue_hilfe.php';
use PraxisherzKalender\{Anliegen, Klaeren, Menue, MenuePatient, Speicher, T2medSperre, Terminarten, Termine, Zeit};

Zeit::$jetzt = uhr('2027-01-12', '10:02');
verbinden($dir);
Speicher::$data = "$dir/daten"; Anliegen::$austausch = "$dir/austausch";
$k = modul($dir);
$inhalt = static fn(string $html): string => (string)preg_replace('/\s+/', ' ', substr($html, (int)strpos($html, '<main')));
$menue = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/kalender/' => 'Kalender', '/telefon/' => 'Telefon'], 'ids' => ['/kalender/' => 'kalender', '/telefon/' => 'telefon']]))];
$bereich = static function (string $rechte = 'kalender,absagen_alle,einstellen', array $server = []) use ($inhalt): string { return preg_match('~<details class="fold" id="telefonmenue".*?</details>~s', $inhalt(anfrage('/einstellungen', null, $rechte, $server)['html']), $m) ? $m[0] : ''; };
function hat(string $muster, string $h): bool { return preg_match($muster, $h) === 1; }
$satz = static fn(string $h): string => trim((string)preg_replace('/\s+/', ' ', strip_tags($h)));

// ---- Einstellungen: genau ein Bereich, ein Haken, ein Knopf ----
check(str_contains($bereich(), 'Dafür braucht es das Modul Telefon (Einrichtung → Module).') && !str_contains($bereich(), '<button') && str_contains($bereich(), '<span class="muted">Aus</span>'), 'ohne Modul Telefon');
mkdir("$dir/austausch", 0770);
check(str_contains($bereich(), 'Bitte zuerst Terminzeiten eintragen.'), 'ohne Zeiten');
Terminarten::zeitenSpeichern($k, 'akut', ['di' => '10-13'] + WOCHE);
$h = $bereich('einstellen,kalender', $menue);
check(str_contains($h, '<h2>Am Telefon buchen</h2>') && str_contains($h, '<strong>Akuttermin:</strong> Am Telefon ausgeschaltet. Eingeschaltet gilt: Wer krank ist') && str_contains($h, 'Di 10:00–13:00') && str_contains($h, '>Einschalten</button>') && !str_contains($h, ' checked') && !str_contains($h, 'Ausschalten') && str_contains($h, 'href="/telefon/sprachmenue?b=e-akut#tf-bereich">Ablauf anhören</a>'), 'aus: ' . $h);
check(str_contains($satz($h), '2 bleiben fürs Team, ') && str_contains($satz($h), 'am Telefon. Gebucht wird bis 15 Minuten vorher, wie online.'), 'Beispiel: ' . $satz($h));
check(!str_contains($bereich(), 'Ablauf anhören'), 'wer das Telefon nicht öffnet, bekommt keinen Link dorthin');
$html = anfrage('/einstellungen')['html'];
check(strpos($html, 'id="online"') < strpos($html, 'id="telefonmenue"') && strpos($html, 'id="telefonmenue"') < strpos($html, 'id="erinnerung"') && substr_count($html, 'id="telefonmenue"') === 1 && str_contains($html, '<h2>Am Telefon buchen</h2>'), 'gleich unter „Online buchen“');
$a = $tun(['aktion' => 'menue-speichern', 'telefon' => '1']);
check(str_ends_with($a['ort'], '#telefonmenue') && str_contains($a['ort'], 'fehler=') && str_contains($text($a), 'T2med gesperrt') && !Menue::eingeschaltet(), 'ohne Haken: ' . $a['ort']);
foreach (['kalender' => 'menue-speichern', 'einstellen' => 'menue-anhalten'] as $recht => $was) check(str_contains($text($tun(['aktion' => $was, 'telefon' => '1', 'gesperrt' => '1'], $recht)), 'Recht') && !Menue::eingeschaltet(), "$was nur mit Recht");
check(anfrage('/aktion', ['aktion' => 'menue-anhalten'])['code'] !== 303 || !Menue::halt(), 'ohne Marke der Sitzung nichts');
check(!str_contains($inhalt(anfrage('/')['html']), 'am Telefon'), 'ausgeschaltet: In der Tagesliste steht nichts');
$a = $tun(['aktion' => 'menue-speichern', 'telefon' => '1', 'gesperrt' => '1']);
check(str_starts_with($text($a), 'Eingeschaltet. In etwa einer Minute') && Menue::nimmtAn() && is_file(Menue::marke()) && T2medSperre::bestaetigt('akut')['name'] === 'Carla Muster', $text($a));
check(str_contains($satz($bereich()), 'Wird eingerichtet. Das dauert etwa eine Minute.') && str_contains($bereich(), 'In T2med gesperrt: <strong>') && !str_contains($bereich(), '>Speichern<') && str_contains($bereich(), 'von Carla Muster'), 'gleich danach');
telefon('ok'); Menue::lebenszeichen(Menue::bereit($k));
$h = $bereich();
check(hat('/Läuft\. Zurzeit sind \d+ Zeiten am Telefon frei\./', $satz($h)) && str_contains($h, '<span class="muted">An</span>') && str_contains($h, '>Ausschalten</button>'), 'läuft: ' . $satz($h));

// ---- Tagesliste: gehalten, gebucht ----
$tag = static fn(string $rechte = 'kalender', array $server = []): string => $inhalt(anfrage('/', null, $rechte, $server)['html']);
$h = $tag();
check(hat('~<div class="kal-online an".*?Akuttermin am Telefon: Läuft\..*?>Anhalten</button>~', $h), 'ein Klick zum Anhalten');
$z1 = json_decode(anfrage('/stand')['html'], true)['stand'];
$x = frage('halten', $a = anruf());
check(zeiten($x) === ['10:20', '10:25', '10:30'], 'gehalten: ' . json_encode(zeiten($x)));
$h = $tag();
check(json_decode(anfrage('/stand')['html'], true)['stand'] !== $z1 && hat('~<li class="kal-z frei"><span class="kal-uhr">10:20</span><div class="kal-wer muted">wird gerade am Telefon vergeben</div></li>~', $h), 'graue Zeile ohne Knopf, die Liste lädt neu');
foreach (['/druck?tag=2027-01-12' => 'wird gerade am Telefon vergeben', '/woche?tag=2027-01-12' => '10:20 wird gerade am Telefon vergeben'] as $s => $teil) check(str_contains(anfrage($s)['html'], $teil), $s);
check(str_contains($text($tun(['aktion' => 'vergeben', 'terminart' => 'akut', 'beginn' => (string)uhr('2027-01-12', '10:20'), 'patient' => MAX])), 'wird gerade am Telefon vergeben'), 'das Team bekommt sie nicht');
$b = frage('buchen', $a, ['nr' => 1, 'vorgang' => '20270112_100200_abc']); check($b['stand'] === 'gebucht', 'gebucht');
$h = $tag('kalender', $menue);
check(preg_match('~<section class="kal-klaeren".*?</section>~s', $h, $m) === 1 && str_contains($m[0], 'Vom Telefonmenü. Am Telefon nie bestätigen') && str_contains($satz($m[0]), 'ohne Namen') && str_contains($satz($m[0]), 'hat am Telefon gebucht. Bitte Aufnahme anhören und Patient zuordnen.') && str_contains($m[0], '<a class="button small" href="/telefon/?id=20270112_100200_abc">Aufnahme anhören</a>'), 'Bitte klären: ' . $satz($m[0] ?? $h));
check(str_contains($h, '<span class="tag blau">am Telefon gebucht</span>') && !str_contains($h, 'Nummer vom Patienten angegeben') && !str_contains($h, 'Kein Anlass angegeben') && str_contains($h, '<a class="kal-hoeren" href="/telefon/?id=20270112_100200_abc">'), 'Zeile in der Tagesliste');
$h = $tag();
check(str_contains($h, 'Name steht im Telefon unter Anliegen') && !str_contains($h, 'Aufnahme anhören</a>'), 'ohne Zugang zum Telefon');
check(!str_contains($h, '+4917') && !str_contains(anfrage('/hinweise')['html'], '4917'), 'Hinweise ohne Nummer');
check(str_contains(anfrage('/hinweise')['html'], 'Am Telefon gebucht: Patient zuordnen'), 'Hinweis');
$n = Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-12', '11:00'), 'patient' => MAX], 'x')['id']; Klaeren::melden('viele', $n);
check(str_contains($tag(), 'Von Homepage und Telefon. Am Telefon nie') && str_contains(anfrage('/hinweise')['html'], 'Online-Buchung klären'), 'beides offen'); Termine::absagen($k, $n, 'x');
ordnetZu('20270112_100200_abc', ['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => ''], 1); MenuePatient::runde($k);
$h = $tag('kalender', $menue);
check(str_contains($h, 'Beispiel, Eva') && !str_contains($h, 'kal-klaeren') && !str_contains($h, 'Aufnahme anhören') && str_contains($h, 'am Telefon gebucht</span>'), 'zugeordnet: nichts mehr zu klären');
$h = $inhalt(anfrage('/?tag=2027-01-11')['html']);
check(str_contains($h, 'am Telefon gebucht · ') || hat('~<small class="muted" data-kal-p>am Telefon gebucht</small>~', $h), 'Karte „nächster Termintag“');

// ---- Steht der Dienst, gibt die nächste Seite abgelaufene Zeiten frei ----
frage('halten', anruf(), ['nummer' => '+491701234568']); Speicher::tun("UPDATE menue SET bis = ? WHERE stand = 'gehalten'", [Zeit::$jetzt]);
check(!str_contains($tag(), 'wird gerade am Telefon vergeben') && Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten'") === 0, 'abgelaufen');

// ---- Notschalter ----
$a = $tun(['aktion' => 'menue-anhalten', 'von_tag' => '2027-01-12'], 'kalender');
check(str_starts_with($a['ort'], '/kalender/?tag=2027-01-12') && Menue::halt()['name'] === 'Carla Muster', $a['ort']);
$h = $tag();
check(str_contains($h, '<div class="kal-online halt"') && str_contains($h, 'Akuttermin am Telefon: Angehalten von Carla Muster, 10:02 Uhr.') && str_contains($h, '>Wieder einschalten</button>'), 'angehalten');
check(!str_contains($tag('einstellen'), 'Wieder einschalten</button>'), 'nur mit Recht');
$a = $tun(['aktion' => 'menue-weiter', 'zurueck' => 'einstellungen'], 'kalender');
check(str_ends_with($a['ort'], '/einstellungen#telefonmenue') || str_contains($a['ort'], '#telefonmenue'), $a['ort']); check(Menue::nimmtAn(), 'läuft wieder');
Menue::lebenszeichen(Menue::bereit($k));

// ---- Störung: Streifen vorn, Hinweis erst nach zehn Minuten ----
telefon('ablauf');
$h = $tag('kalender', $menue);
check(str_contains($h, 'kal-online rot') && str_contains($h, 'ausführliche Menü') && str_contains($h, 'href="/telefon/sprachmenue?b=e-akut#tf-bereich">Im Telefon öffnen</a>') && !str_contains(anfrage('/hinweise')['html'], 'geht nicht'), 'rot, noch kein Hinweis');
Menue::zustandMerken($k); $d = json_decode(Speicher::wert('menue_zustand'), true); Speicher::setzen('menue_zustand', (string)json_encode(['seit' => $d['seit'] - 600] + $d));
$z = array_values(array_filter(json_decode(anfrage('/hinweise')['html'], true)['hinweise'], static fn(array $x): bool => $x['marke'] === 'Telefon'))[0] ?? [];
check($z !== [] && $z['stufe'] === 'err' && $z['titel'] === 'Akuttermin am Telefon geht nicht', 'nach zehn Minuten in der Seitenleiste');
telefon('ok');
// Ungewöhnlich viele
Speicher::tun("WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 5) INSERT INTO menue(anruf, wahl, terminart, tag, beginn, ende, bis, stand, zellen, nummer, zeit) SELECT 'x' || i, 1, 'akut', '2027-01-12', 1, 2, 3, 'gebucht', '[]', 'x', ? FROM n", [Zeit::$jetzt - 60]);
check(hat('~Ungewöhnlich viele Buchungen über das Telefonmenü\.</strong> Bitte prüfen, ob sie echt sind\.</div><form.*?menue-anhalten~', $tag()), 'viele Buchungen');
Speicher::tun("DELETE FROM menue WHERE nummer = 'x'"); check(!str_contains($tag(), 'Ungewöhnlich'), 'sonst nicht');

// ---- Kein Platz fürs Telefon, Telefontermin, Ausschalten ----
Terminarten::zeitenSpeichern($k, 'akut', array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '10-10:10'));
check(str_contains($bereich(), 'Für das Telefon bleibt nichts übrig.'), 'zwei Zeiten am Tag');
Speicher::tun('UPDATE terminarten SET anruf = 1'); $h = $bereich();
check(str_contains($h, 'als Telefontermin eingestellt') && str_contains($h, '>Ausschalten</button>') && !str_contains($h, '>Speichern<'), 'als Telefontermin nur noch auszuschalten');
$a = $tun(['aktion' => 'menue-speichern', 'telefon' => '0']);
check(str_starts_with($text($a), 'Ausgeschaltet.') && !Menue::eingeschaltet() && !str_contains($tag(), 'Akuttermin am Telefon:'), $text($a));
echo "Kalender: Seiten zum Telefonmenü in Ordnung.\n";
