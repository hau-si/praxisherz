<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Schlichter Terminzettel auf dem Bondrucker der Basis (Einrichtung → Drucker → „Wofür welcher Drucker?“): Praxis, Tag, Uhrzeit, Telefonnummer und die Vorbereitung der Terminart.
 * Bewusst ohne Name, Terminart und Anlass, denn Zettel bleiben liegen. Logo und Gestaltung gehören dem Modul Terminzettel; es nimmt heute nur Terminblätter aus T2med an.
 */
final class Bon {
    private const GEDRUCKT = 'Zettel gedruckt';

    /** Zugeordneter Bondrucker, '' = keiner; dann gibt es keinen Haken „Zettel“. */
    public static function drucker(\PraxisherzModul $k): string { return $k->druckerRollen()['bon']; }

    /** Wurde zu diesem Termin schon ein Zettel gedruckt? Der nächste fragt dann nach. */
    public static function gedruckt(int $termin): bool { return Speicher::zahl('SELECT COUNT(*) FROM verlauf WHERE termin = ? AND was = ?', [$termin, self::GEDRUCKT]) > 0; }

    /** ESC/POS für 58 oder 80 mm; Codepage 858 (Umlaute). @param array<string,mixed> $t Termine::eins() */
    public static function daten(array $t, string $praxis, string $telefon, int $breite, string $vorbereitung = ''): string {
        $spalten = $breite === 80 ? 48 : 32;
        // erst umwandeln, dann umbrechen: Danach ist jedes Zeichen ein Byte
        $zeilen = static fn(string $s, int $teiler = 1): string => wordwrap((string)mb_convert_encoding((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $s), 'CP850', 'UTF-8'), intdiv($spalten, $teiler), "\n", true) . "\n";
        $o = "\x1b\x40\x1b\x74\x13\x1b\x61\x01";
        if ($praxis !== '') $o .= "\x1b\x45\x01" . $zeilen($praxis) . "\x1b\x45\x00";
        $anruf = Anruf::istAnruf($t);
        $o .= "\n" . $zeilen($anruf ? 'Wir rufen Sie an' : 'Ihr Termin') . "\n\x1b\x45\x01\x1d\x21\x11" . $zeilen(array_values(Zeit::TAGE)[Zeit::wochentag($t['tag']) - 1], 2) . $zeilen(Zeit::datum($t['tag']) . substr($t['tag'], 0, 4), 2) . ($anruf ? $zeilen('ab ' . $t['uhr'] . ' Uhr', 2) : "\x1d\x21\x22" . $zeilen($t['uhr'] . ' Uhr', 3)) . "\x1d\x21\x00\x1b\x45\x00\n";
        if ($vorbereitung !== '') $o .= $zeilen('Bitte beachten: ' . $vorbereitung) . "\n";
        if ($telefon !== '') $o .= $zeilen($anruf ? 'Passt es nicht?' : 'Wenn Sie nicht kommen können:') . $zeilen('Tel. ' . $telefon);
        return $o . "\x1b\x64\x04\x1d\x56\x42\x00";
    }

    /** Ein Zettel für mehrere Termine: je Termin eine Zeile. Die Vorbereitung nennt den Tag, wenn sie nicht für alle gilt. @param list<array<string,mixed>> $termine Termine::eins(), frühester zuerst @param array<string,string> $vorbereitung Terminart → Vorbereitung */
    public static function datenMehrere(array $termine, string $praxis, string $telefon, int $breite, array $vorbereitung = []): string {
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
        return $o . "\x1b\x64\x04\x1d\x56\x42\x00";
    }

    /** @param list<int> $ids @return array{0:bool, 1:string} gedruckt?, Meldung für das Team; wirft nie */
    public static function druckenMehrere(\PraxisherzModul $k, array $ids, string $wer): array {
        if (($drucker = self::drucker($k)) === '') return [false, 'Zettel wurde nicht gedruckt: Es ist kein Bondrucker zugeordnet.'];
        $termine = array_map(static fn(int $id): array => (array)Termine::eins($k, $id), $ids);
        $vor = [];
        foreach ($termine as $t) $vor[$t['terminart']] = trim((string)(Terminarten::eine($t['terminart'])['vorbereitung'] ?? ''));
        try { $k->drucken($drucker, self::datenMehrere($termine, ...self::kopf($k), breite: $k->bonBreite(), vorbereitung: $vor), 'Terminzettel', ['raw']); }
        catch (\Throwable $e) { return [false, 'Zettel wurde nicht gedruckt. ' . ($e instanceof \RuntimeException ? $e->getMessage() : '')]; }
        foreach ($ids as $id) Speicher::verlauf($k, $id, null, self::GEDRUCKT, $wer);
        return [true, 'Zettel wird' . $k->amDrucker('bon') . ' gedruckt.'];
    }

    /** @return array{praxis:string, telefon:string} */
    private static function kopf(\PraxisherzModul $k): array {
        $p = $k->praxis();
        return ['praxis' => trim((string)($p['name'] ?? '')), 'telefon' => preg_match('/\+?\d[\d \/()-]{4,}\d/', (string)($p['contact'] ?? ''), $m) ? trim($m[0]) : ''];
    }

    /** Zettel drucken. @return string Meldung für das Team; wirft nie: Der Termin steht in jedem Fall. */
    public static function drucken(\PraxisherzModul $k, int $termin, string $wer): string {
        $t = Termine::eins($k, $termin);
        $drucker = self::drucker($k);
        if (!$t || !in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)) return 'Zettel wurde nicht gedruckt: Der Termin gilt nicht mehr.';
        if ($drucker === '') return 'Zettel wurde nicht gedruckt: Es ist kein Bondrucker zugeordnet.';
        try { $k->drucken($drucker, self::daten($t, ...self::kopf($k), breite: $k->bonBreite(), vorbereitung: (string)(Terminarten::eine($t['terminart'])['vorbereitung'] ?? '')), 'Terminzettel', ['raw']); }
        catch (\Throwable $e) { return 'Zettel wurde nicht gedruckt. ' . ($e instanceof \RuntimeException ? $e->getMessage() : ''); }
        Speicher::verlauf($k, $termin, null, self::GEDRUCKT, $wer);
        return 'Zettel wird' . $k->amDrucker('bon') . ' gedruckt.';
    }
}
