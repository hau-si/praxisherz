<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Lernender Spamfilter für E-Mail-Anliegen (Stufe 2, Auftrag des Nutzers 20.12.2026): zählt, welche Merkmale (Wörter aus Betreff und Text,
 * Domain des Absenders) in Spam und in erwünschten Nachrichten vorkommen, und schätzt daraus für neue Nachrichten die Wahrscheinlichkeit.
 * Gelernt wird aus den Entscheidungen im Telefon („Als Spam einordnen“, „Kein Spam“, beantwortet, erledigt): das Telefon legt
 * dokumente_telefon/spam-lernen/<kennung>.json {kennung, spam} ab. Gespeichert werden nie Wörter oder Adressen, nur ihre Prüfwerte (HMAC mit
 * einem Schlüssel, der den Datenordner nicht verlässt) und Zähler. Er wirkt erst ab MINDEST gelernten Nachrichten je Seite und ändert nur die
 * Punkte der festen Bewertung (lib/postabruf.py) – die Praxis entscheidet weiter im Telefon.
 */
final class Spamfilter {
    public const MINDEST = 10;                 // so viele Spam- und so viele erwünschte Nachrichten, bevor der Filter mitredet
    public const SPAM_AB = 5;                  // gleich SPAM_AB in lib/postabruf.py (Test)
    public const SICHER_SPAM = 0.9;
    public const SICHER_GUT = 0.1;
    public const PLUS = 4;                     // Punkte bei „ähnelt früherem Spam“
    public const MINUS = 3;                    // Abzug bei „ähnelt erwünschten Nachrichten“
    public const MERKMALE_MAX = 400;           // je Nachricht
    public const TABELLE_MAX = 30000;          // Merkmale insgesamt; darüber fallen die seltensten weg
    private const KENNUNG = '/^[0-9]{8}_[0-9]{6}_mails?-[0-9a-f]{12}$/D';

    private static function datei(): string { return Speicher::$data . '/spamfilter.json'; }

    private static function schluessel(): string {
        $f = Speicher::$data . '/spamfilter.key';
        $k = @is_file($f) ? (string)@file_get_contents($f) : '';
        if (strlen($k) !== 32) {
            $k = random_bytes(32);
            file_put_contents($f, $k, LOCK_EX);
            chmod($f, 0600);
        }
        return $k;
    }

    /** Merkmale einer Nachricht als Prüfwerte (nie Klartext): Wörter aus Betreff und Text, Domain des Absenders, Echtheit. */
    public static function merkmale(array $n): array {
        $text = mb_strtolower((string)(is_string($n['betreff'] ?? null) ? $n['betreff'] : '') . ' ' . (string)(is_string($n['text'] ?? null) ? $n['text'] : ''));
        preg_match_all('/[\p{L}][\p{L}\p{N}]{2,24}/u', $text, $m);
        $roh = array_slice(array_values(array_unique($m[0])), 0, self::MERKMALE_MAX);
        $von = strtolower((string)(is_string($n['von'] ?? null) ? $n['von'] : ''));
        if (str_contains($von, '@')) $roh[] = '@' . substr($von, strrpos($von, '@') + 1);
        if (($n['echt'] ?? '') === 'nein') $roh[] = '!unbestaetigt';
        if (preg_match('#https?://#', $text)) $roh[] = '!link';
        $key = self::schluessel();
        return array_values(array_unique(array_map(static fn(string $w): string => substr(hash_hmac('sha256', $w, $key), 0, 12), $roh)));
    }

    private static function laden(): array {
        $d = json_decode((string)@file_get_contents(self::datei()), true);
        return is_array($d) && is_array($d['t'] ?? null) ? ['spam' => max(0, (int)($d['spam'] ?? 0)), 'gut' => max(0, (int)($d['gut'] ?? 0)), 't' => $d['t']] : ['spam' => 0, 'gut' => 0, 't' => []];
    }

    /** Stand für die Anzeige: gelernte Nachrichten je Seite und ob der Filter schon mitredet. */
    public static function stand(): array {
        $d = self::laden();
        return ['spam' => $d['spam'], 'gut' => $d['gut'], 'aktiv' => $d['spam'] >= self::MINDEST && $d['gut'] >= self::MINDEST];
    }

    /** Wahrscheinlichkeit 0…1, dass die Nachricht Spam ist; null = noch zu wenig gelernt oder nichts Bekanntes. */
    public static function bewerten(array $merkmale): ?float {
        $d = self::laden();
        if ($d['spam'] < self::MINDEST || $d['gut'] < self::MINDEST) return null;
        $werte = [];
        foreach ($merkmale as $h) {
            $z = $d['t'][$h] ?? null;
            if (!is_array($z)) continue;
            [$s, $g] = [(int)($z[0] ?? 0), (int)($z[1] ?? 0)];
            if ($s + $g < 2) continue;
            $ps = min(1.0, $s / $d['spam']);
            $pg = min(1.0, $g / $d['gut']);
            $p = $ps + $pg > 0 ? $ps / ($ps + $pg) : 0.5;
            $n = $s + $g;
            $werte[] = (0.5 + $n * $p) / (1 + $n);       // seltene Merkmale zählen vorsichtig
        }
        if (count($werte) < 3) return null;
        usort($werte, static fn(float $a, float $b): int => abs($b - 0.5) <=> abs($a - 0.5));
        $werte = array_slice($werte, 0, 15);
        [$ja, $nein] = [0.0, 0.0];
        foreach ($werte as $w) { $w = min(0.99, max(0.01, $w)); $ja += log($w); $nein += log(1 - $w); }
        return 1 / (1 + exp($nein - $ja));
    }

