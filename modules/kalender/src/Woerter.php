<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Wörter für die Suche auf der Homepage: Notfall und seelische Krise (ergänzen frei, entfernen nur mit Rückfrage; Name und Zeit stehen dabei) und Schlagwörter je Anlass.
 * Gesucht wird nur im Browser des Patienten. Die 112 und die Telefonseelsorge stehen fest im Plugin und hängen nicht an diesen Listen.
 */
final class Woerter {
    public const LISTEN = ['notfall' => 'Notfall', 'krise' => 'Seelische Krise'];
    private const NOTFALL = ['brustschmerz', 'schmerzen in der brust', 'brust tut weh', 'stechen in der brust', 'brustenge', 'enge in der brust', 'engegefühl brust', 'druck auf der brust', 'herzinfarkt', 'herzschmerzen', 'herz tut weh', 'arm und brust', 'atemnot', 'atemprobleme', 'atembeschwerden', 'keine luft', 'kaum luft', 'schlecht luft',
        'luftnot', 'ersticke', 'blaue lippen', 'schlaganfall', 'lähmung', 'gelähmt', 'mund hängt', 'mundwinkel hängt', 'arm taub', 'kann nicht sprechen', 'sprache weg', 'sehe plötzlich nichts', 'bewusstlos', 'ohnmächtig', 'ohnmacht', 'nicht ansprechbar', 'krampfanfall', 'epileptischer anfall', 'epilepsie anfall', 'krampft', 'plötzlich verwirrt', 'blutet stark', 'blutet nicht auf', 'blutung stoppt nicht', 'blut spucken', 'blut gespuckt', 'bluthusten', 'blut erbrechen', 'schwerer unfall', 'kopfverletzung', 'kopf verletzt', 'zunge geschwollen', 'zunge schwillt',
        'hals schwillt zu', 'allergischer schock', 'vergiftet', 'überdosis', 'zu viele tabletten', 'schlimmste kopfschmerzen', 'stärkste kopfschmerzen', 'plötzlich starke kopfschmerzen', 'steifer nacken mit fieber', 'nackensteife', 'baby trinkt nicht', 'baby atmet komisch', 'schwanger und blutung'];
    private const KRISE = ['suizid', 'selbstmord', 'umbringen', 'nicht mehr leben', 'will sterben', 'bringe mich um', 'mir etwas antun', 'mir was antun'];
    /** Dafür braucht es keinen Termin: Die Seite führt zur Online-Anfrage. */
    private const OHNE_TERMIN = ['rezept' => ['rezept', 'tabletten alle', 'neue tabletten', 'medikamente', 'medikament nachbestellen', 'dauermedikament'], 'ueberweisung' => ['überweisung', 'facharzt', 'augenarzt', 'zum hautarzt', 'orthopäde']];
    /** Vorgabe zu den mitgelieferten Anlässen (Name → Wörter), einmal beim Umstellen auf Fassung 3. */
    public const ANLAESSE = ['Erkältung oder Husten' => ['erkältet', 'grippe', 'corona', 'schnupfen', 'infekt', 'nebenhöhlen', 'schlapp'], 'Halsschmerzen' => ['halsweh', 'schluckweh', 'kratzen im hals'], 'Fieber' => ['temperatur', 'schüttelfrost'],
        'Durchfall oder Erbrechen' => ['dünnpfiff', 'kotzen', 'übergeben', 'übelkeit', 'übel', 'mir ist schlecht', 'magen darm'], 'Bauchschmerzen' => ['bauchweh', 'magen', 'regelschmerzen'], 'Rücken- oder Gelenkschmerzen' => ['kreuzschmerzen', 'hexenschuss', 'ischias', 'nacken', 'knie', 'schulter'],
        'Kopfschmerzen' => ['kopfweh', 'migräne'], 'Brennen beim Wasserlassen' => ['blase', 'blasenentzündung', 'pinkeln', 'pipi', 'urin', 'harnwegsinfekt'], 'Schwindel oder Blutdruck' => ['schwindlig', 'dreht sich', 'kreislauf'], 'Hautausschlag oder Insektenstich' => ['juckt', 'juckreiz', 'zecke', 'wespenstich', 'gestochen', 'pickel'],
        'Ohr oder Auge' => ['ohrenschmerzen', 'ohrenentzündung', 'auge rot', 'augenentzündung', 'bindehaut'], 'Kleine Verletzung' => ['geschnitten', 'wunde', 'verletzt', 'verstaucht', 'umgeknickt', 'gestürzt', 'hingefallen', 'verbrannt']];
    private const JE_LISTE = 200;
    private const JE_ANLASS = 40;

