<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Schlichter Terminzettel auf dem Bondrucker der Basis (Einrichtung → Drucker → „Wofür welcher Drucker?“): Praxis, Tag, Uhrzeit, Telefonnummer und die Vorbereitung der Terminart.
 * Bewusst ohne Name, Terminart und Anlass, denn Zettel bleiben liegen. Gibt es das Modul Terminzettel, druckt es den Zettel mit Logo, QR-Code und seinem Layout (gestaltet()); sonst
 * oder wenn es nicht antwortet, kommt dieser schlichte Zettel. Gilt der Link zum Termin (Aenderlink::zettel), steht er als ein QR-Code für alle Termine darauf.
 */
final class Bon {
    private const GEDRUCKT = 'Zettel gedruckt';
    private const ALLE = 'Zettel mit allen Terminen gedruckt';
    /** Druckbreite in Punkten je Papierbreite (203 dpi). */
    private const PUNKTE = [58 => 384, 80 => 576];
    public static string $austausch = '/var/spool/praxisherz/austausch/kalender_terminzettel';
    public static float $warten = 4.0;

    /** Zugeordneter Bondrucker, '' = keiner; dann gibt es keinen Haken „Zettel“. */
    public static function drucker(\PraxisherzModul $k): string { return $k->druckerRollen()['bon']; }

    /** Wurde zu diesem Termin schon ein Zettel gedruckt? Der nächste fragt dann nach. */
    public static function gedruckt(int $termin): bool { return Speicher::zahl('SELECT COUNT(*) FROM verlauf WHERE termin = ? AND was IN (?, ?)', [$termin, self::GEDRUCKT, self::ALLE]) > 0; }

