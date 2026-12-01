<?php
declare(strict_types=1);
namespace KienzleFragebogen;

/**
 * Fragebögen (Vorlagen) aus Bausteinen und die Prüfung der Antworten. Derselbe Aufbau geht an den Briefkasten (formular.js zeigt ihn an).
 * Bausteine: info (nur Text), janein, auswahl, mehrfach, skala (Zahlen, z. B. 0–5), text, textlang, datum, zahl, unterschrift.
 * „wenn“ zeigt einen Baustein nur, wenn die Antwort auf einen früheren passt. Wertung: Summe der Punkte (Skala-Wert, Punkte der Optionen)
 * mit Stufen („ab 10: mittlere Belastung“).
 */
final class Boegen {
    public const TYPEN = ['info' => 'Hinweistext', 'janein' => 'Ja/Nein', 'auswahl' => 'Auswahl (eine)', 'mehrfach' => 'Mehrfachauswahl', 'skala' => 'Skala (Zahlen)',
        'text' => 'Kurzer Text', 'textlang' => 'Langer Text', 'datum' => 'Datum', 'zahl' => 'Zahl', 'unterschrift' => 'Unterschrift'];
    public const MAX_BAUSTEINE = 80;

    private static function text(mixed $w, int $max, bool $zeilen = false): string {
        $w = is_string($w) ? trim($w) : (is_int($w) || is_float($w) ? (string)$w : '');
        if (!mb_check_encoding($w, 'UTF-8')) throw new \InvalidArgumentException('Ungültige Zeichen im Text.');
        $w = (string)preg_replace($zeilen ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', $zeilen ? '' : ' ', str_replace("\r\n", "\n", $w));
        if (mb_strlen($w) > $max) throw new \InvalidArgumentException('Ein Text ist zu lang (höchstens ' . $max . ' Zeichen).');
        return $w;
    }

    /** Fragebogen prüfen und vereinheitlichen. Wirft InvalidArgumentException mit verständlicher Meldung. */
    public static function pruefen(array $d): array {
        $roh = is_array($d['bausteine'] ?? null) ? array_values($d['bausteine']) : [];
        if (!$roh) throw new \InvalidArgumentException('Der Fragebogen braucht mindestens einen Baustein.');
        if (count($roh) > self::MAX_BAUSTEINE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_BAUSTEINE . ' Bausteine je Fragebogen.');
        $aus = [];
        $ids = [];
        foreach ($roh as $i => $b) {
            if (!is_array($b)) throw new \InvalidArgumentException('Baustein ' . ($i + 1) . ' ist ungültig.');
            $nr = 'Baustein ' . ($i + 1);
            $typ = (string)($b['typ'] ?? '');
            if (!isset(self::TYPEN[$typ])) throw new \InvalidArgumentException($nr . ': unbekannte Art.');
            $id = (string)($b['id'] ?? '');
            if (!preg_match('/^[a-z][a-z0-9]{0,11}$/D', $id) || isset($ids[$id])) $id = 'b' . ($i + 1) . substr(bin2hex(random_bytes(2)), 0, 3);
            $n = ['id' => $id, 'typ' => $typ, 'frage' => self::text($b['frage'] ?? '', 300)];
            if ($typ === 'info') {
                $n['text'] = self::text($b['text'] ?? '', 6000, true);
                if ($n['frage'] === '' && $n['text'] === '') throw new \InvalidArgumentException($nr . ': Text fehlt.');
            } elseif ($n['frage'] === '') {
                throw new \InvalidArgumentException($nr . ': Die Frage fehlt.');
            }
            $hilfe = self::text($b['hilfe'] ?? '', 300);
            if ($hilfe !== '') $n['hilfe'] = $hilfe;
            if ($typ !== 'info') $n['pflicht'] = ($b['pflicht'] ?? false) === true || ($b['pflicht'] ?? '') === '1';
            if ($typ === 'auswahl' || $typ === 'mehrfach') {
                $opt = [];
                foreach (array_slice(is_array($b['optionen'] ?? null) ? $b['optionen'] : [], 0, 31) as $o) {
                    $t = self::text(is_array($o) ? ($o['text'] ?? '') : $o, 120);
                    if ($t === '') continue;
                    $p = is_array($o) && is_numeric($o['punkte'] ?? null) ? max(-99, min(99, (int)$o['punkte'])) : 0;
                    $opt[] = ['text' => $t, 'punkte' => $p];
                }
                if (count($opt) < ($typ === 'mehrfach' ? 1 : 2) || count($opt) > 30) throw new \InvalidArgumentException($nr . ': ' . ($typ === 'mehrfach' ? '1' : '2') . ' bis 30 Antwortmöglichkeiten nötig.');
                $n['optionen'] = $opt;
            }
            if ($typ === 'skala') {
                $min = is_numeric($b['min'] ?? null) ? (int)$b['min'] : 0;
                $max = is_numeric($b['max'] ?? null) ? (int)$b['max'] : 5;
                if ($min < 0 || $max > 10 || $max - $min < 1) throw new \InvalidArgumentException($nr . ': Skala von 0 bis höchstens 10.');
                $n += ['min' => $min, 'max' => $max, 'links' => self::text($b['links'] ?? '', 80), 'rechts' => self::text($b['rechts'] ?? '', 80)];
            }
            if ($typ === 'zahl') {
                foreach (['min', 'max'] as $g) if (is_numeric($b[$g] ?? null) && ($b[$g] ?? '') !== '') $n[$g] = (float)$b[$g] == (int)$b[$g] ? (int)$b[$g] : (float)$b[$g];
                $e = self::text($b['einheit'] ?? '', 20);
                if ($e !== '') $n['einheit'] = $e;
            }
            $wenn = $b['wenn'] ?? null;
            if (is_array($wenn) && (string)($wenn['id'] ?? '') !== '') {
                $ziel = null;
                foreach ($aus as $vor) if ($vor['id'] === (string)$wenn['id']) $ziel = $vor;
                if (!$ziel) throw new \InvalidArgumentException($nr . ': Die Bedingung muss sich auf eine frühere Frage beziehen.');
                $wert = $wenn['wert'] ?? '';
                if ($ziel['typ'] === 'janein') {
                    if (!in_array($wert, ['ja', 'nein'], true)) throw new \InvalidArgumentException($nr . ': Bedingung „ja“ oder „nein“.');
                } elseif (in_array($ziel['typ'], ['auswahl', 'mehrfach'], true)) {
                    if (!is_numeric($wert) || (int)$wert < 0 || (int)$wert >= count($ziel['optionen'])) throw new \InvalidArgumentException($nr . ': Bedingung passt zu keiner Antwort.');
                    $wert = (int)$wert;
                } elseif ($ziel['typ'] === 'skala') {
                    if (!is_numeric($wert)) throw new \InvalidArgumentException($nr . ': Bedingung braucht eine Zahl.');
                    $wert = (int)$wert;
                } else {
                    throw new \InvalidArgumentException($nr . ': Bedingungen gehen nur nach Ja/Nein, Auswahl oder Skala.');
                }
                $n['wenn'] = ['id' => $ziel['id'], 'wert' => $wert];
            }
            $ids[$id] = true;
            $aus[] = $n;
        }
        $stufen = [];
        foreach (array_slice(is_array($d['wertung']['stufen'] ?? null) ? $d['wertung']['stufen'] : [], 0, 10) as $s) {
            if (!is_array($s) || !is_numeric($s['ab'] ?? null)) continue;
            $t = self::text($s['text'] ?? '', 80);
            if ($t !== '') $stufen[] = ['ab' => (int)$s['ab'], 'text' => $t];
        }
        usort($stufen, static fn($a, $b) => $a['ab'] <=> $b['ab']);
        $wertung = ($d['wertung']['aktiv'] ?? false) === true || ($d['wertung']['aktiv'] ?? '') === '1' ? ['aktiv' => true, 'stufen' => $stufen] : ['aktiv' => false, 'stufen' => $stufen];
        return ['einleitung' => self::text($d['einleitung'] ?? '', 3000, true), 'bausteine' => $aus, 'wertung' => $wertung];
    }

    // ---- Antworten -----------------------------------------------------------------------------------------------------------

    private static function sichtbar(array $b, array $antworten): bool {
        if (!isset($b['wenn'])) return true;
        $w = $antworten[$b['wenn']['id']] ?? null;
        if ($w === null) return false;
        return is_array($w) ? in_array($b['wenn']['wert'], $w, true) : (string)$w === (string)$b['wenn']['wert'];
    }

    /**
     * Antworten des Patienten gegen den Fragebogen prüfen (alles, was nicht passt, wird verworfen bzw. führt zur Ablehnung).
     * Unterschriften: PNG als data:-Adresse, höchstens 200 KB. @return array<string,mixed>
     */
    public static function antwortenPruefen(array $bogen, mixed $roh): array {
        if (!is_array($roh)) throw new \InvalidArgumentException('Antworten fehlen.');
        $aus = [];
        foreach ($bogen['bausteine'] as $b) {
            if ($b['typ'] === 'info' || !self::sichtbar($b, $aus)) continue;
            $w = $roh[$b['id']] ?? null;
            if ($w === null || $w === '' || $w === []) continue;
            $ok = match ($b['typ']) {
                'janein' => in_array($w, ['ja', 'nein'], true),
                'auswahl' => is_int($w) && $w >= 0 && $w < count($b['optionen']),
                'mehrfach' => is_array($w) && array_is_list($w) && count($w) === count(array_unique($w)) && !array_filter($w, static fn($x) => !is_int($x) || $x < 0 || $x >= count($b['optionen'])),
                'skala' => is_int($w) && $w >= $b['min'] && $w <= $b['max'],
                'text' => is_string($w) && mb_check_encoding($w, 'UTF-8') && mb_strlen($w) <= 300,
                'textlang' => is_string($w) && mb_check_encoding($w, 'UTF-8') && mb_strlen($w) <= 3000,
                'datum' => is_string($w) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $w) && checkdate((int)substr($w, 5, 2), (int)substr($w, 8, 2), (int)substr($w, 0, 4)),
                'zahl' => is_string($w) && preg_match('/^-?\d{1,7}([.,]\d{1,3})?$/D', $w),
                'unterschrift' => is_string($w) && strlen($w) <= 280000 && str_starts_with($w, 'data:image/png;base64,') && self::png($w) !== null,
                default => false,
            };
            if (!$ok) throw new \InvalidArgumentException('Antwort auf „' . mb_substr($b['frage'], 0, 40) . '“ ist ungültig.');
            if (is_string($w) && in_array($b['typ'], ['text', 'textlang'], true)) $w = trim((string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $w));
            if ($b['typ'] === 'mehrfach') sort($w);
            $aus[$b['id']] = $w;
        }
        foreach ($bogen['bausteine'] as $b) {
            if (($b['pflicht'] ?? false) && self::sichtbar($b, $aus) && !array_key_exists($b['id'], $aus)) throw new \InvalidArgumentException('Pflichtfrage „' . mb_substr($b['frage'], 0, 40) . '“ fehlt.');
        }
        return $aus;
    }

