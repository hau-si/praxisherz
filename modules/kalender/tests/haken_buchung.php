<?php
declare(strict_types=1);
// Einhängestellen für Telefontermin, weitere Terminarten online, Terminlink, mehrere Termine und „Arzt fällt aus“: Nachgestellte Klassen antworten statt der echten. Geprüft wird, dass der Kalender sie
// an der richtigen Stelle, zur richtigen Zeit und mit den richtigen Angaben ruft. Dass ohne sie alles bleibt, wie es war, prüfen die übrigen Tests.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
namespace {
    date_default_timezone_set('Europe/Berlin');
    require __DIR__ . '/hilfe.php';
    require __DIR__ . '/bote.php';
}

namespace PraxisherzKalender {
    /** Was gerufen wurde: [Stelle, …Angaben] */
    final class Gerufen {
        public static array $l = [];
        /** Alle seit dem letzten Mal, auf Wunsch nur bestimmte Stellen. */
        public static function hol(string ...$nur): array { $l = self::$l; self::$l = []; return array_values(array_filter($l, static fn(array $x): bool => !$nur || in_array($x[0], $nur, true))); }
        /** Läuft gerade eine Schreibsperre? */
        public static function gesperrt(): bool { return (new \ReflectionProperty(Speicher::class, 'tiefe'))->getValue() > 0; }
    }
    if (!class_exists(Anruf::class, false)) {
        final class Anruf {
            public static function istAnruf(array $a): bool { return !empty($a['anruf']); }
            public static function speichern(string $kennung, array $in): void { Gerufen::$l[] = ['anruf', $kennung, $in['anruf'] ?? null]; }
            public static function angabe(array $art, array $in): array { return isset($in['rueckruf']) ? ['rueckruf' => $in['rueckruf'] . '/' . $art['kennung']] : []; }
        }
        final class Terminlink {
            public static ?array $angebot = null; public static string $wert = '';
            public static function schritt(\PraxisherzModul $k, ?array $ist): void { Gerufen::$l[] = ['schritt', is_array($ist), Gerufen::gesperrt()]; }
            public static function versenden(\PraxisherzModul $k): void { Gerufen::$l[] = ['versenden', Gerufen::gesperrt()]; }
            public static function angaben(\PraxisherzModul $k, array $link): array { return [MAX, ['handy' => '+4915123456789', 'anlass' => 'aus dem Link'], []]; }
            public static function ueberholt(int $person, string $art): void { Gerufen::$l[] = ['ueberholt', $person, $art]; }
            public static function angebot(\PraxisherzModul $k, array $patient): ?array { return self::$angebot; }
            public static function rueckgaengig(\PraxisherzModul $k, int $id, string $wer): string { return "Link $id zurück ($wer)."; }
            public static function pruefwert(): string { return self::$wert; }
            public static function hinweise(\PraxisherzModul $k, string $base): array { return [['titel' => 'Terminlinks', 'text' => 'x', 'link' => $base . '/links']]; }
            public static function loeschen(): void { Gerufen::$l[] = ['link-weg']; }
            // Was es sonst noch gibt, tut hier nichts
            public static function laeuft(): bool { return false; }
            public static function draussen(int $folge): void { }
            public static function meldeStand(): void { }
            public static function anliegenHat(string $vorgang): void { }
            public static function stand(\PraxisherzModul $k, string $kennung): ?array { return null; }
        }
        final class Mehrere {
            public static function mitDavor(int $id): array { return []; }
            public static function davor(int $id): ?array { return null; }
            public static function ohneHaupt(int $id): bool { return false; }
            public static function vergeben(\PraxisherzModul $k, array $in, string $login, string $wer): array { return ['Mehrere: ' . implode(',', $in['mehr']), '/']; }
            public static function absagen(\PraxisherzModul $k, int $id, array $in, string $login, string $wer): array { return ["Ab $id abgesagt.", '/']; }
            public static function umziehen(int $von, int $nach): void { Gerufen::$l[] = ['umziehen', $von, $nach]; }
            public static function hinweise(int $id): array { return ['Bitte den Abstand prüfen.']; }
            public static function rueckgaengig(\PraxisherzModul $k, array $termine, array $nachrichten, string $wer): string { return 'Zurück: ' . implode(',', $termine) . '/' . implode(',', $nachrichten); }
        }
        final class Ausfall {
            /** @var list<array{0:int,1:int,2:int}> von, bis, Person */
            public static array $aus = []; public static string $wert = ''; public static array $frei = []; public static array $geklaert = []; public static array $liste = []; public static bool $still = false;
            public static function trifft(int $beginn, int $ende): array { return array_values(array_unique(array_column(array_filter(self::$aus, static fn(array $a): bool => $beginn < $a[1] && $ende > $a[0]), 2))); }
            public static function sperrt(int $beginn, int $ende, array $personen): bool { $w = self::trifft($beginn, $ende); return in_array(0, $w, true) || ($personen && $w && !array_diff($personen, $w)); }
            public static function da(int $beginn, int $ende, array $personen): array { return array_values(array_diff($personen, self::trifft($beginn, $ende))); }
            public static function amTag(string $tag): array { return self::$aus ? [['von' => 0, 'bis' => 1440, 'person' => 0]] : []; }
            public static function freigegeben(string $tag): bool { return in_array($tag, self::$frei, true); }
            public static function stand(): string { return self::$wert; }
            public static function neuerTermin(int $person, string $art, int $id): void { Gerufen::$l[] = ['neu', $person, $art, $id]; }
            public static function behalten(int $id): void { Gerufen::$l[] = ['behalten', $id]; }
            public static function loesen(int $id): void { Gerufen::$l[] = ['loesen', $id]; }
            public static function geklaert(): array { return self::$geklaert; }
            public static function inListe(): array { return self::$liste; }
            public static function still(int $termin): bool { return self::$still; }
            public static function hinweise(\PraxisherzModul $k, string $base): array { return [['titel' => 'Bitte anrufen', 'text' => 'x', 'link' => $base . '/telefonliste']]; }
            public static function loeschen(string $termine, array $w): void { Gerufen::$l[] = ['ausfall-weg', count(Speicher::zeilen($termine, $w)), Speicher::zahl('SELECT COUNT(*) FROM nachrichten')]; }
        }
        final class Absage {
            public const WARTEN = 180;
            public static bool $wartet = false; public static ?array $antwort = null;
            public static function wartet(): bool { Gerufen::$l[] = ['wartet']; return self::$wartet; }
            public static function einzeln(\PraxisherzModul $k, array $in, int $termin, string $wer): ?array { Gerufen::$l[] = ['einzeln', $termin, $wer]; return self::$antwort; }
            public static function abgleichen(\PraxisherzModul $k): void { Gerufen::$l[] = ['absage-abgleich']; }
        }
        final class AusfallAktionen {
            public const RECHTE = ['ausfall-probe' => 'absagen_alle'];
            public const RUECK = ['ausfall-probe' => 'Ausfall erledigt'];
            public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array { return ['Ausfall erledigt.', '/telefonliste']; }
            public static function zurueck(array $in, \Throwable $e): string { return ''; }
            public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { return ''; }
            public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { Gerufen::$l[] = ['nach-vergeben', $termin]; return ''; }
            public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { Gerufen::$l[] = ['nach-absagen', $termin]; return ''; }
        }
        final class AusfallAnsicht extends Ansicht {
            public static function knopf(array $p): string { return '<i>knopf' . $p['tag'] . '</i>'; }
            public static function woche(string $tag): string { return "<i>ausfall$tag</i>"; }
            public static function kasten(\PraxisherzModul $k): string { return '<i>kasten</i>'; }
        }
        final class KlaerungAnsicht extends Ansicht {
            public static function tag(\PraxisherzModul $k, string $tag): string { return ($n = count(Termine::klaeren($k))) ? "<i>klaeren$n-$tag</i>" : ''; }
        }
        final class BuchungAnsicht extends Ansicht {
            public static bool $leer = false;
            private static function i(string $x): string { return self::$leer ? '' : "<i>$x</i>"; }
            public static function laenger(array $a): string { return ''; }
            public static function anruf(array $a): string { return self::i('anruf-' . $a['kennung']); }
            public static function online(array $a): string { return self::i('online-' . $a['kennung']); }
            public static function onlineWert(array $a): string { return 'onlinewert'; }
            public static function zweiter(array $a): string { return self::i('zweiter-' . $a['kennung']); }
            public static function zweiterWert(array $a): string { return 'zweiterwert'; }
            public static function frage(array $a): string { return self::i('frage-' . $a['kennung']); }
            public static function frageWert(array $a): string { return 'fragewert'; }
            public static function weitere(): string { return self::i('weitere'); }
            public static function unterZeiten(\PraxisherzModul $k, string $art, int $ohne): string { return self::i("unter-$art-$ohne"); }
            public static function nummer(array $art, string $nr = ''): string { return self::i('nummer-' . $art['kennung'] . '-' . $nr); }
            public static function waehltSelbst(\PraxisherzModul $k, array $art, string $vorgang = ''): string { return self::i('selbst-' . $art['kennung'] . '-' . $vorgang); }
            public static function auskunft(\PraxisherzModul $k, array $patient, string $art, int $termin): array { return ['link' => $patient['nachname'] . $art . $termin]; }
            public static function knoepfe(array $t, callable $menue): string { return $t['anruf'] ? '<i>knoepfe' . $t['id'] . '</i>' . $menue($t) : ''; }
            public static function vorUhr(array $t): string { return $t['anruf'] ? 'ab ' : ''; }
            public static function marke(array $t): string { return self::i('marke' . $t['id']); }
            public static function menue(array $t): string { return self::i('mehrere' . $t['id']); }
            public static function absagen(array $t): string { return self::i('abhier' . $t['id']); }
            public static function linkZeilen(\PraxisherzModul $k): string { return self::$leer ? '' : '<li>linkzeile</li>'; }
            public static function unterwegs(): string { return self::i('unterwegs'); }
            public static function links(\PraxisherzModul $k): string { return self::i('links'); }
        }
    }
}

