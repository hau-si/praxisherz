<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Knöpfe beim Vidieren (24.12.2026): Ein Tipp heißt „gesehen“, gibt den Text als Aufgabe an die Anmeldung oder schreibt ihn als Vermerk und zeigt den
 * nächsten Brief. „Patient informieren …“ schickt dabei eine feste Nachricht (Mitteilen); ohne Einwilligung wird daraus die Aufgabe „Patient anrufen“.
 * Die Praxis legt sie unter Einstellungen → Arzt und Akte fest (Einstellung vidier_knoepfe, JSON-Liste {id, text, art, frist, einheit}).
 */
final class Vidierknoepfe {
    public const MAX = 10;
    public const TEXT_MAX = 60;
    public const ARTEN = ['aufgabe' => 'Aufgabe für die Anmeldung', 'vermerk' => 'nur Vermerk',
        'm_unauffaellig' => 'Nachricht an den Patienten: unauffällig', 'm_termin' => 'Nachricht an den Patienten: Termin vereinbaren', 'm_anrufen' => 'Nachricht an den Patienten: bitte anrufen',
        'm_bereit' => 'Nachricht an den Patienten: Rezept oder Änderung'];
    public const EINHEITEN = ['tage' => 'Tage', 'wochen' => 'Wochen'];
    public const NUR_ABLEGEN = 'Nur ablegen';
    private const VORGABE = [
        ['id' => 'termin', 'text' => 'Termin vereinbaren', 'art' => 'aufgabe', 'frist' => 0, 'einheit' => 'tage'],
        ['id' => 'anrufen', 'text' => 'Patient anrufen', 'art' => 'aufgabe', 'frist' => 0, 'einheit' => 'tage'],
        ['id' => 'plan', 'text' => 'Medikamentenplan anpassen', 'art' => 'aufgabe', 'frist' => 0, 'einheit' => 'tage'],
        ['id' => 'ablegen', 'text' => self::NUR_ABLEGEN, 'art' => 'vermerk', 'frist' => 0, 'einheit' => 'tage'],
        ...self::NEU,
    ];
    /** Später dazugekommen: Eine eigene Liste bekommt sie einmal dazu, bis die Praxis die Knöpfe das nächste Mal speichert (Einstellung vidier_mitteilen). */
    private const NEU = [
        ['id' => 'mtunauff', 'text' => 'Patient informieren: unauffällig', 'art' => 'm_unauffaellig', 'frist' => 0, 'einheit' => 'tage'],
        ['id' => 'mttermin', 'text' => 'Patient informieren: Termin', 'art' => 'm_termin', 'frist' => 0, 'einheit' => 'tage'],
    ];

    /** @return list<array{id:string,text:string,art:string,frist:int,einheit:string}> */
    public static function alle(): array {
        $j = json_decode(Speicher::wert('vidier_knoepfe', ''), true);
        if (!is_array($j)) return self::VORGABE;
        $o = [];
        foreach ($j as $b) {
            if (!is_array($b) || !preg_match('/^[a-z0-9]{1,12}$/D', (string)($b['id'] ?? '')) || !is_string($b['text'] ?? null) || $b['text'] === '' || !isset(self::ARTEN[$b['art'] ?? ''])) continue;
            $o[] = ['id' => (string)$b['id'], 'text' => $b['text'], 'art' => (string)$b['art'], 'frist' => max(0, (int)($b['frist'] ?? 0)), 'einheit' => isset(self::EINHEITEN[$b['einheit'] ?? '']) ? (string)$b['einheit'] : 'tage'];
        }
        if (Speicher::wert('vidier_mitteilen', '') !== '1') array_push($o, ...self::NEU);
        return array_slice($o, 0, self::MAX);
    }

    /** Welche Nachricht schickt diese Art ('' = keine)? */
    public static function nachricht(string $art): string { return str_starts_with($art, 'm_') && isset(Mitteilen::TEXTE[substr($art, 2)]) ? substr($art, 2) : ''; }

    public static function eins(string $id): ?array {
        foreach (self::alle() as $b) if ($b['id'] === $id) return $b;
        return null;
    }

    /** Texte, die nur ein Vermerk sind: kein Auftrag, dem jemand nachgehen müsste. @return list<string> */
    public static function vermerke(): array {
        return [self::NUR_ABLEGEN, ...array_column(array_filter(self::alle(), static fn(array $b): bool => $b['art'] === 'vermerk'), 'text')];
    }

    /** Frist als Tag ('' = keine); fällt sie auf einen geschlossenen Tag, gilt der nächste Praxistag. */
    public static function bis(array $b, ?string $heute = null): string {
        return $b['art'] !== 'aufgabe' || $b['frist'] < 1 ? '' : Praxistage::ab(Praxistage::plus($heute ?? date('Y-m-d'), $b['frist'] * ($b['einheit'] === 'wochen' ? 7 : 1)));
    }

    /** „1 Tag“, „2 Wochen“ */
    public static function fristText(array $b): string {
        return $b['frist'] < 1 ? '' : $b['frist'] . ' ' . ($b['frist'] === 1 ? ['tage' => 'Tag', 'wochen' => 'Woche'][$b['einheit']] : self::EINHEITEN[$b['einheit']]);
    }

    /** Aus dem Formular: Zeilen in der gezeigten Reihenfolge, ohne Text = kein Knopf. */
    public static function speichern(array $p): void {
        $feld = static fn(string $n, int $i): string => is_array($p[$n] ?? null) && is_string($p[$n][$i] ?? null) ? trim($p[$n][$i]) : '';
        $o = $ids = [];
        for ($i = 0; $i < self::MAX; $i++) {
            $text = Dokumente::zeile($feld('text', $i), 200);
            if ($text === '') continue;
            if (mb_strlen($text) > self::TEXT_MAX) throw new \InvalidArgumentException('Der Text „' . mb_substr($text, 0, 30) . ' …“ ist zu lang (höchstens ' . self::TEXT_MAX . ' Zeichen).');
            if (in_array(mb_strtolower($text), array_map('mb_strtolower', array_column($o, 'text')), true)) throw new \InvalidArgumentException('„' . $text . '“ steht zweimal da.');
            $art = $feld('art', $i);
            if (!isset(self::ARTEN[$art])) throw new \InvalidArgumentException('Bitte bei „' . $text . '“ wählen: Aufgabe, Vermerk oder Nachricht.');
            $frist = $feld('frist', $i);
            if (!preg_match('/^[0-9]{0,2}$/D', $frist)) throw new \InvalidArgumentException('Frist bei „' . $text . '“ bitte als Zahl von 1 bis 99 (leer = keine).');
            $id = preg_match('/^[a-z0-9]{1,12}$/D', $feld('kennung', $i)) && !isset($ids[$feld('kennung', $i)]) ? $feld('kennung', $i) : bin2hex(random_bytes(4));
            $ids[$id] = true;
            $o[] = ['id' => $id, 'text' => $text, 'art' => $art, 'frist' => $art === 'aufgabe' ? (int)$frist : 0, 'einheit' => $feld('einheit', $i) === 'wochen' ? 'wochen' : 'tage'];
        }
        Speicher::setzen('vidier_mitteilen', '1');
        Speicher::setzen('vidier_knoepfe', (string)json_encode($o, JSON_UNESCAPED_UNICODE));
    }
}
