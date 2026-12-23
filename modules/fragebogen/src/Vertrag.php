<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Verträge mit Unterschrift (docs/MODUL-SCHNITTSTELLE.md, „Leistungen und Verträge“): Am Baustein Unterschrift lassen sich Leistungen aus der Liste der
 * Kasse und der Betrag wählen (leistungen = [{id, name, code}], betrag = Cent). Der Patient sieht beides über dem Unterschriftenfeld. Nach dem Ausfüllen
 * erfährt die Kasse, welcher Patient wann für welche Leistung unterschrieben hat – keine Antworten, und erst, wenn das Geburtsdatum stimmt oder die Praxis
 * den Bogen freigegeben hat.
 */
final class Vertrag {
    private const MAX = 20;

    /** Leistungsliste der Kasse; leer, wenn die Kasse fehlt oder noch keine Liste geschrieben hat. @return list<array{id:string, name:string, code:string}> */
    public static function liste(): array {
        $datei = Rechnungsversand::$austausch . '/leistungen.json';
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 2000000) return [];
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d) || ($d['format'] ?? null) !== 1 || !is_array($d['leistungen'] ?? null)) return [];
        return array_values(array_filter(array_map([self::class, 'eine'], $d['leistungen'])));
    }

    private static function eine(mixed $l): ?array {
        if (!is_array($l) || !is_string($l['id'] ?? null) || preg_match('/^[a-f0-9]{32}$/D', $l['id']) !== 1) return null;
        $text = static fn(mixed $w, int $max): string => is_string($w) && mb_check_encoding($w, 'UTF-8') ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f<>\s]+/u', ' ', $w)), 0, $max) : '';
        $name = $text($l['name'] ?? '', 160);
        return $name === '' ? null : ['id' => $l['id'], 'name' => $name, 'code' => $text($l['code'] ?? '', 20)];
    }

    /** Angaben am Baustein prüfen: ['leistungen' => …, 'betrag' => …], leer ohne Leistung. Eine fremde Kennung (Einfuhr) wird über Name und Ziffer aufgelöst. */
    public static function pruefen(array $b, string $nr): array {
        $roh = is_array($b['leistungen'] ?? null) ? array_values($b['leistungen']) : [];
        if (count($roh) > self::MAX) throw new \InvalidArgumentException($nr . ': höchstens ' . self::MAX . ' Leistungen.');
        $liste = $roh ? self::liste() : [];
        $kurz = static fn(array $l): string => mb_strtolower($l['name'] . '|' . $l['code']);
        $aus = [];
        foreach ($roh as $l) {
            $l = self::eine($l) ?? throw new \InvalidArgumentException($nr . ': Die Auswahl der Leistungen ist ungültig.');
            if (!in_array($l['id'], array_column($liste, 'id'), true)) foreach ($liste as $k) if ($kurz($k) === $kurz($l)) { $l = $k; break; }
            $aus[$l['id']] = $l;
        }
        if (!$aus) return [];
        $betrag = $b['betrag'] ?? 0;
        if (!is_int($betrag) || $betrag < 0 || $betrag > 99999999) throw new \InvalidArgumentException($nr . ': Der Betrag muss eine Zahl sein, z. B. 45,00.');
        return ['leistungen' => array_values($aus)] + ($betrag > 0 ? ['betrag' => $betrag] : []);
    }

    /** „Reiseimpfung (GOÄ 5855), Attest – 45,00 €“ oder '' ohne Leistung. */
    public static function zeile(array $b): string {
        $l = is_array($b['leistungen'] ?? null) ? $b['leistungen'] : [];
        if (($b['typ'] ?? '') !== 'unterschrift' || !$l) return '';
        return implode(', ', array_map(static fn(array $x): string => $x['name'] . (($x['code'] ?? '') !== '' ? ' (GOÄ ' . $x['code'] . ')' : ''), $l))
            . ((int)($b['betrag'] ?? 0) > 0 ? ' – ' . number_format((int)$b['betrag'] / 100, 2, ',', '.') . ' €' : '');
    }

    /** Bogen für den Patienten: Leistung und Betrag stehen als Erstes unter der Überschrift des Unterschriftenfelds, in jeder Sprache. */
    public static function einsetzen(array $bogen): array {
        foreach ($bogen['bausteine'] as $i => $b) {
            if (($zeile = self::zeile($b)) === '') continue;
            $vor = static fn(string $anfang, string $hilfe): string => str_starts_with($hilfe, $anfang) ? $hilfe : $anfang . ($hilfe !== '' ? '. ' . $hilfe : '');
            $bogen['bausteine'][$i]['hilfe'] = $vor('Leistung: ' . $zeile, (string)($b['hilfe'] ?? ''));
            foreach (array_keys($bogen['sprachen'] ?? []) as $s)
                $bogen['sprachen'][$s]['bausteine'][$b['id']]['hilfe'] = $vor($zeile, (string)($bogen['sprachen'][$s]['bausteine'][$b['id']]['hilfe'] ?? ''));
        }
        return $bogen;
    }

    /** Unterschriebene Verträge eines ausgefüllten Bogens. „Nein“ auf die Frage direkt vor der Unterschrift ist kein Vertrag. @return list<array> Bausteine */
    public static function unterschrieben(array $e, array $inhalt): array {
        $antworten = is_array($inhalt['antworten'] ?? null) ? $inhalt['antworten'] : [];
        $aus = [];
        $davor = null;
        foreach (is_array($e['bogen']['bausteine'] ?? null) ? $e['bogen']['bausteine'] : [] as $b) {
            $w = $antworten[$b['id']] ?? null;
            if (self::zeile($b) !== '' && is_string($w) && Boegen::png($w) !== null && !($davor && self::nein($davor, $antworten[$davor['id']] ?? null))) $aus[] = $b;
            if (!in_array($b['typ'], ['info', 'ergebnis'], true) && !(isset($b['wenn']) && $w === null)) $davor = $b;
        }
        return $aus;
    }

    private static function nein(array $b, mixed $w): bool {
        if ($b['typ'] === 'janein') return $w === 'nein';
        return $b['typ'] === 'auswahl' && is_int($w) && preg_match('/^\s*(nein\b|ich lehne|ich möchte .*nicht|ich will .*nicht)/iu', (string)($b['optionen'][$w]['text'] ?? '')) === 1;
    }

    /** An die Kasse melden (gleiche Stellen wie Rechnungsversand::melden). false: nichts zu melden oder Kasse nicht da. */
    public static function melden(array $e, array $inhalt): bool {
        $geb = (string)($e['geburtsdatum'] ?? '');
        $am = (int)($e['ausgefuellt'] ?? 0);
        if ((int)($e['geb_ok'] ?? 0) !== 1 || $am <= 0 || (string)($e['name'] ?? '') === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) || !@is_dir(Rechnungsversand::$austausch)) return false;
        $ok = false;
        foreach (self::unterschrieben($e, $inhalt) as $b) $ok = self::schreiben($e, $b, ['name' => (string)$e['name'], 'geburtsdatum' => $geb, 'nummer' => ltrim((string)($e['nummer'] ?? ''), '0'),
            'am' => $am, 'titel' => (string)$e['titel'], 'betrag' => (int)($b['betrag'] ?? 0) ?: null, 'leistungen' => $b['leistungen']]) || $ok;
        return $ok;
    }

    /** Bogen von Hand gelöscht, bevor er abgelegt war (z. B. falsch zugeordnet): Seine Verträge gelten auch an der Kasse nicht mehr. */
    public static function zuruecknehmen(array $e): void {
        if (!@is_dir(Rechnungsversand::$austausch)) return;
        foreach (is_array($e['bogen']['bausteine'] ?? null) ? $e['bogen']['bausteine'] : [] as $b) if (self::zeile($b) !== '') self::schreiben($e, $b, ['weg' => true]);
    }

    /** Eine Meldung mit fester Kennung (Bogen und Baustein); eine neue ersetzt die frühere. */
    private static function schreiben(array $e, array $b, array $inhalt): bool {
        $ordner = Rechnungsversand::$austausch . '/vertrag';
        if (!@is_dir($ordner) && !@mkdir($ordner, 0770) && !@is_dir($ordner)) return false;
        @chmod($ordner, 0770);
        $tmp = $ordner . '/.' . bin2hex(random_bytes(8)) . '.tmp';
        if (@file_put_contents($tmp, (string)json_encode(['format' => 1] + $inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) { @unlink($tmp); return false; }
        @chmod($tmp, 0660);
        if (@rename($tmp, $ordner . '/' . substr(hash('sha256', 'fragebogen-vertrag-' . $e['id'] . '-' . $b['id']), 0, 16) . '.json')) return true;
        @unlink($tmp);
        return false;
    }

    /** Kurzer Satz für die Ansicht der Praxis, oder ''. */
    public static function text(array $e, array $inhalt): string {
        return implode('; ', array_map(static fn(array $b): string => self::zeile($b) . (empty($b['betrag']) ? ' (ohne Betrag)' : ''), self::unterschrieben($e, $inhalt)));
    }
}