    /** Bewertung des Abrufprogramms um das Gelernte ergänzen: liefert die Nachricht mit angepasstem „spam“ {punkte, spam, gruende}. */
    public static function anwenden(array $n, array $merkmale): array {
        $spam = is_array($n['spam'] ?? null) ? $n['spam'] : [];
        $punkte = (int)($spam['punkte'] ?? 0);
        $gruende = array_values(array_filter((array)($spam['gruende'] ?? []), 'is_string'));
        $w = self::bewerten($merkmale);
        if ($w !== null && $w >= self::SICHER_SPAM) { $punkte += self::PLUS; $gruende[] = 'ähnelt früherem Spam'; }
        elseif ($w !== null && $w <= self::SICHER_GUT) $punkte = max(0, $punkte - self::MINUS);
        $n['spam'] = ['punkte' => $punkte, 'spam' => $punkte >= self::SPAM_AB, 'gruende' => array_slice($gruende, 0, 6)];
        return $n;
    }

    /** Merkmale einer übergebenen Nachricht aufheben, damit später aus der Entscheidung im Telefon gelernt werden kann. */
    public static function merken(string $kennung, array $merkmale): void {
        if (!preg_match(self::KENNUNG, $kennung) || !$merkmale) return;
        $f = Speicher::ordner('anliegen-merkmale') . "/$kennung.json";
        file_put_contents($f, (string)json_encode(['m' => array_values($merkmale), 'gelernt' => '']));
        chmod($f, 0600);
    }

    /** Aus einer Entscheidung lernen ($spam true = Spam, false = erwünscht). Eine geänderte Entscheidung nimmt die frühere zurück. */
    public static function lernen(string $kennung, bool $spam): bool {
        if (!preg_match(self::KENNUNG, $kennung)) return false;
        $f = Speicher::ordner('anliegen-merkmale') . "/$kennung.json";
        $e = json_decode((string)@file_get_contents($f), true);
        if (!is_array($e) || !is_array($e['m'] ?? null)) return false;
        $neu = $spam ? 'spam' : 'gut';
        $alt = (string)($e['gelernt'] ?? '');
        if ($alt === $neu) return false;
        $fh = fopen(self::datei(), 'c+');
        if ($fh === false || !flock($fh, LOCK_EX)) return false;
        try {
            $d = json_decode((string)stream_get_contents($fh), true);
            $d = is_array($d) && is_array($d['t'] ?? null) ? $d : ['spam' => 0, 'gut' => 0, 't' => []];
            $spalte = ['spam' => 0, 'gut' => 1];
            if ($alt !== '') $d[$alt] = max(0, (int)($d[$alt] ?? 0) - 1);
            $d[$neu] = (int)($d[$neu] ?? 0) + 1;
            foreach ($e['m'] as $h) {
                if (!is_string($h) || !preg_match('/^[0-9a-f]{12}$/D', $h)) continue;
                $z = is_array($d['t'][$h] ?? null) ? [(int)($d['t'][$h][0] ?? 0), (int)($d['t'][$h][1] ?? 0)] : [0, 0];
                if ($alt !== '') $z[$spalte[$alt]] = max(0, $z[$spalte[$alt]] - 1);
                $z[$spalte[$neu]]++;
                if ($z[0] + $z[1] > 0) $d['t'][$h] = $z; else unset($d['t'][$h]);
            }
            if (count($d['t']) > self::TABELLE_MAX) {          // die seltensten Merkmale fallen weg
                uasort($d['t'], static fn(array $a, array $b): int => ($b[0] + $b[1]) <=> ($a[0] + $a[1]));
                $d['t'] = array_slice($d['t'], 0, (int)(self::TABELLE_MAX * 0.8), true);
            }
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string)json_encode(['spam' => (int)$d['spam'], 'gut' => (int)$d['gut'], 't' => $d['t']]));
            fflush($fh);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
        @chmod(self::datei(), 0600);
        $e['gelernt'] = $neu;
        file_put_contents($f, (string)json_encode($e));
        return true;
    }

    /** Entscheidungen aus dem Telefon übernehmen (spam-lernen/<kennung>.json) und alte Merkmale wegräumen. Liefert die Zahl der gelernten. */
    public static function rueckmeldungen(): int {
        $n = 0;
        foreach (glob(Faxen::$austausch . '/spam-lernen/*.json') ?: [] as $f) {
            $w = is_link($f) || (int)@filesize($f) > 1024 ? null : json_decode((string)@file_get_contents($f), true);
            @unlink($f);
            if (!is_array($w) || !is_string($w['kennung'] ?? null) || !is_bool($w['spam'] ?? null)) continue;
            if (self::lernen($w['kennung'], $w['spam'])) $n++;
            try { Mailarchiv::spamEntscheidung($w['kennung'], $w['spam']); } catch (\Throwable) { /* das Archiv bleibt, wie es ist */ }
        }
        // So lange lässt sich zu einer Nachricht noch lernen (feste Frist)
        $grenze = dk_modul()->fristen()->grenze('merkmale');
        if ($grenze !== null) foreach (glob(Speicher::$data . '/anliegen-merkmale/*.json') ?: [] as $f) if (($zeit = @filemtime($f)) !== false && $zeit < $grenze) @unlink($f);
        return $n;
    }
}
