<?php
declare(strict_types=1);
// Einhängestellen: Nachgestellte Klassen antworten statt der echten. Geprüft wird nur, dass der Kalender sie an der richtigen Stelle, zur richtigen Zeit und mit den richtigen Angaben ruft.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
namespace {
    require __DIR__ . '/hilfe.php';
    require __DIR__ . '/bote.php';
}

namespace PraxisherzKalender {
    /** Was gerufen wurde: [Stelle, …Angaben] */
    final class Gerufen { public static array $l = []; public static function hol(): array { $l = self::$l; self::$l = []; return $l; } }
    // Erst jetzt, nach dem Autoloader: sonst gäbe es die Elternklasse noch nicht
    if (!class_exists(ErinnerungAktionen::class, false)) {
        final class ErinnerungAktionen {
            public const RECHTE = ['probe' => 'kalender', 'probe-einst' => 'einstellen'];
            public const RUECK = ['probe' => 'Probe erledigt'];
            public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array { if (($in['geht'] ?? '1') === '') throw new \InvalidArgumentException('Geht nicht.'); Rueckgaengig::merkenEigen($login, 'probe', 'n:7'); return ['Probe erledigt.', '/?tag=2027-01-14']; }
            public static function zurueck(array $in, \Throwable $e): string { return '/woche?tag=2027-01-14'; }
            public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { Gerufen::$l[] = [$aktion, $daten, $wer]; return 'Probe zurückgenommen.'; }
            public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { Gerufen::$l[] = ['vergeben', $in['haken'] ?? '', $termin, $wer]; return empty($in['haken']) ? '' : 'Zustimmung vermerkt.'; }
            public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { Gerufen::$l[] = ['absagen', $termin]; throw new \InvalidArgumentException('Zählen ging nicht.'); }
        }
        final class ErinnerungAnsicht extends Ansicht {
            public static function __callStatic(string $n, array $a): mixed { return ''; }
            public static function zeile(array $t): string { return '<i>zeile' . $t['id'] . '</i>'; }
            public static function menue(array $t): string { return '<i>menue' . $t['id'] . '</i>'; }
            public static function absagen(array $t): string { return '<i>absagen' . $t['id'] . '</i>'; }
            public static function haken(\PraxisherzModul $k, array $art): string { return '<i>haken-' . $art['kennung'] . '</i>'; }
            public static function sagen(array $art): string { return '<i>sagen-' . $art['kennung'] . '</i>'; }
            public static function auskunft(\PraxisherzModul $k, array $patient, string $art, int $termin): array { return ['erinnerung' => $patient['nachname'] . $art . $termin]; }
        }
        final class BuchungAnsicht extends Ansicht {
            public static function __callStatic(string $n, array $a): mixed { return ''; }
            public static function unterZeiten(\PraxisherzModul $k, string $art, int $ohne): string { return "<i>unter-$art-$ohne</i>"; }
            public static function auskunft(\PraxisherzModul $k, array $patient, string $art, int $termin): array { return []; }
        }
        final class TagZeiten extends Ansicht {
            public static int $streifen = 1; public static string $wert = '';
            public static function ausnahme(string $tag): string { return "<i>ausnahme$tag</i>"; }
            public static function woche(string $tag): string { return "<i>woche$tag</i>"; }
            public static function streifen(\PraxisherzModul $k, array $p): array { return array_map(static fn(int $i): array => ['satz' => "Satz <$i>", 'html' => "<b>streifen$i</b>"], range(1, self::$streifen)); }
            public static function fuss(\PraxisherzModul $k, array $p): string { return '<i>fuss' . $p['tag'] . '</i>'; }
            public static function pruefwert(): string { return self::$wert; }
        }
        final class Zaehler {
            public static function __callStatic(string $n, array $a): mixed { return null; }
            public static function an(): bool { return false; }
            public static function zeile(\PraxisherzModul $k, array $patient): string { return '<i>zaehler' . $patient['nummer'] . '</i>'; }
            public static function loeschen(): void { Gerufen::$l[] = ['zaehler']; }
            public static function fristen(): array { return [['was' => 'Zähler', 'nach' => '12 Monaten', 'link' => '']]; }
        }
        final class Erinnerung {
            public static function __callStatic(string $n, array $a): mixed { return null; }
            public static function an(): bool { return false; }
            public static function pruefwert(): string { return ''; }
            public static function abgleichen(\PraxisherzModul $k): void { Gerufen::$l[] = ['abgleichen']; }
            public static function fuerHomepage(array $art): array { return []; }
            public static function loeschen(): void { Gerufen::$l[] = ['erinnerung']; }
            public static function hinweise(\PraxisherzModul $k, string $base): array { return [['titel' => 'Erinnerungen', 'text' => 'x', 'link' => $base . '/']]; }
        }
        final class Verschieben {
            public static bool $an = false; public static ?int $termin = null;
            public static function __callStatic(string $n, array $a): mixed { return null; }
            public static function an(): bool { return self::$an; }
            public static function annehmen(\PraxisherzModul $k, array $d, string $buchung, ?array $z, int $platz, int $eingang): array { Gerufen::$l[] = ['verschieben', $d['code'], $buchung, $z['platz'] ?? null, $platz, $eingang]; return ['termin' => self::$termin, 'ergebnis' => 'ok']; }
            public static function speichern(string $kennung, array $in): void { Gerufen::$l[] = ['art', $kennung, $in['vorbereitung'] ?? null]; }
        }
    }
}