    /** PNG-Daten aus einer data:-Adresse (geprüfter Kopf), sonst null. */
    public static function png(string $dataUrl): ?string {
        $bin = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);
        return $bin !== false && strlen($bin) <= 200000 && str_starts_with($bin, "\x89PNG\r\n\x1a\n") ? $bin : null;
    }

    /** Summe der Punkte, oder null ohne Wertung. */
    public static function punkte(array $bogen, array $antworten): ?int {
        if (!($bogen['wertung']['aktiv'] ?? false)) return null;
        $s = 0;
        foreach ($bogen['bausteine'] as $b) {
            $w = $antworten[$b['id']] ?? null;
            if ($w === null) continue;
            if ($b['typ'] === 'skala') $s += (int)$w;
            if ($b['typ'] === 'auswahl') $s += (int)($b['optionen'][$w]['punkte'] ?? 0);
            if ($b['typ'] === 'mehrfach') foreach ($w as $i) $s += (int)($b['optionen'][$i]['punkte'] ?? 0);
        }
        return $s;
    }

    public static function stufe(array $bogen, ?int $punkte): string {
        if ($punkte === null) return '';
        $t = '';
        foreach ($bogen['wertung']['stufen'] ?? [] as $s) if ($punkte >= $s['ab']) $t = $s['text'];
        return $t;
    }

    /** Höchste erreichbare Punktzahl (für „18 von 40“). */
    public static function hoechstens(array $bogen): int {
        $s = 0;
        foreach ($bogen['bausteine'] as $b) {
            if ($b['typ'] === 'skala') $s += $b['max'];
            if ($b['typ'] === 'auswahl') $s += max(0, ...array_column($b['optionen'], 'punkte'));
            if ($b['typ'] === 'mehrfach') foreach ($b['optionen'] as $o) $s += max(0, $o['punkte']);
        }
        return $s;
    }

    /** Antwort als Text (Ansicht und PDF). */
    public static function antwortText(array $b, mixed $w): string {
        if ($w === null || $w === '' || $w === []) return '–';
        return match ($b['typ']) {
            'janein' => $w === 'ja' ? 'Ja' : 'Nein',
            'auswahl' => (string)($b['optionen'][$w]['text'] ?? '–'),
            'mehrfach' => implode(', ', array_map(static fn($i) => (string)($b['optionen'][$i]['text'] ?? ''), $w)),
            'skala' => (string)$w . ($w === $b['min'] && $b['links'] !== '' ? ' – ' . $b['links'] : ($w === $b['max'] && $b['rechts'] !== '' ? ' – ' . $b['rechts'] : '')),
            'datum' => substr($w, 8, 2) . '.' . substr($w, 5, 2) . '.' . substr($w, 0, 4),
            'zahl' => str_replace('.', ',', (string)$w) . (isset($b['einheit']) ? ' ' . $b['einheit'] : ''),
            'unterschrift' => 'unterschrieben',
            default => (string)$w,
        };
    }

    // ---- Vorlagen in der Datenbank -------------------------------------------------------------------------------------------

    /** @return list<array{id:int,titel:string,kurz:string,aktiv:bool,muster:string,version:int,geaendert:int,daten:array}> */
    public static function alle(bool $nurAktiv = false): array {
        self::musterAnlegen();
        $o = [];
        foreach (Speicher::pdo()->query('SELECT * FROM boegen ORDER BY titel COLLATE NOCASE') as $z) {
            if ($nurAktiv && !(int)$z['aktiv']) continue;
            $o[] = ['id' => (int)$z['id'], 'titel' => $z['titel'], 'kurz' => $z['kurz'], 'aktiv' => (bool)$z['aktiv'], 'muster' => $z['muster'], 'version' => (int)$z['version'],
                'geaendert' => (int)$z['geaendert'], 'daten' => (array)json_decode($z['daten'], true)];
        }
        return $o;
    }

    public static function eins(int $id): ?array {
        foreach (self::alle() as $b) if ($b['id'] === $id) return $b;
        return null;
    }

    public static function speichern(int $id, string $titel, string $kurz, bool $aktiv, array $daten, string $wer): int {
        $titel = self::text($titel, 80);
        if ($titel === '') throw new \InvalidArgumentException('Bitte einen Titel eintragen.');
        $kurz = self::text($kurz, 120);
        $json = (string)json_encode(self::pruefen($daten), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 150000) throw new \InvalidArgumentException('Der Fragebogen ist zu groß.');
        $pdo = Speicher::pdo();
        if ($id > 0) {
            $s = $pdo->prepare('UPDATE boegen SET titel = ?, kurz = ?, aktiv = ?, daten = ?, version = version + 1, geaendert = ?, geaendert_von = ? WHERE id = ?');
            $s->execute([$titel, $kurz, $aktiv ? 1 : 0, $json, time(), $wer, $id]);
            if ($s->rowCount() !== 1) throw new \InvalidArgumentException('Fragebogen nicht gefunden.');
            return $id;
        }
        $pdo->prepare('INSERT INTO boegen (titel, kurz, daten, aktiv, geaendert, geaendert_von) VALUES (?, ?, ?, ?, ?, ?)')->execute([$titel, $kurz, $json, $aktiv ? 1 : 0, time(), $wer]);
        return (int)$pdo->lastInsertId();
    }

    public static function loeschen(int $id): void {
        Speicher::pdo()->prepare('DELETE FROM boegen WHERE id = ?')->execute([$id]);   // verschickte Einladungen behalten ihre eigene Kopie
    }

    /** Mitgelieferte Muster einmal anlegen (gelöschte Muster kommen nicht wieder). */
    public static function musterAnlegen(): void {
        if (Speicher::wert('muster') === '1') return;
        $pdo = Speicher::pdo();
        foreach (Muster::alle() as $schluessel => $m) {
            $pdo->prepare('INSERT INTO boegen (titel, kurz, daten, aktiv, muster, geaendert, geaendert_von) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$m['titel'], $m['kurz'], (string)json_encode(self::pruefen($m), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $m['aktiv'] ? 1 : 0, $schluessel, time(), '']);
        }
        Speicher::setzen('muster', '1');
    }
}
