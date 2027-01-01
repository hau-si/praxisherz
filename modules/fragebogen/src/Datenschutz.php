<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Datenschutz-Unterschrift im Fragebogen (Entscheidung des Nutzers 22.12.2026): Unterschreibt ein geprüfter Patient einen Baustein, der dafür zählt
 * (Boegen::zaehltDatenschutz), merkt sich das Modul dauerhaft nur Prüfwerte des Patienten und den Tag – keine Inhalte, damit der Stand auch nach dem Löschen
 * des Bogens bleibt. Die Patientenkarte zeigt die neuere der Unterschriften aus Fragebogen und Signatur. Widerrufe und die Gültigkeitsdauer tauschen beide
 * Module über den Austauschordner fragebogen_signatur aus (docs/MODUL-SCHNITTSTELLE.md), damit ein Widerruf auch ohne Recht im anderen Modul gilt.
 */
final class Datenschutz {
    /** Höchste Gültigkeitsdauer, die sich in der Signatur einstellen lässt (Monate); so lange bleibt der Stand, wenn sie nicht bekannt ist. */
    public const MONATE_MAX = 120;

    /** Hat der Patient einen Baustein unterschrieben, der als Datenschutz-Unterschrift zählt? */
    public static function unterschrieben(array $e, array $inhalt): bool {
        foreach ((array)($e['bogen']['bausteine'] ?? []) as $b) {
            $w = $inhalt['antworten'][$b['id'] ?? ''] ?? null;
            if (Boegen::zaehltDatenschutz($b) && is_string($w) && Boegen::png($w) !== null) return true;
        }
        return false;
    }

    /** Prüfwerte eines Patienten wie in der Signatur (Karte::werte): Patientennummer; Name mit Geburtsdatum ('' = fehlt). @return array{0:string,1:string} */
    public static function werte(array $p): array {
        if (class_exists('PraxisherzPatienten')) \PraxisherzPatienten::verzeichnis();     // lädt die Klasse der Basis auch ohne Verzeichnis
        $k = 'Praxisherz\\Core\\Verzeichnis';
        if (!class_exists($k, false)) return ['', ''];
        $a = $k::angaben($p);
        $teile = $k::namensTeile($a['vorname'], $a['nachname']);
        return [$a['nummer'] !== '' ? hash('sha256', 'nummer|' . $a['nummer']) : '', count($teile) > 1 && $a['geburtsdatum'] !== '' ? hash('sha256', 'person|' . implode(' ', $teile) . '|' . $a['geburtsdatum']) : ''];
    }

    /** Unterschrift merken, je Bogen einmal. $e: ausgefüllte Einladung mit richtigem oder freigegebenem Geburtsdatum bzw. zugeordneter fester Link. */
    public static function merken(array $e, array $inhalt): bool {
        if ((int)($e['geb_ok'] ?? 0) !== 1 || (string)($e['vertretung'] ?? '') !== '' || !self::unterschrieben($e, $inhalt)) return false;
        $p = Zentral::patient($e, $inhalt);
        if (!$p) return false;
        // Fehlt die Nummer am Bogen, die des sicheren Treffers im Verzeichnis: dann bleibt die Unterschrift auch nach einer Namensänderung zugeordnet
        if ($p['nummer'] === '' && ($v = \PraxisherzPatienten::verzeichnis())) {
            try { $p['nummer'] = (string)($v::sicher($p)['nummer'] ?? ''); } catch (\PDOException) { /* dann ohne */ }
        }
        [$nr, $person] = self::werte($p);
        if ($nr === '' && $person === '') return false;
        Speicher::pdo()->prepare('INSERT OR IGNORE INTO datenschutz (einladung, nummer_hash, person_hash, unterschrieben) VALUES (?, ?, ?, ?)')
            ->execute([(string)$e['id'], $nr, $person, (int)$e['ausgefuellt']]);
        return true;
    }