namespace {
    use PraxisherzKalender\{Aktionen, Ansicht, Auskunft, Gerufen, Hinweise, Klaeren, Online, Pflege, Rueckgaengig, Speicher, TagAnsicht, TagZeiten, Terminarten, Termine, VergebenAnsicht, Verschieben, WocheAnsicht, Zeit};

    $dir = einrichten(); mkdir("$dir/homepage", 0770); verbinden($dir);
    Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; $k = modul($dir);
     Ansicht::$csrf = 'x'; Ansicht::$r = ['kalender' => true, 'absagen_alle' => true, 'einstellen' => true];
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    $tun = static fn(array $in, string $rechte = 'kalender,absagen_alle,einstellen'): array => Aktionen::tun(modul($dir, ['PRAXISHERZ_RECHTE' => $rechte]), $in, 'carla', 'Carla Muster');
    /** Steht das alles in dieser Reihenfolge auf der Seite? */
    $folge = static function (string $seite, array $teile, string $msg): void { $ab = 0; foreach ($teile as $x) { $p = strpos($seite, $x, $ab); check($p !== false, "$msg: „{$x}“ fehlt oder steht an der falschen Stelle"); $ab = $p + 1; } };

    // ---- Knöpfe einer eigenen Klasse: Recht, Ziel, Fehler, „Rückgängig“ ----
    check(Aktionen::recht('probe') === 'kalender' && Aktionen::recht('probe-einst') === 'einstellen' && Aktionen::recht('absagen') === 'kalender' && Aktionen::recht('gibt-es-nicht') === '', 'nötiges Recht, auch für eigene Klassen');
    check($tun(['aktion' => 'probe']) === ['Probe erledigt.', '/?tag=2027-01-14'], 'kommt bei der eigenen Klasse an und nicht bei „In T2med gesperrt“');
    check(str_contains(scheitert(fn() => $tun(['aktion' => 'probe-einst'], 'kalender'), InvalidArgumentException::class, 'ohne Recht'), 'Recht'), 'ohne Recht');
    $f = null; try { $tun(['aktion' => 'probe', 'geht' => '']); } catch (InvalidArgumentException $e) { $f = $e; }
    check(Aktionen::zurueck(['aktion' => 'probe'], $f) === '/woche?tag=2027-01-14', 'nach einem Fehler dorthin, wo die Klasse es sagt');
    $o = Rueckgaengig::offen($k, 'carla');
    check($o['text'] === 'Probe erledigt.' && Ansicht::rest('Probe erledigt. Noch etwas.') === 'Noch etwas.' && str_contains(Ansicht::rueck($k, '2027-01-12'), 'Probe erledigt.'), '„Rückgängig“ zeigt den Text der eigenen Klasse, die Meldung wiederholt ihn nicht');
    check(Rueckgaengig::ausfuehren($k, $o['id'], 'carla', 'Carla') === 'Probe zurückgenommen.' && Gerufen::hol() === [['probe', 'n:7', 'Carla']] && Rueckgaengig::offen($k, 'carla') === null, 'einmal zurückgenommen');
    Rueckgaengig::merkenEigen('carla', 'gibt-es-nicht-mehr', '');
    check(Rueckgaengig::offen($k, 'carla') === null, 'unbekannte Aktion (nach einem Update): kein „Rückgängig“, kein Fehler');