namespace {
    use PraxisherzKalender\{Absage, Aktionen, Anliegen, Ansicht, Ausfall, Belegt, BuchungAnsicht, EinstAnsicht, EinstOnline, Frei, Gerufen, Hinweise, Klaeren, Nachricht, Oeffnung, Online, OnlineAngebot, Pflege, Ressourcen, Rueckgaengig, Speicher, TagAnsicht, Tagesplan, Tagessperre, Terminarten, Terminlink, Termine, VergebenAnsicht, WocheAnsicht, Zeit};

    $dir = einrichten(); mkdir("$dir/homepage", 0770); mkdir("$dir/austausch", 0770); verbinden($dir);
    Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Anliegen::$austausch = "$dir/austausch"; $k = modul($dir);
    Ansicht::$csrf = 'x'; Ansicht::$r = ['kalender' => true, 'absagen_alle' => true, 'einstellen' => true];
    Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
    $tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
    /** Steht das alles in dieser Reihenfolge auf der Seite? */
    $folge = static function (string $seite, array $teile, string $msg): void { $ab = 0; foreach ($teile as $x) { $p = strpos($seite, $x, $ab); check($p !== false, "$msg: „{$x}“ fehlt oder steht an der falschen Stelle"); $ab = $p + 1; } };
    $neu = static function (string $uhr, array $mehr = []) use ($tun): int { $tun($mehr + ['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => '2027-01-12', 'uhr' => $uhr, 'patient' => MAX, 'schon' => '1']); return Speicher::zahl('SELECT MAX(id) FROM termine'); };
    $person = static fn(int $id): int => Speicher::zahl('SELECT person FROM termine WHERE id = ?', [$id]);

    // ---- Vergeben, Verlegen, Zurücknehmen, Absagen, Zurückholen ----
    $a = $neu('10:00');
    check(Gerufen::hol() === [['ueberholt', $person($a), 'akut'], ['neu', $person($a), 'akut', $a], ['nach-vergeben', $a]], 'neuer Termin: Link überholt, Telefonliste, danach die eigene Klasse');
    [$m] = $tun(['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => '2027-01-12', 'uhr' => '10:00', 'patient' => MAX, 'mehr' => ['1', '2']]);
    check($m === 'Mehrere: 1,2' && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1, 'eine Liste in mehr[]: mehrere Termine');
    [$m] = $tun(['aktion' => 'verlegen', 'id' => (string)$a, 'tag' => '2027-01-12', 'uhr' => '10:10']);
    $b = Speicher::zahl('SELECT MAX(id) FROM termine');
    check($b > $a && str_contains($m, 'Bitte den Abstand prüfen.'), "verlegt: $m");
    check(Gerufen::hol() === [['neu', $person($b), 'akut', $b], ['umziehen', $a, $b]], 'Verlegen: kein Link wird überholt, die Zugehörigkeit zieht um');
    Rueckgaengig::ausfuehren($k, Rueckgaengig::offen($k, 'carla')['id'], 'carla', 'Carla Muster');
    check(in_array(['umziehen', $b, $a], Gerufen::hol(), true) && Termine::eins($k, $a)['stand'] === 'gebucht', 'zurückgenommen: zieht zurück');
    check($tun(['aktion' => 'absagen', 'id' => (string)$a, 'ab_hier' => '1'])[0] === "Ab $a abgesagt." && Termine::eins($k, $a)['stand'] === 'gebucht', '„ab hier“: mehrere');
    $tun(['aktion' => 'absagen', 'id' => (string)$a]);
    check(Gerufen::hol() === [['einzeln', $a, 'Carla Muster'], ['nach-absagen', $a]], 'Absagen: zuerst die Nachricht, dann die eigene Klasse');
    Rueckgaengig::ausfuehren($k, Rueckgaengig::offen($k, 'carla')['id'], 'carla', 'Carla Muster');
    check(Gerufen::hol('behalten') === [['behalten', $a]], 'zurückgeholt: bleibt trotz Ausfall');
    Absage::$antwort = [[], 'Bitte anrufen.'];
    check(str_contains($tun(['aktion' => 'absagen', 'id' => (string)$a])[0], 'Bitte anrufen.'), 'die Nachricht nach der Absage kommt von dort');
    Absage::$antwort = null; Rueckgaengig::ausfuehren($k, Rueckgaengig::offen($k, 'carla')['id'], 'carla', 'Carla Muster');

    // ---- „Rückgängig“ für mehrere Termine, Terminlink und Ausfall ----
    foreach (['mehrere' => [[3, 4], [5], 0, 'Zurück: 3,4/5'], 'link' => [[], [], 9, 'Link 9 zurück (Carla).']] as $was => [$t, $n, $l, $soll]) {
        Rueckgaengig::merken('carla', $was, $t, $n, '', 0, $l);
        $o = Rueckgaengig::offen($k, 'carla');
        check(str_starts_with($o['text'], Rueckgaengig::TEXT[$was] . '.') && Rueckgaengig::ausfuehren($k, $o['id'], 'carla', 'Carla') === $soll, "„Rückgängig“ $was");
    }
    check($tun(['aktion' => 'ausfall-probe'])[1] === '/telefonliste' && Aktionen::recht('ausfall-probe') === 'absagen_alle' && in_array('Ausfall erledigt', Rueckgaengig::texte(), true), 'Knöpfe von „Arzt fällt aus“');

    // ---- Freie Zeiten im Ausfall ----
    $zeit = static fn(string $uhr, string $tag = '2027-01-12'): array => array_values(array_filter(Frei::tag('akut', $tag, Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['uhr'] === $uhr))[0];
    check($zeit('10:30')['frei'], 'vorher frei');
    Ausfall::$aus = [[uhr('2027-01-12', '10:20'), uhr('2027-01-12', '10:40'), 0]];
    check(!$zeit('10:30')['frei'] && $zeit('10:30')['grund'] === Tagessperre::GRUND && $zeit('10:15')['frei'] && $zeit('10:40')['frei'], 'ganze Praxis fällt aus: genau diese Zeiten sind gesperrt');
    scheitert(fn() => $neu('10:30'), Belegt::class, 'nichts Neues im Ausfall');
    Ausfall::$aus = []; $praxis = Ressourcen::personen() ? (int)array_key_first(Ressourcen::personen()) : 0;
    if ($praxis) { Ausfall::$aus = [[uhr('2027-01-12', '10:20'), uhr('2027-01-12', '10:40'), $praxis]]; check(!$zeit('10:30')['frei'] && $zeit('10:15')['frei'], 'die einzige Person fällt aus'); }
    Ausfall::$aus = [[uhr('2027-01-12', '10:20'), uhr('2027-01-12', '10:40'), 999]]; check($zeit('10:30')['frei'], 'jemand anders fällt aus: bleibt frei');
    Ausfall::$aus = [];

    // ---- Prüfwert der Liste, „Termine klären“, Tagesplan ----
    $w = TagAnsicht::stand($k); Terminlink::$wert = 'l'; $x = TagAnsicht::stand($k); Ausfall::$wert = 'a'; check($w !== $x && $x !== TagAnsicht::stand($k), 'Links und Ausfälle laden die Liste neu');
    verbinden($dir, [['art' => 'urlaub', 'von' => '2027-01-12', 'bis' => '2027-01-12', 'titel' => 'Urlaub']]); $k = modul($dir);
    if (Termine::klaeren($k)) {
        check(str_contains(TagAnsicht::seite($k, '2027-01-12'), '<i>klaeren1-2027-01-12</i>'), 'Kasten „Termine klären“');
        Ausfall::$geklaert = [$a]; check(Termine::klaeren($k) === [], 'Entschiedenes nicht noch einmal'); Ausfall::$geklaert = [];
    } else check(false, 'Termin fällt auf eine Schließung');
    verbinden($dir); $k = modul($dir);
    check(Tagesplan::tag($k, '2027-01-12')['ausfall'] === [], 'Tagesplan nennt den Ausfall');
    Speicher::tun('INSERT INTO klaeren(termin, platz, buchung, grund, zeit) VALUES(?, ?, ?, ?, ?)', [$a, '', '', 'doppelt', Zeit::jetzt()]);
    $n = count(Klaeren::offen()); Ausfall::$liste = [$a]; check($n === 1 && Klaeren::offen() === [], 'wer auf der Telefonliste steht, nicht noch einmal unter „Bitte klären“'); Ausfall::$liste = [];

    // ---- Seiten ----
    $folge(TagAnsicht::seite($k, '2027-01-12'), ['<i>kasten</i>', 'id="klaeren"', '<li>linkzeile</li></ul></section><i>unterwegs</i>', '<i>knopf2027-01-12</i>', "<i>marke$a</i>", "<i>mehrere$a</i>", "<i>abhier$a</i>"], 'Tagesliste');
    Speicher::tun('DELETE FROM klaeren');
    $s = TagAnsicht::seite($k, '2027-01-12'); check(str_contains($s, '<li>linkzeile</li>') && !str_contains($s, 'Am Telefon nie bestätigen'), 'nur Terminlinks: ohne den Satz zu Online-Buchungen');
    BuchungAnsicht::$leer = true; check(!str_contains(TagAnsicht::seite($k, '2027-01-12'), 'id="klaeren"'), 'nichts zu klären: kein Kasten'); BuchungAnsicht::$leer = false;
    Speicher::tun("UPDATE terminarten SET anruf = 1 WHERE kennung = 'akut'");
    $jetzt = Zeit::$jetzt; Zeit::$jetzt = uhr('2027-01-12', '10:03');
    $folge(TagAnsicht::seite($k, '2027-01-12'), ['ab 10:00</span>', "<i>knoepfe$a</i>", 'Nicht erreicht, abschließen', "<i>mehrere$a</i>"], 'Telefontermin mit eigenen Knöpfen und demselben Menü');
    Zeit::$jetzt = $jetzt;
    Speicher::tun("UPDATE terminarten SET anruf = 0 WHERE kennung = 'akut'");
    $folge(WocheAnsicht::seite($k, '2027-01-12'), ['<i>kasten</i>', '<i>ausfall2027-01-12</i></div></details>', '<i>ausfall2027-01-15</i>'], 'Woche'); check(!str_contains(WocheAnsicht::seite($k, '2027-01-12'), 'ausfall2027-01-11'), 'Woche: nicht für Vergangenes');
    $folge(VergebenAnsicht::vergeben($k, 'akut', 0, ''), ['<i>unter-akut-0</i>', '<i>nummer-akut-</i>', 'Handynummer', '<span>Termin vergeben<small', '<i>selbst-akut-</i>'], 'Termin vergeben');
    Terminarten::speichern($k, 'akut', ['anruf' => '1']); check(Gerufen::hol('anruf') === [['anruf', 'akut', '1']], 'Haken der Terminart gespeichert');
    $tun(['aktion' => 'angaben', 'id' => (string)$a, 'rueckruf' => '030 1234']);
    check(Termine::eins($k, $a)['rueckruf'] === '030 1234/akut', 'Nummer für den Anruf steht am Termin');
    $folge(VergebenAnsicht::aendern(Termine::eins($k, $a)), ['<i>nummer-akut-030 1234/akut</i>', 'Handynummer'], 'Angaben ändern');
    check(VergebenAnsicht::auskunft($k, MAX, '', 'akut')['link'] === 'Mustermannakut0', 'Antwort auf die Wahl des Patienten');
    $blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']); Terminarten::zeitenSpeichern($k, $blut, ['mi' => '9-10']); Gerufen::hol();
    $s = EinstAnsicht::seite($k, $blut);
    $folge($s, ["<i>anruf-$blut</i>", 'onlinewert', "<i>online-$blut</i>", 'Zweiter Termin danach', 'zweiterwert', "<i>zweiter-$blut</i>"], 'Terminzeiten');
    check(!str_contains(EinstAnsicht::seite($k, 'akut'), '<i>online-akut</i>'), 'der Akuttermin wird unter „Online buchen“ eingestellt');

    // ---- Homepage: Reihenfolge, Freigabe, frühere Zeit ----
    Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '3', 'vorlauf_min' => '15', 'homepage_anteil' => '67', 'freigabe' => 'tag', 'freigabe_tag' => '07:00', 'gesperrt' => '1', 'woerter' => '1'], 'x');
    Gerufen::hol(); Online::schritt($k);
    check(Gerufen::hol('schritt', 'versenden') === [['schritt', false, true], ['versenden', false]], 'Terminlinks: Stand in der Schreibsperre vor dem Angebot, SMS danach');
    $folge(implode('', array_map('strval', (array)EinstOnline::bereich($k))), ['Frage vor der Buchung', 'fragewert', '<i>frage-akut</i>', '<i>weitere</i>'], 'Online buchen');
    bote(['plugin' => '0.18.0']); Online::schritt($k); bote(['plugin' => '0.18.0']);
    check(Gerufen::hol('schritt')[0] === ['schritt', true, true], 'mit dem Stand der Homepage');
    $art = Terminarten::eine('akut'); check(OnlineAngebot::freigabe($art, '2027-01-14') > 0, 'geht erst am Tag selbst online');
    Ausfall::$frei = ['2027-01-14']; check(OnlineAngebot::freigabe($art, '2027-01-14') === 0 && OnlineAngebot::freigabe($art, '2027-01-15') > 0, 'nach einem Ausfall sofort, nur dieser Tag'); Ausfall::$frei = [];
    $f = OnlineAngebot::fruehere('akut', 0); check($f !== null, 'eine Zeit steht online');
    $tage = Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'angeboten' AND tag = ?", [$f['tag']]);
    Ausfall::$aus = [[uhr($f['tag'], '00:00'), uhr($f['tag'], '23:00'), 0]];
    check((OnlineAngebot::fruehere('akut', 0)['tag'] ?? '') !== $f['tag'], 'im Ausfall wird sie nicht mehr vorgeschlagen');
    Online::schritt($k); bote(['plugin' => '0.18.0']); Online::schritt($k);
    check($tage > 0 && Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'angeboten' AND tag = ?", [$f['tag']]) === 0, 'und von der Homepage zurückgeholt');
    Ausfall::$aus = [];

    // ---- Buchung über einen Terminlink: Der Patient steht fest, nichts wird abgefragt ----
    Gerufen::hol();
    $t = Termine::eins($k, Termine::online($k, [], bin2hex(random_bytes(16)), null, uhr('2027-01-14', '10:30'), ['terminart' => 'akut']));
    check($t['name'] === 'Mustermann, Max' && $t['anlass'] === 'aus dem Link' && !in_array('unbekannt', array_column(Klaeren::offen(), 'grund'), true), 'Angaben aus dem Link');
    check(Gerufen::hol('ueberholt') === [['ueberholt', $person($t['id']), 'akut']], 'und der Link ist verbraucht');

    // ---- Nachrichten im Takt „absage“ gehören nicht der Homepage; höchstens 50 SMS in der Stunde ----
    Speicher::tun('DELETE FROM nachrichten');
    $n = static fn(string $takt, string $stand, string $job, int $zeit): int => Speicher::tun("INSERT INTO nachrichten(termin, art, fassung, stand, job, meldung, zeit, ab, takt) VALUES(?, 'absage', 1, ?, ?, '', ?, ?, ?)", [$a, $stand, $job, $zeit, Zeit::jetzt() - 1, $takt]);
    $n('absage', 'wartet', '', Zeit::jetzt()); Nachricht::online($k);
    check(Speicher::zeile('SELECT stand, job FROM nachrichten') == ['stand' => 'wartet', 'job' => ''], 'bleibt liegen, bis „Arzt fällt aus“ sie verschickt');
    check(Nachricht::platz() === 50, 'Wartendes zählt noch nicht');
    $n('online', 'gesendet', 'abc', Zeit::jetzt() - 60); $n('online', 'fehler', 'abc', Zeit::jetzt() - 60); $n('online', 'gesendet', 'abc', Zeit::jetzt() - 3700); $n('online', 'zurueck', 'abc', Zeit::jetzt() - 60);
    check(Nachricht::platz() === 48, 'zwei in der letzten Stunde abgelegt');
    Speicher::tun('DELETE FROM nachrichten'); $n('absage', 'fehler', 'abc', Zeit::jetzt()); check(Nachricht::gescheitert() === [], 'um gescheiterte Absagen kümmert sich die Telefonliste');
    Speicher::tun("UPDATE nachrichten SET takt = 'online'"); check(Nachricht::gescheitert() === [$a], 'alles andere wie bisher');

    // ---- Anliegen im Telefon, Hinweise, Pflege, Erinnerung ----
    $stand = static function () use ($k, $dir): array { Anliegen::abgleichen($k); return (array)json_decode((string)file_get_contents("$dir/austausch/termine/20270112_085500_ab.json"), true); };
    Ausfall::$still = true; Anliegen::verbinden('20270112_085500_ab', $a, 'x');
    check(!array_key_exists('still', $stand()), 'steht der Termin, gibt es kein Feld still');
    $tun(['aktion' => 'absagen', 'id' => (string)$a]); check($stand()['still'] === true, 'wegen Ausfall abgesagt: Das Anliegen bleibt zu');
    Rueckgaengig::ausfuehren($k, Rueckgaengig::offen($k, 'carla')['id'], 'carla', 'Carla'); Ausfall::$still = false;
    $tun(['aktion' => 'absagen', 'id' => (string)$a]); $s = $stand(); check($s['stand'] !== 'gebucht' && !array_key_exists('still', $s), 'einzeln abgesagt: ohne Feld wie bisher');
    check(!isset(Anliegen::angebot($k, '/kalender', MAX)['link']), 'ohne Terminlink kein Feld'); Terminlink::$angebot = ['art' => 'x']; check(Anliegen::angebot($k, '/kalender', MAX)['link'] === ['art' => 'x'], 'Terminlink im Angebot');
    check(!array_diff(['Terminlinks', 'Bitte anrufen'], array_column(Hinweise::liste($k, Ansicht::$r, '/kalender'), 'titel')), 'Zeilen für Seitenleiste und Startseite');
    Speicher::tun("INSERT INTO verbund(wer) VALUES('x')"); Speicher::tun('INSERT INTO verbund_schritte(verbund, nr) VALUES((SELECT MAX(id) FROM verbund), 2)');
    Zeit::$jetzt = uhr('2027-02-20', '09:00'); Gerufen::hol(); $offen = Speicher::zahl('SELECT COUNT(*) FROM nachrichten'); $viele = Speicher::zahl('SELECT COUNT(*) FROM termine'); Pflege::lauf($k);
    check(Gerufen::hol('absage-abgleich', 'link-weg', 'ausfall-weg') === [['absage-abgleich'], ['link-weg'], ['ausfall-weg', $viele, $offen]] && $viele > 0 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 0, 'stündliche Pflege: Ausfälle vor den Terminen und Nachrichten');
    check(Speicher::zahl('SELECT COUNT(*) FROM verbund') === 0, 'Verbund ohne Termine gelöscht');
    echo "Kalender: Einhängestellen für die übrigen Buchungswege und den Ausfall in Ordnung.\n";
}