    /**
     * Bogen von Hand gelöscht, bevor er abgelegt war (z. B. falsch zugeordnet): Seine Unterschrift zählt nicht mehr. Nach der Ablage und nach der Aufbewahrungsfrist
     * bleibt der Stand; ein erklärter Widerruf bleibt immer.
     */
    public static function verworfen(array $e): void {
        if ((string)$e['status'] === 'ausgefuellt') Speicher::pdo()->prepare('DELETE FROM datenschutz WHERE einladung = ? AND widerrufen = 0')->execute([(string)$e['id']]);
    }

    /** Schon ausgefüllte, noch vorhandene Bögen (nach dem Update einmal; im Abgleich auch, was beim Ausfüllen nicht gemerkt werden konnte). @return int geprüfte Bögen */
    public static function nachtragen(\PraxisherzModul $k, int $max = 200): int {
        if (self::werte(['nummer' => '1']) === ['', '']) return 0;          // Basis ohne Verzeichnis: später
        $pdo = Speicher::pdo();
        $s = $pdo->prepare("SELECT id FROM einladungen WHERE ds_offen = 1 AND status IN ('ausgefuellt', 'abgelegt') AND geb_ok = 1 AND vertretung = '' AND antworten <> '' LIMIT ?");
        $s->bindValue(1, $max, \PDO::PARAM_INT);
        $s->execute();
        $n = 0;
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $e = Einladungen::eins((string)$id);
            // Erst der Bogen (ohne Entschlüsseln): Die meisten haben keinen solchen Baustein
            if ($e && array_filter((array)($e['bogen']['bausteine'] ?? []), Boegen::zaehltDatenschutz(...))) {
                try { $inhalt = Einladungen::antworten($k, $e); } catch (\Throwable) { continue; }        // Schlüssel gerade nicht lesbar: beim nächsten Mal
                self::merken($e, $inhalt);
            }
            $pdo->prepare('UPDATE einladungen SET ds_offen = 0 WHERE id = ?')->execute([$id]);
            $n++;
        }
        return $n;
    }

    // ---- Patientenkarte ----------------------------------------------------------------------------------------------------------------

    /** Bedingung für die Unterschriften dieses Patienten, wie in der Signatur (Karte::wo). @return array{0:string,1:list<string>}|null */
    private static function wo(array $patient): ?array {
        [$nr, $person] = self::werte($patient);
        if ($patient['nur_nummer'] ?? false) $person = '';            // Namensvetter mit gleichem Geburtsdatum: nur die Nummer zählt
        $teil = $werte = [];
        // Ging die Nummer inzwischen an jemand anderen, zählt nur, was er selbst unterschrieben hat (method_exists: ältere Basis)
        $seit = $nr !== '' && method_exists('PraxisherzPatienten', 'nummerSeit') ? \PraxisherzPatienten::nummerSeit((string)$patient['nummer']) : 0;
        if ($seit > 0) { $teil[] = '(nummer_hash = ? AND (unterschrieben >= CAST(? AS INTEGER) OR person_hash = ?))'; array_push($werte, $nr, $seit, $person !== '' ? $person : '-'); }
        elseif ($nr !== '') { $teil[] = 'nummer_hash = ?'; $werte[] = $nr; }
        if ($person !== '') { $teil[] = '(person_hash = ?' . ($nr !== '' ? " AND nummer_hash = ''" : '') . ')'; $werte[] = $person; }
        return $teil ? ['(' . implode(' OR ', $teil) . ')', $werte] : null;
    }

    /** Neueste Unterschrift dieses Patienten mit dem letzten Widerruf („ende“; er gilt für alle Unterschriften davor). */
    private static function letzte(array $patient): ?array {
        $wo = self::wo($patient);
        if ($wo === null) return null;
        $s = Speicher::pdo()->prepare('SELECT * FROM datenschutz WHERE ' . $wo[0] . ' ORDER BY unterschrieben DESC');
        $s->execute($wo[1]);
        $alle = $s->fetchAll();
        if (!$alle) return null;
        $m = (int)Speicher::wert('ds_monate');
        $ende = max(array_map('intval', array_column($alle, 'widerrufen')));
        $bis = $m > 0 ? self::plus((int)$alle[0]['unterschrieben'], $m) : 0;
        $zurueck = $ende >= (int)$alle[0]['unterschrieben'];
        $unklar = !$zurueck && self::unklar();
        return $alle[0] + ['ende' => $ende, 'bis' => $bis, 'zurueck' => $zurueck, 'unklar' => $unklar, 'gilt' => !$zurueck && !$unklar && ($bis === 0 || $bis > time())];
    }

    /**
     * Die Signatur ist da, hat aber Gültigkeit und Widerrufe noch nicht gemeldet (gerade installiert oder ältere Fassung): nicht als gültig zeigen. Der Austauschordner
     * bleibt nach dem Entfernen eines Moduls stehen; dass die Signatur läuft, zeigt pads.json (ihr Pad-Dienst schreibt sie alle zehn Minuten).
     */
    private static function unklar(): bool {
        if (Speicher::wert('ds_monate') !== '' || !@is_dir(Pad::$austausch) || @is_file(Pad::$austausch . '/datenschutz-signatur.json')) return false;
        return max((int)@filemtime(Pad::$austausch . '/pads.json'), (int)@filemtime(Pad::$austausch)) > time() - 3600;
    }

    private static function plus(int $zeit, int $monate): int { return (new \DateTimeImmutable('@' . $zeit))->modify("+$monate months")->getTimestamp(); }

    /** Feld „datenschutz“ der Karte; ohne Unterschrift im Fragebogen fehlt es (dann gilt allein die Signatur). */
    public static function karte(array $r, string $base, array $patient): array {
        if (!$r['lesen'] && !$r['einladen']) return [];
        self::abgleichen();
        $e = self::letzte($patient);
        if ($e === null) return [];
        $tag = static fn(int $z): string => date('d.m.Y', $z);
        $s = Speicher::pdo()->prepare("SELECT 1 FROM einladungen WHERE id = ? AND status IN ('ausgefuellt', 'abgelegt')");
        $s->execute([$e['einladung']]);
        $da = (bool)$s->fetchColumn();
        return ['datenschutz' => ['stufe' => $e['gilt'] ? 'ok' : 'warn',
            'marke' => $e['gilt'] ? 'Datenschutz unterschrieben' : ($e['zurueck'] ? 'Datenschutz widerrufen' : ($e['unklar'] ? 'Datenschutz prüfen' : 'Datenschutz abgelaufen')), 'kurz' => $e['gilt'] ? 'Datenschutz' : '',
            'text' => $e['gilt'] ? ($e['bis'] ? 'Gültig bis ' . $tag($e['bis']) : 'Unterschrieben') . ($da ? '' : ' – der Bogen ist hier nicht mehr gespeichert') : ($e['zurueck'] ? 'Widerrufen am ' . $tag($e['ende'])
                : ($e['unklar'] ? 'Unterschrieben, die Signatur hat Gültigkeit und Widerrufe noch nicht gemeldet. Bleibt das so, bitte das Modul Signatur aktualisieren' : 'Abgelaufen am ' . $tag($e['bis']))),
            'seit' => $tag((int)$e['unterschrieben']), 'quelle' => 'aus dem Fragebogen', 'ansehen' => $da && $r['lesen'] ? $base . '/pdf/' . rawurlencode((string)$e['einladung']) : '',
            'anfragen' => '', 'widerrufen' => $e['gilt'] && $r['lesen'], 'zeit' => (int)$e['unterschrieben'], 'ende' => $e['ende']]];
    }

    public static function widerrufen(bool $darf, array $patient): string {
        if (!$darf) throw new \InvalidArgumentException('Dafür fehlt das Recht „Antworten ansehen“.');
        if (!(self::letzte($patient)['gilt'] ?? false)) throw new \InvalidArgumentException('Es gibt keine gültige Datenschutz-Unterschrift.');
        [$wo, $werte] = self::wo($patient);
        Speicher::pdo()->prepare('UPDATE datenschutz SET widerrufen = ? WHERE widerrufen = 0 AND ' . $wo)->execute([time(), ...$werte]);
        self::melden();
        return 'Widerruf der Datenschutzerklärung vermerkt.';
    }

    // ---- Austausch mit der Signatur ----------------------------------------------------------------------------------------------------

    /** Gültigkeitsdauer und Widerrufe aus der Signatur übernehmen (und behalten, auch wenn sie später entfernt wird); eigene Widerrufe melden. */
    public static function abgleichen(): void {
        $d = json_decode((string)@file_get_contents(Pad::$austausch . '/datenschutz-signatur.json'), true);
        if (is_array($d) && ($d['format'] ?? 0) === 1) {
            $m = $d['monate'] ?? 0;
            if (is_int($m) && $m >= 1 && $m <= self::MONATE_MAX && Speicher::wert('ds_monate') !== (string)$m) Speicher::setzen('ds_monate', (string)$m);
            $pdo = Speicher::pdo();
            $wo = "widerrufen = 0 AND unterschrieben <= CAST(? AS INTEGER) AND ((nummer_hash <> '' AND nummer_hash = ?) OR (person_hash <> '' AND person_hash = ? AND (nummer_hash = '' OR ? = '')))";
            $da = $pdo->prepare("SELECT 1 FROM datenschutz WHERE $wo LIMIT 1");       // erst lesen: Schreiben sperrt die Datenbank
            foreach (is_array($d['widerrufe'] ?? null) ? $d['widerrufe'] : [] as $w) {
                if (!is_array($w) || !is_int($w['zeit'] ?? null) || !is_string($w['nummer'] ?? null) || !is_string($w['person'] ?? null)) continue;
                $werte = [$w['zeit'], $w['nummer'], $w['person'], $w['nummer']];
                $da->execute($werte);
                if ($da->fetchColumn()) { $da->closeCursor(); $pdo->prepare("UPDATE datenschutz SET widerrufen = ? WHERE $wo")->execute([$w['zeit'], ...$werte]); }
            }
        }
        self::melden();
    }

    private static function melden(): void {
        if (!@is_dir(Pad::$austausch)) return;
        $w = Speicher::pdo()->query('SELECT DISTINCT nummer_hash AS nummer, person_hash AS person, widerrufen AS zeit FROM datenschutz WHERE widerrufen > 0 ORDER BY widerrufen DESC, nummer_hash LIMIT 2000')->fetchAll();
        $neu = (string)json_encode(['format' => 1, 'widerrufe' => array_map(static fn(array $z): array => ['zeit' => (int)$z['zeit']] + $z, $w)]);
        $datei = Pad::$austausch . '/datenschutz-fragebogen.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $neu) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }

    /** Nach dem Ablauf entfernen, mit derselben Löschfrist wie die Einwilligungen in der Signatur. */
    public static function aufraeumen(int $jetzt): void {
        if (($g = Aufbewahrung::grenze('datenschutz', $jetzt)) === null) return;
        $m = (int)Speicher::wert('ds_monate') ?: self::MONATE_MAX;
        $vor = static fn(int $t): int => (new \DateTimeImmutable('@' . $t))->modify("-$m months")->getTimestamp();
        // Je nach Monatslänge kommen beide Reihenfolgen auf andere Tage: Es gilt der frühere, damit nichts eher verschwindet als vor den zentralen Fristen
        Speicher::pdo()->prepare('DELETE FROM datenschutz WHERE unterschrieben < CAST(? AS INTEGER)')->execute([min($vor($g), $vor($jetzt) - ($jetzt - $g))]);
    }
}