    // ---- Nach dem Vergeben und Absagen ----
    $neu = static fn(string $uhr, array $mehr = []): array => $tun($mehr + ['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => '2027-01-12', 'uhr' => $uhr, 'patient' => MAX, 'schon' => '1']);
    [$m] = $neu('10:00', ['haken' => '1']);
    $id = Speicher::zahl('SELECT MAX(id) FROM termine');
    check(str_starts_with($m, 'Termin vergeben.') && str_contains($m, 'Zustimmung vermerkt.') && Gerufen::hol() === [['vergeben', '1', $id, 'Carla Muster']], "nach dem Vergeben: $m");
    $neu('10:05'); $zwei = Speicher::zahl('SELECT MAX(id) FROM termine'); Gerufen::hol();
    [$m] = $tun(['aktion' => 'absagen', 'id' => (string)$zwei]);
    check(Termine::eins($k, $zwei)['stand'] === 'abgesagt' && str_contains($m, 'Zählen ging nicht.') && Gerufen::hol() === [['absagen', $zwei]], "nach dem Absagen; geht dort etwas nicht, bleibt der Termin trotzdem abgesagt: $m");
    scheitert(fn() => $neu('10:00'), PraxisherzKalender\Belegt::class, 'belegt'); check(Gerufen::hol() === [], 'kein neuer Termin: nichts gerufen');

    // ---- Tagesliste ----
    $s = TagAnsicht::seite($k, '2027-01-12');
    $folge($s, ['<h2>', '<i>ausnahme2027-01-12</i>', '<b>streifen1</b>', "<i>zeile$id</i><i>zaehler4711</i>", "<i>menue$id</i>", "<i>absagen$id</i>", 'data-loeschen="Termin absagen?"', '<div class="kal-unten">', 'Zeit sperren', '<i>fuss2027-01-12</i>', '<div class="kal-unten selten">', 'Tag für neue Termine sperren'], 'Tag');
    check(!str_contains($s, 'Allen absagen') && str_contains($s, '/ausfall?von=2027-01-12'), '„Arzt fällt aus“ steht oben, „Allen absagen“ gibt es nicht mehr');
    check(!str_contains($s, "zeile$zwei<"), 'nicht am abgesagten Termin');
    TagZeiten::$streifen = 3;
    $folge(TagAnsicht::seite($k, '2027-01-12'), ['<b>streifen1</b>', '<b>streifen2</b>', '<details class="kal-streifen-zu"><summary>Satz &lt;3&gt;</summary><b>streifen3</b></details>'], 'der dritte Streifen nur als Zeile');
    $a = TagAnsicht::stand($k); TagZeiten::$wert = 'neu'; check(TagAnsicht::stand($k) !== $a, 'andere Zeiten: Liste lädt neu');
    $s = WocheAnsicht::seite($k, '2027-01-12');
    $folge($s, ['<i>woche2027-01-11</i></a>', '<i>woche2027-01-12</i></a>', '<i>woche2027-01-15</i></a>'], 'Woche');

    // ---- Termin vergeben und verlegen ----
    $folge(VergebenAnsicht::vergeben($k, 'akut', 0, ''), ['data-kal-einschieben', '<i>unter-akut-0</i>', 'data-kal-smsan', '<i>haken-akut</i>', '<i>sagen-akut</i>', 'Termin vergeben<small'], 'Vergeben');
    $s = VergebenAnsicht::verlegen($k, Termine::eins($k, $id), '');
    $folge($s, ["<i>unter-akut-$id</i>", '<i>sagen-akut</i>', '<button'], 'Verlegen'); check(!str_contains($s, 'haken-akut'), 'die Zustimmung nur beim Vergeben');
    check(VergebenAnsicht::auskunft($k, MAX, '', 'akut')['erinnerung'] === 'Mustermannakut0', 'Antwort auf die Wahl des Patienten');

    // ---- Pflege, Hinweise, Löschfristen, Terminart ----
    // Urlaub aus Öffnungszeiten und alte Zeilen der Terminzeiten räumt der Kalender selbst auf (Kalendertage::merken, Zeitplaene::aufraeumen)
    Speicher::tun("INSERT INTO praxisurlaube(ereignis, von, bis) VALUES('alt', '2026-08-03', '2026-08-14')"); Speicher::tun("INSERT INTO zeitplaene(terminart, regel, ab) VALUES('akut', 'tag', '2026-08-20')");
    Gerufen::hol(); Pflege::lauf($k);
    check(Gerufen::hol() === [['abgleichen'], ['erinnerung'], ['zaehler']] && Speicher::zahl('SELECT COUNT(*) FROM praxisurlaube') === 0 && Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE regel = 'tag'") === 0, 'stündliche Pflege');
    check(in_array('Erinnerungen', array_column(Hinweise::liste($k, Ansicht::$r, '/kalender'), 'titel'), true), 'Zeile für Seitenleiste und Startseite');
    check(str_contains(json_encode(Auskunft::sammeln(), JSON_UNESCAPED_UNICODE), '12 Monaten'), 'Löschfristen der Basis');
    Gerufen::hol(); $t = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'vorbereitung' => 'Nüchtern']); Terminarten::speichern($k, $t, ['luft' => '0']);
    check(Gerufen::hol() === [['art', $t, 'Nüchtern'], ['art', $t, null]], 'eigene Felder der Terminart, nur mitgegebene');

    // ---- Paket „verschieben“ von der Homepage: unlesbar wie bisher, solange es nicht eingeschaltet ist; danach genau einmal, mit der Ankunftszeit auf dem Webspace ----
    Speicher::tun("UPDATE terminarten SET freigabe = 'sofort'");
    Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '0', 'vorlauf_min' => '15', 'homepage_anteil' => '67', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'x'); Online::schritt($k); bote(['plugin' => '0.18.0']); Online::schritt($k); bote(['plugin' => '0.18.0']);
    check(count(soll()['angebot']) > 4, 'Zeiten stehen online');
    $platz = (string)soll()['angebot'][1]['platz'];
    $paket = static function (string $platz, int $an) use ($k): string {
        $b = bin2hex(random_bytes(16));
        eingang($b, $platz, ['art' => 'verschieben', 'buchung' => $b, 'platz' => $platz, 'code' => 'AbCdEfGhIjKlMnOpQrSt-_', 'von' => uhr('2027-01-12', '10:00')]);
        $datei = Online::$austausch . "/eingang/$b.json"; $h = json_decode(file_get_contents($datei), true); $h['eingang'] = $an; file_put_contents($datei, json_encode($h));
        Online::schritt($k);
        return $b;
    };
    $gruende = static fn(): array => array_column(Klaeren::offen(), 'grund');
    $b = $paket($platz, Zeit::jetzt());
    check(Gerufen::hol() === [] && $gruende() === ['unlesbar'], 'nicht eingeschaltet: unlesbar wie bisher, ' . json_encode($gruende()));
    Klaeren::erledigt((int)Klaeren::offen()[0]['id'], 'x');
    Verschieben::$an = true; Verschieben::$termin = $id;
    $platz = (string)soll()['angebot'][3]['platz'];
    $b = $paket($platz, Zeit::jetzt() - 40);
    check(Gerufen::hol() === [['verschieben', 'AbCdEfGhIjKlMnOpQrSt-_', $b, $platz, (int)$platz, Zeit::jetzt() - 40]] && $gruende() === [], 'angenommen, Ankunft auf dem Webspace');
    check(Speicher::zeile('SELECT art, termin, platz, ergebnis FROM online_eingang WHERE buchung = ?', [$b]) == ['art' => 'buchung', 'termin' => $id, 'platz' => $platz, 'ergebnis' => 'ok'], 'vermerkt wie eine Buchung');
    $paket($platz, Zeit::jetzt() + 9999); check(Gerufen::hol()[0][5] === Zeit::jetzt(), 'Ankunft nie in der Zukunft');
    $n = count(Gerufen::$l); eingang($b, $platz, ['art' => 'verschieben', 'buchung' => $b, 'platz' => $platz, 'code' => 'x']); Online::schritt($k); check(count(Gerufen::$l) === $n, 'dasselbe Paket ein zweites Mal: nichts');
    eingang($b = bin2hex(random_bytes(16)), $platz, ['art' => 'verschieben', 'buchung' => $b, 'platz' => '1.1', 'code' => 'x']); Online::schritt($k);
    check(Gerufen::hol() === [] && $gruende() === ['unlesbar'], 'Zeit innen und außen verschieden: unlesbar');
    echo "Kalender: Einhängestellen in Ordnung.\n";
}