    /** Alle vergebenen Termine dieses Patienten ab morgen, frühester zuerst; heute nie. @param array<string,mixed> $patient PraxisherzKarte::patient() @return list<array<string,mixed>> */
    public static function kommende(\PraxisherzModul $k, array $patient): array {
        return array_values(array_filter(Termine::fuerPatient($k, $patient, true), static fn(array $t): bool => $t['tag'] > Zeit::heute() && in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)));
    }

    /** Stand genau diese Zusammenstellung auf dem letzten Zettel mit allen Terminen? Kommt einer dazu oder fällt einer weg, ist es ein neuer Zettel. @param list<int> $ids */
    public static function alleGedruckt(\PraxisherzModul $k, array $ids): bool {
        return $ids && self::gleich($k, (string)(Speicher::zeile('SELECT inhalt FROM verlauf WHERE termin = ? AND was = ? ORDER BY id DESC LIMIT 1', [$ids[0], self::ALLE])['inhalt'] ?? ''), $ids);
    }
    private static function gleich(\PraxisherzModul $k, string $vermerk, array $ids): bool {
        try { return $vermerk !== '' && $k->entschluesseln($vermerk, 'termin') === self::zusammen($ids); } catch (\Throwable) { return false; }
    }
    /** Vermerk im Verlauf zu einem Zettel mit allen Terminen: welche darauf standen */
    private static function zusammen(array $ids): string { sort($ids); return implode(' ', $ids); }

    /**
     * Für die Tagesliste, in einer Abfrage: Termine dieses Tages, deren Patient auch ab morgen einen hat => standen genau die schon auf einem Zettel? Leer ohne Bondrucker. Nur wo die Patientennummer
     * fehlt, wird je Zeile wie beim Drucken nachgesehen (kommende()); wer nicht eindeutig ist, fehlt. @param list<array<string,mixed>> $termine @return array<int, bool>
     */
    public static function amTag(\PraxisherzModul $k, string $tag, array $termine): array {
        if (self::drucker($k) === '') return [];
        $teil = static fn(string $wie, int $name): string => "SELECT t.id AS id, z.id AS andere, $name AS name FROM termine t JOIN personen a ON a.id = t.person JOIN personen b ON $wie JOIN termine z ON z.person = b.id AND z.stand IN ('gebucht', 'vorgemerkt') AND z.tag > ? WHERE t.tag = ?";
        $kommt = $name = $o = [];
        foreach (Speicher::zeilen('SELECT x.*, (SELECT v.inhalt FROM verlauf v WHERE v.termin = x.andere AND v.was = ? ORDER BY v.id DESC LIMIT 1) AS vermerk FROM (' . $teil('b.nummer_hash = a.nummer_hash', 0) . ' UNION '
            . $teil('b.name_hash = a.name_hash AND (a.nummer_hash IS NULL OR b.nummer_hash IS NULL)', 1) . ') x', [self::ALLE, Zeit::heute(), $tag, Zeit::heute(), $tag]) as $z) {
            $kommt[(int)$z['id']][(int)$z['andere']] = (string)$z['vermerk'];
            if ((int)$z['name'] === 1) $name[(int)$z['id']] = true;
        }
        foreach ($termine as $t) {
            $id = $t['id'];
            if ($t['patient']['nummer'] !== '' && !isset($name[$id])) {
                if (isset($kommt[$id])) $o[$id] = self::gleich($k, (string)reset($kommt[$id]), array_keys($kommt[$id]));
                continue;
            }
            if (self::ungeprueft($t) || ($p = \PraxisherzKarte::patient($t['patient'])) === null || (!isset($kommt[$id]) && $p['nummer'] === '')) continue;
            if ($ids = array_column(self::kommende($k, $p), 'id')) $o[$id] = self::alleGedruckt($k, $ids);
        }
        return $o;
    }

    /** Selbst gebucht, und Name, Geburtsdatum und Handynummer passten nicht zusammen: Bis das Team den Patienten zuordnet, gehört der Termin niemandem sicher. */
    private static function ungeprueft(array $t): bool { return $t['patient']['nummer'] === '' && Termine::selbstGebucht($t) && Speicher::zahl('SELECT sicher FROM termine WHERE id = ?', [$t['id']]) === 0; }

    /** Alle Termine des Patienten, dem dieser Termin gehört (Tagesliste). @return array{0:bool, 1:string} */
    public static function alleZu(\PraxisherzModul $k, int $termin, string $wer, bool $nochmal = false): array {
        $t = Termine::eins($k, $termin);
        return $t && self::ungeprueft($t) ? [false, 'Nicht gedruckt: Bitte ordnen Sie zuerst den Patienten zu.'] : self::alle($k, $t['patient'] ?? [], $wer, $nochmal);
    }

    /**
     * Ein Zettel mit allen Terminen ab morgen: einzige Stelle dafür (Tagesliste und Übersicht des Patienten). Standen genau sie schon zusammen auf einem Zettel, geschieht ohne $nochmal nichts.
     * @param array<string,mixed> $patient @return array{0:bool, 1:string} gedruckt?, Meldung für das Team; wirft nie
     */
    public static function alle(\PraxisherzModul $k, array $patient, string $wer, bool $nochmal = false): array {
        if (($p = \PraxisherzKarte::patient($patient)) === null) return [false, 'Nicht gedruckt: Der Patient ist nicht eindeutig.'];
        if (!$termine = self::kommende($k, $p)) return [false, 'Nicht gedruckt: Ab morgen gibt es keinen Termin.'];
        return self::zettel($k, $termine, $wer, self::ALLE, $nochmal);
    }
    /** Steht da, wenn jemand (oder ein Doppelklick) denselben Zettel noch einmal verlangt; danach fragt der Knopf nach. */
    public const SCHON = 'Dieser Zettel wurde schon gedruckt. Für einen zweiten bitte noch einmal klicken.';

    /** ESC/POS für 58 oder 80 mm; Codepage 858 (Umlaute). @param array<string,mixed> $t Termine::eins() */
    public static function daten(array $t, string $praxis, string $telefon, int $breite, string $vorbereitung = '', ?array $link = null): string {
        $spalten = $breite === 80 ? 48 : 32;
        // erst umwandeln, dann umbrechen: Danach ist jedes Zeichen ein Byte
        $zeilen = static fn(string $s, int $teiler = 1): string => wordwrap((string)mb_convert_encoding((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $s), 'CP850', 'UTF-8'), intdiv($spalten, $teiler), "\n", true) . "\n";
        $o = "\x1b\x40\x1b\x74\x13\x1b\x61\x01";
        if ($praxis !== '') $o .= "\x1b\x45\x01" . $zeilen($praxis) . "\x1b\x45\x00";
        $anruf = Anruf::istAnruf($t);
        $o .= "\n" . $zeilen($anruf ? 'Wir rufen Sie an' : 'Ihr Termin') . "\n\x1b\x45\x01\x1d\x21\x11" . $zeilen(array_values(Zeit::TAGE)[Zeit::wochentag($t['tag']) - 1], 2) . $zeilen(Zeit::datum($t['tag']) . substr($t['tag'], 0, 4), 2) . ($anruf ? $zeilen('ab ' . $t['uhr'] . ' Uhr', 2) : "\x1d\x21\x22" . $zeilen($t['uhr'] . ' Uhr', 3)) . "\x1d\x21\x00\x1b\x45\x00\n";
        if ($vorbereitung !== '') $o .= $zeilen('Bitte beachten: ' . $vorbereitung) . "\n";
        if ($telefon !== '') $o .= $zeilen($anruf ? 'Passt es nicht?' : 'Wenn Sie nicht kommen können:') . $zeilen('Tel. ' . $telefon);
        return $o . self::code($link, 1, $breite) . "\x1b\x64\x04\x1d\x56\x42\x00";
    }

    /** Ein Zettel für mehrere Termine: je Termin eine Zeile. Die Vorbereitung nennt den Tag, wenn sie nicht für alle gilt. @param list<array<string,mixed>> $termine Termine::eins(), frühester zuerst @param array<string,string> $vorbereitung Terminart → Vorbereitung */
    public static function datenMehrere(array $termine, string $praxis, string $telefon, int $breite, array $vorbereitung = [], ?array $link = null): string {
        $spalten = $breite === 80 ? 48 : 32;
        $zeilen = static fn(string $s): string => wordwrap((string)mb_convert_encoding((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $s), 'CP850', 'UTF-8'), $spalten, "\n", true) . "\n";
        $o = "\x1b\x40\x1b\x74\x13\x1b\x61\x01" . ($praxis !== '' ? "\x1b\x45\x01" . $zeilen($praxis) . "\x1b\x45\x00" : '') . "\n" . $zeilen('Ihre Termine') . "\n\x1b\x45\x01\x1d\x21\x01";
        foreach ($termine as $t) {
            $tag = Zeit::kurz($t['tag']) . substr($t['tag'], 0, 4);
            $uhr = Anruf::istAnruf($t) ? 'ab ' . $t['uhr'] . ' Uhr, wir rufen an' : $t['uhr'] . ' Uhr';
            $o .= mb_strlen($tag . $uhr) + 2 > $spalten ? $zeilen($tag) . $zeilen($uhr) : $zeilen($tag . '  ' . $uhr);
        }
        $o .= "\x1d\x21\x00\x1b\x45\x00\n";
        $gleich = count(array_unique(array_column($termine, 'terminart'))) === 1;
        $da = [];
        foreach ($termine as $t) {
            if (($v = $vorbereitung[$t['terminart']] ?? '') === '' || isset($da[$t['terminart']])) continue;
            $da[$t['terminart']] = true;
            $o .= $zeilen('Bitte beachten' . ($gleich ? '' : ' am ' . Zeit::kurz($t['tag'])) . ': ' . $v) . "\n";
        }
        if ($telefon !== '') $o .= $zeilen('Wenn Sie nicht können:') . $zeilen('Tel. ' . $telefon);
        return $o . self::code($link, count($termine), $breite) . "\x1b\x64\x04\x1d\x56\x42\x00";
    }

    /** Beschriftung zum Code, passend zu dem, was der Link kann; gleich in modules/terminzettel/lib/auftraege.py. @return array{0:string, 1:string} über und unter dem Code */
    public static function beschriftung(array $link, int $termine): array {
        $a = $link['art'] === 'aendern';
        if ($link['termine'] === 1 && $termine > 1) return [$a ? 'Nächsten Termin ändern oder absagen' : 'Nächsten Termin absagen', ''];
        return [$a ? 'Ändern oder absagen' : 'Absagen', $link['termine'] < $termine ? 'Gilt für die nächsten ' . $link['termine'] . ' Termine.' : ($termine > 1 ? 'Ein Code für alle Termine.' : '')];
    }

    /** Der Link als QR-Code (Rasterbild, unabhängig davon, ob der Drucker selbst QR-Codes kann); '' = keiner. Mindestens vier Druckpunkte je Kästchen, sonst lieber ohne. */
    private static function code(?array $link, int $termine, int $breite): string {
        if (!$link) return '';
        $m = Qr::matrix($link['adresse']); $n = count($m); $g = min(6, intdiv(352, $n + 8));
        if ($g < 4) return '';
        $p = ($n + 8) * $g; $bytes = intdiv($p + 7, 8); $bild = '';
        for ($y = 0; $y < $p; $y += $g) {
            $zeile = array_fill(0, $bytes, 0);
            for ($x = 0; $x < $p; $x++) if ($m[intdiv($y, $g) - 4][intdiv($x, $g) - 4] ?? false) $zeile[$x >> 3] |= 0x80 >> ($x & 7);
            $bild .= str_repeat(pack('C*', ...$zeile), $g);
        }
        [$oben, $unten] = array_map(static fn(string $s): string => $s === '' ? '' : wordwrap((string)mb_convert_encoding($s, 'CP850', 'UTF-8'), intdiv(self::PUNKTE[$breite] ?? 384, 12), "\n", true) . "\n", self::beschriftung($link, $termine));
        return "\n\x1b\x45\x01" . $oben . "\x1b\x45\x00\x1d\x76\x30\x00" . pack('vv', $bytes, $p) . $bild . $unten;
    }

    /**
     * Zettel vom Modul Terminzettel drucken lassen. false = nicht gedruckt, dann druckt der Kalender selbst. Hat das Modul den Auftrag schon genommen, gilt er als gedruckt: lieber keiner als zwei.
     * @param list<array<string,mixed>> $termine Termine::eins() @param list<string> $hinweise
     */
    private static function gestaltet(\PraxisherzModul $k, string $drucker, array $termine, array $hinweise, ?array $link): bool {
        $o = self::$austausch;
        if (!@is_dir($o) || is_link($o)) return false;
        $id = bin2hex(random_bytes(16));
        $d = ['format' => 1, 'zeit' => time(), 'drucker' => $drucker, 'breite' => $k->bonBreite() === 80 ? 80 : 58, 'hinweise' => $hinweise,
            'termine' => array_map(static fn(array $t): array => ['tag' => $t['tag'], 'uhr' => $t['uhr'], 'art' => Anruf::istAnruf($t) ? 'anruf' : ''], $termine)] + ($link ? ['link' => $link] : []);
        if (@file_put_contents("$o/.$id.tmp", json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) return false;
        @chmod("$o/.$id.tmp", 0660);
        if (!@rename("$o/.$id.tmp", "$o/$id.json")) { @unlink("$o/.$id.tmp"); return false; }
        for ($ende = microtime(true) + self::$warten; microtime(true) < $ende; usleep(50000)) {
            if (!is_string($r = @file_get_contents("$o/$id.ergebnis"))) continue;
            @unlink("$o/$id.ergebnis");
            return (json_decode($r, true)['stand'] ?? '') === 'gedruckt';
        }
        return !@unlink("$o/$id.json");
    }

    /** @param list<int> $ids @return array{0:bool, 1:string} gedruckt?, Meldung für das Team; wirft nie */
    public static function druckenMehrere(\PraxisherzModul $k, array $ids, string $wer): array { return self::zettel($k, array_map(static fn(int $id): array => (array)Termine::eins($k, $id), $ids), $wer); }

    /**
     * Einzige Stelle, die druckt. Der Vermerk im Verlauf steht vor dem Druck da: Von zwei Klicks an zwei PCs druckt ohne $nochmal nur einer. Misslingt der Druck, verschwindet er wieder.
     * @param list<array<string,mixed>> $termine Termine::eins(), frühester zuerst @return array{0:bool, 1:string}
     */
    private static function zettel(\PraxisherzModul $k, array $termine, string $wer, string $was = self::GEDRUCKT, bool $nochmal = true): array {
        if (($drucker = self::drucker($k)) === '') return [false, 'Zettel wurde nicht gedruckt: Es ist kein Bondrucker zugeordnet.'];
        $vor = [];
        foreach ($termine as $t) $vor[$t['terminart']] = trim((string)(Terminarten::eine($t['terminart'])['vorbereitung'] ?? ''));
        $gleich = count($vor) === 1;
        $hinweise = [];
        foreach ($termine as $t) if ($vor[$t['terminart']] !== '') $hinweise[$t['terminart']] ??= 'Bitte beachten' . ($gleich ? '' : ' am ' . Zeit::kurz($t['tag'])) . ': ' . $vor[$t['terminart']];
        $ids = array_column($termine, 'id');
        try {
            $vermerke = Speicher::schreiben(static function (\PDO $pdo) use ($k, $ids, $was, $wer, $nochmal): array {
                if (!$nochmal && ($was === self::ALLE ? self::alleGedruckt($k, $ids) : self::gedruckt($ids[0]))) return [];
                return array_map(static function (int $id) use ($k, $ids, $was, $wer, $pdo): int { Speicher::verlauf($k, $id, null, $was, $wer, $was === self::ALLE ? self::zusammen($ids) : ''); return (int)$pdo->lastInsertId(); }, $ids);
            });
        } catch (\Throwable) { return [false, 'Zettel wurde nicht gedruckt. Bitte versuchen Sie es noch einmal.']; }
        if (!$vermerke) return [false, self::SCHON];
        try { $link = Aenderlink::zettel($k, $termine); } catch (\Throwable) { $link = null; }                // der Zettel kommt in jedem Fall
        try {
            if (!self::gestaltet($k, $drucker, $termine, array_values($hinweise), $link)) $k->drucken($drucker, count($termine) === 1 ? self::daten($termine[0], ...self::kopf($k), breite: $k->bonBreite(), vorbereitung: $vor[$termine[0]['terminart']], link: $link)
                : self::datenMehrere($termine, ...self::kopf($k), breite: $k->bonBreite(), vorbereitung: $vor, link: $link), 'Terminzettel', ['raw']);
        } catch (\Throwable $e) {
            try { foreach ($vermerke as $v) Speicher::tun('DELETE FROM verlauf WHERE id = ?', [$v]); } catch (\PDOException) { /* dann fragt der nächste Klick nach */ }
            return [false, 'Zettel wurde nicht gedruckt. ' . ($e instanceof \RuntimeException ? $e->getMessage() : '')];
        }
        return [true, 'Zettel wird' . $k->amDrucker('bon') . ' gedruckt.'];
    }

    /** @return array{praxis:string, telefon:string} */
    private static function kopf(\PraxisherzModul $k): array {
        $p = $k->praxis();
        return ['praxis' => trim((string)($p['name'] ?? '')), 'telefon' => preg_match('/\+?\d[\d \/()-]{4,}\d/', (string)($p['contact'] ?? ''), $m) ? trim($m[0]) : ''];
    }

    /** Zettel zu einem Termin. @return array{0:bool, 1:string} gedruckt?, Meldung für das Team; wirft nie: Der Termin steht in jedem Fall. */
    public static function einer(\PraxisherzModul $k, int $termin, string $wer, bool $nochmal = true): array {
        $t = Termine::eins($k, $termin);
        return $t && in_array($t['stand'], ['gebucht', 'vorgemerkt'], true) ? self::zettel($k, [$t], $wer, nochmal: $nochmal) : [false, 'Zettel wurde nicht gedruckt: Der Termin gilt nicht mehr.'];
    }
    public static function drucken(\PraxisherzModul $k, int $termin, string $wer): string { return self::einer($k, $termin, $wer)[1]; }
}
