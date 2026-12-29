<?php
declare(strict_types=1);

namespace PraxisherzTasks;

/**
 * „Aus anderen Modulen“ in „Mein Tag“ (Wunsch des Nutzers 17.12.2026: nichts doppelt führen). Telefon, Dokumente, Doku und QM behalten ihre Aufgaben
 * selbst; sie legen in ihrem Austauschordner mit Aufgaben nur Zahlen ab (fuer-aufgaben.json: je Tag „ab“, Ziel '' alle | p:<Arbeitsplatz> |
 * u:<Anmeldename>, Art, Zahl – nie Inhalte). Aufgaben legt dort seine Arbeitsplätze ab (plaetze.json), damit die Module sie als Ziel anbieten.
 * Die Basis schreibt die offenen Aufgaben nach Hausbesuchen als eine Zahl in den Ordner der Verbindung „arbeitsplatz“ (hausbesuche.json); zu sehen nur mit dem Recht
 * „Hausbesuche“ der Basis. Titel, Texte und Links stehen hier fest; aus den Dateien kommen nur Zahlen. Abgehakt wird im jeweiligen Modul. docs/MODUL-SCHNITTSTELLE.md.
 */
final class AndereModule {
    /** Modul-ID => [Titel, Austauschordner, Link] */
    public const MODULE = ['telefon' => ['Telefon', 'tasks_telefon', '/telefon/'], 'dokumente' => ['Dokumente', 'dokumente_tasks', '/dokumente/aufgaben'], 'doku' => ['Doku', 'doku_tasks', '/doku/aufgaben'], 'qm' => ['QM', 'qm_tasks', '/qm/']];
    /** Eigener Link je Art, wo die Seite des Moduls nicht passt: „Modul|Art“ => Link */
    private const LINKS = ['qm|aufgabe' => '/qm/besprechung#aufgaben'];
    /** Art => [Einzahl, Mehrzahl] */
    public const ARTEN = ['wiedervorlage' => ['Wiedervorlage', 'Wiedervorlagen'], 'aufgabe' => ['Aufgabe', 'Aufgaben'], 'lesen' => ['Dokument zu lesen', 'Dokumente zu lesen']];
    public const MAX_EINTRAEGE = 2000;
    public static string $wurzel = '/var/spool/praxisherz/austausch';
    public static ?string $heute = null;
    /** Zahl aus der Basis: offene Aufgaben für die Anmeldung nach Hausbesuchen. */
    public static string $hausbesuche = '/var/spool/praxisherz/arbeitsplatz/tasks/hausbesuche.json';

    private static function ordner(string $modul): string { return self::$wurzel . '/' . self::MODULE[$modul][1]; }

    private static function da(string $modul): bool { $o = self::ordner($modul); return @is_dir($o) && !is_link($o); }

    /** Arbeitsplätze in jeden vorhandenen Ordner legen (wie für den Dienstplan); schreibt nur bei geändertem Inhalt. */
    public static function melden(): void {
        $neu = null;
        foreach (array_keys(self::MODULE) as $m) {
            if (!self::da($m)) continue;
            $neu ??= (string)json_encode(['format' => 1, 'plaetze' => array_map(fn($p) => ['id' => (int)$p['id'], 'name' => (string)$p['name']], Aufgaben::plaetze())], JSON_UNESCAPED_UNICODE);
            $datei = self::ordner($m) . '/plaetze.json';
            if ((string)@file_get_contents($datei) === $neu) continue;
            $tmp = $datei . '.neu';
            if (@file_put_contents($tmp, $neu) === false) continue;
            @chmod($tmp, 0660);
            @rename($tmp, $datei);
        }
    }

    /**
     * Zeilen für „Mein Tag“: je Modul, Art und Ziel die Zahl, die heute fällig ist (ab ≤ heute) und $login bzw. einen seiner Arbeitsplätze
     * heute oder alle betrifft. @param list<int> $plaetze @return list<array{modul:string, titel:string, link:string, text:string, n:int, fuer:string}>
     */
    public static function zeilen(string $login, array $plaetze, bool $hausbesuche = false): array {
        $heute = self::$heute ?? date('Y-m-d');
        $namen = array_column(Aufgaben::plaetze(), 'name', 'id');
        $out = [];
        foreach (self::MODULE as $m => [$titel, , $link]) {
            if (!self::da($m)) continue;
            $f = self::ordner($m) . '/fuer-aufgaben.json';
            $d = is_link($f) || @filesize($f) > 500000 ? null : json_decode((string)@file_get_contents($f), true);
            $summe = [];
            foreach (array_slice(is_array($d) && ($d['format'] ?? 0) === 1 ? (array)($d['eintraege'] ?? []) : [], 0, self::MAX_EINTRAEGE) as $e) {
                if (!is_array($e) || !is_string($e['ab'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $e['ab']) || $e['ab'] > $heute) continue;
                if (!isset(self::ARTEN[$e['art'] ?? '']) || !is_int($e['n'] ?? null) || $e['n'] < 1 || $e['n'] > 99999) continue;
                $fuer = is_string($e['fuer'] ?? null) ? $e['fuer'] : '-';
                $ziel = match (true) {
                    $fuer === '' => 'alle',
                    $fuer === 'u:' . $login => 'mich',
                    preg_match('/^p:([0-9]{1,9})$/D', $fuer, $p) === 1 && in_array((int)$p[1], $plaetze, true) => 'p:' . (int)$p[1],
                    default => null,
                };
                if ($ziel === null) continue;
                $summe[$e['art'] . '|' . $ziel] = ($summe[$e['art'] . '|' . $ziel] ?? 0) + $e['n'];
            }
            foreach ($summe as $key => $n) {
                [$art, $ziel] = explode('|', $key, 2);
                $fuerText = match (true) { $ziel === 'mich' => 'für Sie', $ziel === 'alle' => 'für alle', default => 'für ' . ($namen[(int)substr($ziel, 2)] ?? 'Ihren Arbeitsplatz') };
                $out[] = ['modul' => $m, 'titel' => $titel, 'link' => self::LINKS[$m . '|' . $art] ?? $link, 'n' => $n, 'text' => $n . ' ' . self::ARTEN[$art][$n === 1 ? 0 : 1], 'fuer' => $fuerText];
            }
        }
        $f = self::$hausbesuche;
        $d = !$hausbesuche || is_link($f) || @filesize($f) > 1000 ? null : json_decode((string)@file_get_contents($f), true);
        $n = is_array($d) && ($d['format'] ?? 0) === 1 && is_int($d['danach'] ?? null) ? min(9999, $d['danach']) : 0;
        if ($n > 0) $out[] = ['modul' => 'hausbesuche', 'titel' => 'Hausbesuche', 'link' => '/verwaltung/hausbesuche#danach', 'n' => $n, 'text' => $n . ' ' . self::ARTEN['aufgabe'][$n === 1 ? 0 : 1], 'fuer' => 'für alle'];
        // Zuerst, was mich selbst betrifft, dann der Arbeitsplatz, dann alle
        $rang = static fn(array $z): int => $z['fuer'] === 'für Sie' ? 0 : ($z['fuer'] === 'für alle' ? 2 : 1);
        usort($out, fn($a, $b) => [$rang($a), array_search($a['modul'], array_keys(self::MODULE), true)] <=> [$rang($b), array_search($b['modul'], array_keys(self::MODULE), true)]);
        return $out;
    }
}