    /** Vergleichsform wie im Browser: klein, ä = ae, nur Buchstaben und Ziffern. */
    public static function norm(string $w): string { return trim((string)preg_replace('/[^a-z0-9]+/', ' ', strtr(mb_strtolower($w), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a']))); }

    /** Freie Eingabe mit Komma oder Zeilen; doppelte fallen weg. @return array<string,string> Vergleichsform → Wort */
    private static function lesen(string $text): array {
        $o = [];
        foreach (preg_split('/[,;\r\n]+/', $text) ?: [] as $w) if (($n = self::norm($w = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f<>]+/u', ' ', $w)), 0, 60))) !== '') {
            if (strlen($n) < 3) throw new \InvalidArgumentException('„' . $w . '“ ist zu kurz: bitte mindestens drei Buchstaben.');
            $o[$n] ??= $w;
        }
        return $o;
    }

    // ---- Notfall und Krise ------------------------------------------------------------------------------------------

    /** @return array{woerter:list<string>, name:string, zeit:int} name '' = noch wie mitgeliefert */
    public static function liste(string $was): array {
        $d = json_decode(Speicher::wert('woerter.' . $was), true);
        return is_array($d) && is_array($d['woerter'] ?? null) ? $d : ['woerter' => $was === 'krise' ? self::KRISE : self::NOTFALL, 'name' => '', 'zeit' => 0];
    }

    public static function ergaenzen(string $was, string $text, string $wer): int { return self::aendern($was, $wer, static function (array $da) use ($text): array {
        foreach (self::lesen($text) as $n => $w) $da[$n] ??= $w;
        if (count($da) > self::JE_LISTE) throw new \InvalidArgumentException('Höchstens ' . self::JE_LISTE . ' Wörter.');
        return $da;
    }); }

    public static function entfernen(string $was, string $wort, string $wer): int { return self::aendern($was, $wer, static fn(array $da): array => array_diff_key($da, [self::norm($wort) => 1])); }

    /** @return int um so viele Wörter ist die Liste gewachsen (negativ = kürzer) */
    private static function aendern(string $was, string $wer, callable $tun): int {
        if (!isset(self::LISTEN[$was])) throw new \InvalidArgumentException('Unbekannte Liste.');
        return Speicher::schreiben(static function () use ($was, $wer, $tun): int {
            $alt = [];
            foreach (self::liste($was)['woerter'] as $w) $alt[self::norm($w)] = $w;
            $neu = $tun($alt);
            if (!$neu) throw new \InvalidArgumentException('Mindestens ein Wort muss bleiben.');
            if ($neu !== $alt) Speicher::setzen('woerter.' . $was, (string)json_encode(['woerter' => array_values($neu), 'name' => mb_substr($wer, 0, 120), 'zeit' => Zeit::jetzt()], JSON_UNESCAPED_UNICODE));
            return count($neu) - count($alt);
        });
    }

    // ---- Schlagwörter je Anlass --------------------------------------------------------------------------------------

    /** @return array<int, list<string>> */
    public static function anlaesse(): array {
        $o = [];
        foreach (Speicher::zeilen('SELECT anliegen, wort FROM anliegen_woerter ORDER BY anliegen, wort COLLATE NOCASE') as $z) $o[(int)$z['anliegen']][] = (string)$z['wort'];
        return $o;
    }

    public static function anlassSpeichern(int $anlass, string $text): void {
        $w = self::lesen($text);
        if (count($w) > self::JE_ANLASS) throw new \InvalidArgumentException('Höchstens ' . self::JE_ANLASS . ' Schlagwörter je Anlass.');
        Speicher::schreiben(static function () use ($anlass, $w): void {
            Speicher::tun('DELETE FROM anliegen_woerter WHERE anliegen = ?', [$anlass]);
            foreach ($w as $n => $wort) Speicher::tun('INSERT INTO anliegen_woerter(anliegen, wort, norm) VALUES(?, ?, ?)', [$anlass, $wort, $n]);
        });
    }

    // ---- Für die Homepage --------------------------------------------------------------------------------------------

    /** @return array<string,mixed> Feld „texte“ in soll.json */
    public static function fuerHomepage(\PraxisherzModul $k, ?array $art): array {
        $w = self::anlaesse();
        $a = [];
        foreach ($art ? array_slice(Terminarten::anliegen((string)$art['kennung']), 0, 40) : [] as $x) $a[] = ['id' => (int)$x['id'], 'name' => (string)$x['name'], 'symbol' => (string)$x['symbol'], 'woerter' => array_slice($w[(int)$x['id']] ?? [], 0, self::JE_ANLASS)];
        return ['anlaesse' => $a, 'notfall' => array_values(self::liste('notfall')['woerter']), 'krise' => array_values(self::liste('krise')['woerter'])] + self::OHNE_TERMIN + ['hinweis' => (string)($art['hinweis'] ?? ''), 'telefon' => self::praxis($k)[1]];
    }

    /** Name und Telefon der Praxis, auch im Hintergrunddienst (dort aus der Verbindung „texte“). @return array{0:string,1:string} */
    public static function praxis(\PraxisherzModul $k): array {
        $v = (array)($k->verbindung('texte')['praxis'] ?? []);
        $name = is_string($v['name'] ?? null) && trim($v['name']) !== '' ? $v['name'] : $k->praxis()['name'];
        return [mb_substr(trim((string)preg_replace('/\s+/u', ' ', $name)), 0, 60), is_string($v['telefon'] ?? null) && preg_match('~^[0-9+][0-9 ()/-]{2,29}$~D', $v['telefon']) ? $v['telefon'] : ''];
    }
}
