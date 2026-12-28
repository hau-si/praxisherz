<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Wer wegen einer Absage noch angerufen werden soll: je Ausfall und Patient eine Zeile. Mehrere arbeiten gleichzeitig daran: „Anrufen“ beansprucht die Zeile zuerst, jeder Knopf schickt ihre
 * Fassung mit, und wer zu spät kommt, erfährt, was die andere Person schon getan hat.
 */
final class Telefonliste {
    /** So lange (Sekunden) gehört eine Zeile der Person, die gerade anruft. */
    public const RUFT = 300;
    /** Nicht erreicht: So lange steht die Zeile unter „Später“; liegt der Termin in der nächsten Stunde, kürzer. */
    private const PAUSE = 900;
    private const PAUSE_KNAPP = 300;
    /** Zweimal „Nicht erreicht“ in dieser Zeit ist ein Klick. */
    private const DOPPELT = 60;
    public const NOTIZ_MAX = 200;
    public const BEREICHE = ['anrufen' => 'Anrufen', 'spaeter' => 'Später', 'alle' => 'Alle Absagen', 'ohne' => 'Ohne neuen Termin'];
    /** Wie lange „Alle Absagen“ zurückreicht (Tage) */
    private const ZURUECK = 7;

    // ---- Zeilen anlegen (in der Schreibsperre) --------------------------------------------------------------------------

    /** Diese Termine eines Patienten auf die Liste setzen; eine offene Zeile zum selben Ausfall gilt weiter. @param list<int> $termine @return int Nummer der Zeile */
    public static function setzen(int $ausfall, int $person, array $termine, string $grund, string $art = 'absage'): int {
        $j = json_encode($termine);
        $beginn = (int)Speicher::zeile('SELECT MIN(beginn) AS b FROM termine WHERE id IN (SELECT value FROM json_each(?))', [$j])['b'];
        $da = Speicher::zeile("SELECT id FROM telefonliste WHERE ausfall = ? AND person = ? AND stand = 'offen'", [$ausfall, $person]);
        if ($da) Speicher::tun('UPDATE telefonliste SET beginn = MIN(beginn, CAST(? AS INTEGER)), grund = ?, art = ?, fassung = fassung + 1 WHERE id = ?', [$beginn, $grund, $art, $da['id']]);
        else Speicher::tun('INSERT INTO telefonliste(ausfall, person, art, grund, beginn, zeit) VALUES(?, ?, ?, ?, CAST(? AS INTEGER), ?)', [$ausfall, $person, $art, $grund, $beginn, Zeit::jetzt()]);
        $id = $da ? (int)$da['id'] : (int)Speicher::pdo()->lastInsertId();
        Speicher::tun('UPDATE ausfall_termine SET zeile = ? WHERE termin IN (SELECT value FROM json_each(?))', [$id, $j]);
        return $id;
    }

    /** Zeile öffnen für jemanden, der schon eine Nachricht hat (er ruft zurück, oder es soll zur Sicherheit doch jemand anrufen). @return int Nummer der Zeile */
    public static function dazu(int $ausfall, int $person): int {
        return Speicher::schreiben(static function () use ($ausfall, $person): int {
            $ids = array_map('intval', array_column(Speicher::zeilen("SELECT x.termin FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN termine n ON n.id = x.neu WHERE x.ausfall = ? AND t.person = ? AND x.behalten = 0 AND (x.neu IS NULL OR n.stand = 'abgesagt') AND t.stand = 'abgesagt'", [$ausfall, $person]), 'termin'));
            if (!$ids) throw new \InvalidArgumentException('Dieser Patient hat schon einen neuen Termin.');
            $da = Speicher::zeile("SELECT id FROM telefonliste WHERE ausfall = ? AND person = ? AND stand = 'offen'", [$ausfall, $person]);
            return $da ? (int)$da['id'] : self::setzen($ausfall, $person, $ids, 'von Hand auf die Liste gesetzt');
        });
    }

    /** Der Termin ist verlegt, und der Patient muss die neue Zeit noch erfahren (in der Schreibsperre; Ausfall::sagen). @return int Nummer der Zeile */
    public static function sagen(int $ausfall, int $person, int $alt, int $neu, int $beginn, string $grund): int {
        Speicher::tun("INSERT INTO telefonliste(ausfall, person, art, grund, beginn, zeit, sagen) VALUES(?, ?, 'absage', ?, CAST(? AS INTEGER), ?, 1)", [$ausfall, $person, $grund, $beginn, Zeit::jetzt()]);
        $id = (int)Speicher::pdo()->lastInsertId();
        Speicher::tun('UPDATE ausfall_termine SET zeile = ?, neu = ? WHERE termin = ?', [$id, $neu, $alt]);
        return $id;
    }

    /** Offene Zeile „Neue Zeit sagen“ zu diesem Termin, 0 = keine */
    public static function sagtNoch(int $neu): int { return (int)(Speicher::zeile("SELECT l.id FROM telefonliste l JOIN ausfall_termine x ON x.zeile = l.id WHERE x.neu = ? AND l.sagen = 1 AND l.stand = 'offen'", [$neu])['id'] ?? 0); }

    /** Der verlegte Termin wurde abgesagt ($weg) oder zurückgeholt: Seine neue Zeit muss niemand mehr sagen, oder doch wieder (in der Schreibsperre von Termine). */
    public static function sagenEndet(int $neu, bool $weg): void {
        Speicher::tun("UPDATE telefonliste SET stand = ?, ruft_login = '', ruft_name = '', ruft_seit = 0, fassung = fassung + 1 WHERE sagen = 1 AND wer = '' AND stand = ? AND id IN (SELECT zeile FROM ausfall_termine WHERE neu = ?)", [...($weg ? ['abgeschlossen', 'offen'] : ['offen', 'abgeschlossen']), $neu]);
    }

    // ---- Lesen ----------------------------------------------------------------------------------------------------------

    /** @return array{offen:int, heute:int, fertig:int, alle:int, sagen:int} $ausfall = nur dieser. heute = offen und der Termin war oder ist heute, sagen = offen, und es geht um eine neue Zeit */
    public static function zahlen(int $ausfall = 0): array {
        $z = Speicher::zeile("SELECT COALESCE(SUM(l.stand = 'offen'), 0) AS offen, COALESCE(SUM(l.stand = 'offen' AND l.sagen = 1), 0) AS sagen, COALESCE(SUM(l.stand = 'offen' AND l.beginn < CAST(? AS INTEGER)), 0) AS heute, COUNT(*) AS alle FROM telefonliste l WHERE (CAST(? AS INTEGER) = 0 OR l.ausfall = ?) AND (l.stand = 'offen' OR l.beginn > CAST(? AS INTEGER))",
            [(int)Zeit::punkt(Zeit::heute(), 1440), $ausfall, $ausfall, (int)Zeit::punkt(Zeit::plus(Zeit::heute(), -self::ZURUECK), 0)]);
        return ['offen' => (int)$z['offen'], 'heute' => (int)$z['heute'], 'fertig' => (int)$z['alle'] - (int)$z['offen'], 'alle' => (int)$z['alle'], 'sagen' => (int)$z['sagen']];
    }

    /** Wann darf diese offene Zeile wieder unter „Anrufen“ stehen? 0 = sofort. @param array<string,mixed> $z Zeile aus telefonliste */
    private static function wieder(array $z): int {
        if (!(int)$z['versuche']) return 0;
        $knapp = (int)$z['beginn'] - Zeit::jetzt() < 3600 && (int)$z['beginn'] > Zeit::jetzt();
        $wann = (int)$z['versuch_zeit'] + ($knapp ? self::PAUSE_KNAPP : self::PAUSE);
        return $wann > Zeit::jetzt() ? $wann : 0;
    }

    private static function ruft(array $z): bool { return (string)$z['ruft_login'] !== '' && (int)$z['ruft_seit'] > Zeit::jetzt() - self::RUFT; }

    /**
     * Kurze Zeilen ohne Patient, der Reihe nach: offene und fertige aus der Telefonliste, dazu wer eine Nachricht bekam (id 0).
     * @return list<array{id:int, ausfall:int, person:int, stand:string, spaeter:int, neu:bool, beginn:int, termine:list<int>, z:?array<string,mixed>}>
     */
    private static function gruppen(): array {
        $o = [];
        foreach (Speicher::zeilen("SELECT x.termin, x.ausfall, x.neu, x.behalten, x.zeile, t.person, t.beginn, t.stand AS termin_stand, n.stand AS neu_stand, COALESCE(l.stand, '') = 'offen' AS offen FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN termine n ON n.id = x.neu LEFT JOIN telefonliste l ON l.id = x.zeile
            WHERE t.person IS NOT NULL AND (x.behalten = 0 OR l.id IS NOT NULL) AND (t.beginn > CAST(? AS INTEGER) OR l.stand = 'offen') ORDER BY t.beginn, t.id", [(int)Zeit::punkt(Zeit::plus(Zeit::heute(), -self::ZURUECK), 0)]) as $x) {
            $s = $x['ausfall'] . '.' . $x['person'];
            $g = $o[$s] ?? ['id' => 0, 'ausfall' => (int)$x['ausfall'], 'person' => (int)$x['person'], 'stand' => 'nachricht', 'spaeter' => 0, 'neu' => true, 'beginn' => (int)$x['beginn'], 'termine' => [], 'offene' => [], 'offen' => 0, 'z' => null];
            $g['termine'][] = (int)$x['termin'];
            if (!(int)$x['behalten'] && ($x['neu'] === null || $x['neu_stand'] === 'abgesagt')) { $g['neu'] = false; $g['offene'][(int)$x['zeile']][(int)$x['termin']] = (int)$x['beginn']; }
            // Nach „Länger weg“ kann derselbe Patient zwei Zeilen haben: Die offene gilt, sonst die letzte
            if ([(int)$x['offen'], (int)$x['zeile']] > [$g['offen'], $g['id']]) [$g['offen'], $g['id']] = [(int)$x['offen'], (int)$x['zeile']];
            $o[$s] = $g;
        }
        $zeilen = array_column(Speicher::zeilen('SELECT * FROM telefonliste'), null, 'id');
        foreach ($o as &$g) if ($g['id'] && ($z = $zeilen[$g['id']] ?? null)) { $g['z'] = $z; $g['stand'] = (string)$z['stand']; $g['spaeter'] = $g['stand'] === 'offen' && !self::ruft($z) ? self::wieder($z) : 0; }
        elseif ($g['neu']) $g['stand'] = 'termin';
        unset($g);
        // Am Telefon geht es nur um die Termine, für die es noch keinen neuen gibt und die nicht schon in einer anderen Zeile abgehakt sind
        $o = array_map(static function (array $g): array { if ($g['stand'] === 'offen' && ($t = ($g['offene'][$g['id']] ?? []) + ($g['offene'][0] ?? []))) { asort($t); $g['termine'] = array_keys($t); $g['beginn'] = min($t); } unset($g['offene'], $g['offen']); return $g; }, array_values($o));
        usort($o, static fn(array $a, array $b): int => $a['beginn'] <=> $b['beginn'] ?: $a['termine'][0] <=> $b['termine'][0]);
        return $o;
    }

    private static function gehoert(array $g, string $bereich): bool {
        return match ($bereich) { 'anrufen' => $g['stand'] === 'offen' && !$g['spaeter'], 'spaeter' => $g['stand'] === 'offen' && $g['spaeter'] > 0, 'ohne' => !$g['neu'] && !in_array($g['stand'], ['kommt', 'termin'], true), default => true };
    }

    /** Zahl je Bereich für die Blasen. @return array<string,int> */
    public static function bereiche(): array {
        $o = array_fill_keys(array_keys(self::BEREICHE), 0);
        foreach (self::gruppen() as $g) foreach ($o as $b => $_) if (self::gehoert($g, $b)) $o[$b]++;
        return $o;
    }

    /**
     * Zeilen eines Bereichs mit allem, was angezeigt wird, frühester Termin zuerst, gleiche Nummer hintereinander. $auch = diese Zeile zeigen, auch wenn sie gerade woanders steht.
     * @return list<array<string,mixed>> dazu termine = Termine::eins(), t = der früheste, nummern(), auch = andere Patienten mit dieser Nummer, notiz = lesbar
     */
    public static function zeilen(\PraxisherzModul $k, string $bereich, string $suche = '', int $auch = 0): array {
        $o = [];
        foreach (self::gruppen() as $g) {
            if ($suche === '' && !self::gehoert($g, $bereich) && (!$auch || $g['id'] !== $auch)) continue;
            $termine = array_values(array_filter(array_map(static fn(int $t): ?array => Termine::eins($k, $t), $g['termine'])));
            if (!$termine || ($suche !== '' && !self::passt($termine[0]['name'] . ' ' . $termine[0]['patient']['geburtsdatum'], $suche))) continue;
            $z = $g['z'];
            foreach ($termine as &$t) $t['bekannt'] = array_intersect_key($s = Klaerung::gesagt($t), isset($s['link_tag']) ? ['tag' => 1, 'uhr' => 1] : []);      // am Telefon zählt die Zeit, die der Patient kennt
            unset($t);
            $o[] = ['termine' => $termine, 't' => $termine[0], 'nummern' => self::nummern($termine[0]), 'auch' => [], 'grund' => (string)($z['grund'] ?? ''), 'art' => (string)($z['art'] ?? 'absage'), 'versuche' => (int)($z['versuche'] ?? 0), 'versuch_zeit' => (int)($z['versuch_zeit'] ?? 0),
                'ruft' => $z && self::ruft($z) ? (string)$z['ruft_name'] : '', 'ruft_login' => $z && self::ruft($z) ? (string)$z['ruft_login'] : '', 'ruft_seit' => (int)($z['ruft_seit'] ?? 0), 'notiz' => (string)($z['notiz'] ?? '') !== '' ? (string)$k->entschluesseln((string)$z['notiz'], 'termin') : '', 'wer' => (string)($z['wer'] ?? ''), 'fassung' => (int)($z['fassung'] ?? 0),
                'neue' => array_values(array_filter(array_map(static fn(array $x): ?array => Termine::eins($k, (int)$x['neu']), Speicher::zeilen('SELECT neu FROM ausfall_termine WHERE neu IS NOT NULL AND termin IN (SELECT value FROM json_each(?))', [json_encode($g['termine'])])), static fn(?array $n): bool => $n !== null && $n['stand'] !== 'abgesagt')),
                'nachricht' => $termine[0]['sms'], 'sagen' => (int)($z['sagen'] ?? 0) === 1] + $g;
        }
        // Wer unter derselben Nummer zu erreichen ist, steht gleich darunter: ein Anruf für beide
        $je = [];
        foreach ($o as $i => $z) if ($z['nummern']['liste']) $je[self::ziffern($z['nummern']['liste'][0]['nummer'])][] = $i;
        $fertig = []; $aus = [];
        foreach ($o as $i => $z) {
            if (isset($fertig[$i])) continue;
            $gleich = $z['nummern']['liste'] ? $je[self::ziffern($z['nummern']['liste'][0]['nummer'])] : [$i];
            foreach ($gleich as $j) { $fertig[$j] = true; $o[$j]['auch'] = array_values(array_map(static fn(int $x): array => ['name' => $o[$x]['t']['name'], 'selbst' => $o[$x]['t']['name'] === $o[$j]['t']['name'] && $o[$x]['t']['patient']['geburtsdatum'] === $o[$j]['t']['patient']['geburtsdatum'], 'uhr' => $o[$x]['t']['uhr'], 'tag' => $o[$x]['t']['tag']], array_diff($gleich, [$j]))); $aus[] = $o[$j]; }
        }
        return $aus;
    }

    private static function ziffern(string $n): string { return (string)preg_replace('/^\+49/', '0', (string)preg_replace('/[^0-9+]/', '', $n)); }
    private static function passt(string $in, string $suche): bool { foreach (preg_split('/\s+/u', trim($suche)) ?: [] as $w) if (mb_stripos($in, $w) === false) return false; return true; }

    /**
     * Unter welchen Nummern ist der Patient zu erreichen? Zuerst die am Termin, dann die aus dem Verzeichnis. Hat er sie online selbst getippt, steht nur diese da: Wer das ist, steht nicht fest.
     * @param array<string,mixed> $t Termine::eins() @return array{liste:list<array{nummer:string, wem:string}>, ungeprueft:bool}
     */
    public static function nummern(array $t): array {
        if (Absage::selbst($t)) return ['liste' => [['nummer' => $t['handy'], 'wem' => '']], 'ungeprueft' => true];
        $e = Kontakt::eintrag($t['patient']);
        $o = [];
        foreach ([$t['rueckruf'], $t['handy'], (string)($e['handy'] ?? ''), ...array_map('strval', (array)($e['telefone'] ?? []))] as $n) {
            if (($n = trim($n)) === '' || isset($o[$s = self::ziffern($n)])) continue;
            $o[$s] = ['nummer' => $n, 'wem' => implode(', ', array_map(static fn(array $f): string => (string)($f['wem'] ?? ''), \PraxisherzPatienten::fremd($e, $n)))];
        }
        // Am Telefonmenü vom Festnetz gebucht: Auch diese Nummer kennt erst, wer sie im Verzeichnis findet
        return ['liste' => array_slice(array_values($o), 0, 6), 'ungeprueft' => $t['menue'] && $t['handy'] === '' && $t['rueckruf'] !== '' && !\PraxisherzPatienten::seine($e, $t['rueckruf'])];
    }

    /** Freie Zeiten zum Antippen, je Terminart einmal gerechnet. Bei einer einzeln abgesagten Zeit nicht wieder dieselbe. $ab = erst ab diesem Tag. @return list<array<string,mixed>> Zeilen aus Frei::naechste() */
    public static function zeiten(array $z, array $paket, int $anzahl = 3, string $ab = ''): array {
        static $gemerkt = [];
        $art = $z['t']['terminart']; $s = $art . '|' . $anzahl . '|' . $ab . '|' . Zeit::jetzt();
        $gemerkt[$s] ??= Frei::naechste($art, $paket, $anzahl + 1, $ab);
        return array_slice(array_values(array_filter($gemerkt[$s], static fn(array $p): bool => $p['beginn'] !== $z['t']['beginn'])), 0, $anzahl);
    }

    /** Für offene Seiten (alle 5 Sekunden): je Zeile Stand, Satz und ob jemand anders anruft. Ohne Patient, ohne Telefonnummer. @return array<string, array{stand:string, satz:string, fremd:bool, ich:bool, fassung:int}> */
    public static function stand(string $login): array {
        $o = [];
        foreach (self::gruppen() as $g) if ($z = $g['z']) $o[(string)$g['id']] = ['stand' => $g['stand'], 'satz' => self::satz($z, $g['beginn'], $g['spaeter'], $login), 'fremd' => self::ruft($z) && $z['ruft_login'] !== $login, 'ich' => self::ruft($z) && $z['ruft_login'] === $login, 'fassung' => (int)$z['fassung']];
        return $o;
    }

    /** Was in einer offenen Zeile unter dem Namen steht: wer sonst gerade anruft, warum keine Nachricht ging, bisherige Versuche. @param array<string,mixed> $z Zeile aus telefonliste, $beginn = frühester offener Termin */
    public static function satz(array $z, int $beginn, int $spaeter, string $login): string {
        return implode(' · ', array_filter([self::ruft($z) && $z['ruft_login'] !== $login ? $z['ruft_name'] . ' ruft gerade an (seit ' . Zeit::uhrVon((int)$z['ruft_seit']) . ')' : '',
            $beginn <= Zeit::jetzt() ? 'Termin war um ' . Zeit::uhrVon($beginn) : '', (string)$z['grund'], self::versuche($z), $spaeter ? 'wieder ab ' . Zeit::uhrVon($spaeter) : '']));
    }

    /** „2 × nicht erreicht, zuletzt 08:47“, '' = noch nicht versucht */
    public static function versuche(array $z): string { return (int)$z['versuche'] ? $z['versuche'] . ' × nicht erreicht, zuletzt ' . (Zeit::tagVon((int)$z['versuch_zeit']) === Zeit::heute() ? '' : Zeit::kurz(Zeit::tagVon((int)$z['versuch_zeit'])) . ', ') . Zeit::uhrVon((int)$z['versuch_zeit']) : ''; }

    // ---- Schritte -------------------------------------------------------------------------------------------------------

    /**
     * „Anrufen“: Diese Zeile gehört jetzt dieser Person, ihre anderen sind wieder frei. Erst danach wird gewählt. $trotzdem = auch, wenn jemand anders gerade anruft.
     * @return array{gut:bool, text:string, fassung:int} text = wer gerade anruft oder was schon geschah
     */
    public static function rufen(int $id, string $login, string $name, bool $trotzdem = false): array {
        return Speicher::schreiben(static function () use ($id, $login, $name, $trotzdem): array {
            $jetzt = Zeit::jetzt();
            $gut = Speicher::tun("UPDATE telefonliste SET ruft_login = ?, ruft_name = ?, ruft_seit = CAST(? AS INTEGER), fassung = fassung + 1 WHERE id = ? AND stand = 'offen' AND (ruft_login IN ('', ?) OR ruft_seit <= CAST(? AS INTEGER) OR CAST(? AS INTEGER) = 1)", [$login, mb_substr($name, 0, 80), $jetzt, $id, $login, $jetzt - self::RUFT, (int)$trotzdem]) > 0;
            if ($gut) Speicher::tun("UPDATE telefonliste SET ruft_login = '', ruft_name = '', ruft_seit = 0, fassung = fassung + 1 WHERE ruft_login = ? AND id <> ? AND stand = 'offen'", [$login, $id]);
            $z = Speicher::zeile('SELECT * FROM telefonliste WHERE id = ?', [$id]);
            return ['gut' => $gut, 'text' => $gut ? '' : ($z && $z['stand'] === 'offen' ? $z['ruft_name'] . ' ruft gerade an (seit ' . Zeit::uhrVon((int)$z['ruft_seit']) . ').' : self::schon($z)), 'fassung' => (int)($z['fassung'] ?? 0)];
        });
    }

    /** Was hat jemand anders hier schon getan? Ohne Patient. */
    private static function schon(?array $z): string {
        if (!$z) return 'Diese Zeile gibt es nicht mehr.';
        $wer = (string)$z['wer'] !== '' ? (string)$z['wer'] : 'Jemand';
        $n = Speicher::zeile("SELECT t.beginn FROM ausfall_termine x JOIN termine t ON t.id = x.neu WHERE x.zeile = ? AND t.stand <> 'abgesagt' ORDER BY t.beginn LIMIT 1", [$z['id']]);
        return match ($z['stand']) {
            'termin' => ((string)$z['wer'] !== '' ? $wer . ' hat hier schon einen Termin vergeben' : 'Der Patient hat schon einen neuen Termin') . ($n ? ': ' . Anliegen::wann((int)$n['beginn']) : '') . '.',
            'erreicht' => $wer . ' hat den Patienten schon erreicht.', 'kommt' => $wer . ' hat eingetragen: Der Patient kommt.', 'kommt_nicht' => $wer . ' hat eingetragen: Der Patient kommt nicht.',
            'abgeschlossen' => 'Diese Zeile ist schon abgeschlossen.', default => $wer . ' hat hier gerade etwas geändert. Bitte noch einmal ansehen.',
        };
    }

    /** Offene Zeile in genau der gezeigten Fassung (in der Schreibsperre). Nur wer anruft, ändert daran nichts. @return array<string,mixed> */
    private static function offen(int $id, int $fassung, string $login): array {
        $z = Speicher::zeile('SELECT * FROM telefonliste WHERE id = ?', [$id]);
        if (!$z || $z['stand'] !== 'offen') throw new \InvalidArgumentException(self::schon($z));
        // Dieselbe Person darf weitermachen, auch wenn „Anrufen“ die Fassung schon erhöht hat
        if ((int)$z['fassung'] !== $fassung && $z['ruft_login'] !== $login) throw new \InvalidArgumentException(self::ruft($z) ? $z['ruft_name'] . ' ruft gerade an (seit ' . Zeit::uhrVon((int)$z['ruft_seit']) . ').' : self::schon(['stand' => '?'] + $z));
        return $z;
    }

    private static function fertig(int $id, string $stand, string $wer): void {
        Speicher::tun("UPDATE telefonliste SET stand = ?, wer = ?, zeit = ?, ruft_login = '', ruft_name = '', ruft_seit = 0, fassung = fassung + 1 WHERE id = ?", [$stand, mb_substr($wer, 0, 120), Zeit::jetzt(), $id]);
    }

    /** Notiz mitspeichern, wenn das Formular sie schickt; verschlüsselt. */
    public static function notiz(\PraxisherzModul $k, int $id, mixed $text): void {
        if (!is_string($text)) return;
        $text = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $text)), 0, self::NOTIZ_MAX);
        Speicher::tun('UPDATE telefonliste SET notiz = ? WHERE id = ?', [$text === '' ? '' : $k->verschluesseln($text, 'termin'), $id]);
    }

    /** „Erreicht, kein neuer Termin“, „Kommt nicht“ und „Abschließen“: Eine noch wartende Nachricht geht dann nicht mehr hinaus. $stand = erreicht | kommt_nicht | abgeschlossen */
    public static function abhaken(\PraxisherzModul $k, int $id, int $fassung, string $stand, mixed $notiz, string $login, string $wer): void {
        if (!in_array($stand, ['erreicht', 'kommt_nicht', 'abgeschlossen'], true)) throw new \InvalidArgumentException('Unbekannte Aktion.');
        Speicher::schreiben(static function () use ($k, $id, $fassung, $stand, $notiz, $login, $wer): void {
            if ((int)self::offen($id, $fassung, $login)['sagen'] && $stand === 'kommt_nicht') throw new \InvalidArgumentException('Bitte den Termin im Kalender absagen.');
            self::notiz($k, $id, $notiz);
            self::fertig($id, $stand, $wer);
            Absage::anhalten($k);
        });
    }

    public static function nichtErreicht(\PraxisherzModul $k, int $id, int $fassung, mixed $notiz, string $login): void {
        Speicher::schreiben(static function () use ($k, $id, $fassung, $notiz, $login): void {
            $z = Speicher::zeile('SELECT * FROM telefonliste WHERE id = ?', [$id]);
            if ($z && $z['stand'] === 'offen' && (int)$z['versuche'] && (int)$z['versuch_zeit'] > Zeit::jetzt() - self::DOPPELT) return;
            self::offen($id, $fassung, $login);
            self::notiz($k, $id, $notiz);
            Speicher::tun("UPDATE telefonliste SET versuche = versuche + 1, versuch_zeit = CAST(? AS INTEGER), ruft_login = '', ruft_name = '', ruft_seit = 0, fassung = fassung + 1 WHERE id = ?", [Zeit::jetzt(), $id]);
        });
    }

    /**
     * Neuer Termin mit einem Klick: gleiche Terminart, gleicher Patient, gleicher Anlass und alle Angaben. Sein Anliegen im Telefon zieht mit um. Wirft Belegt, wenn die Zeit gerade weg ist.
     * @return array{id:int, neu:bool, hinweise:list<string>} wie Termine::vergeben()
     */
    public static function vergeben(\PraxisherzModul $k, int $id, int $fassung, int $beginn, int $bei, string $kennung, mixed $notiz, string $login, string $wer): array {
        return Speicher::schreiben(static function () use ($k, $id, $fassung, $beginn, $bei, $kennung, $notiz, $login, $wer): array {
            if (preg_match('/^[0-9a-f]{32}$/D', $kennung) && ($da = Speicher::zeile("SELECT t.id FROM termine t JOIN ausfall_termine x ON x.neu = t.id WHERE t.kennung = ? AND x.zeile = ? AND t.stand <> 'abgesagt'", [$kennung, $id]))) return ['id' => (int)$da['id'], 'neu' => false, 'hinweise' => []];
            if ((int)self::offen($id, $fassung, $login)['sagen']) throw new \InvalidArgumentException('Der Termin ist schon verlegt. Bitte „Andere Zeit“ nehmen.');
            $alt = Speicher::zeile("SELECT x.termin FROM ausfall_termine x JOIN termine t ON t.id = x.termin LEFT JOIN termine n ON n.id = x.neu WHERE x.zeile = ? AND x.behalten = 0 AND (x.neu IS NULL OR n.stand = 'abgesagt') AND t.stand = 'abgesagt' ORDER BY t.beginn, t.id LIMIT 1", [$id]);
            $t = $alt ? Termine::eins($k, (int)$alt['termin']) : null;
            if (!$t) throw new \InvalidArgumentException('Hier ist kein Termin mehr offen.');
            // Selbst getippt und nicht hinterlegt: Die Nummer kommt nicht als „vom Team geprüft“ an den neuen Termin
            $e = Termine::vergeben($k, ['terminart' => $t['terminart'], 'beginn' => $beginn, 'bei' => $bei ? (string)$bei : '', 'kennung' => $kennung, 'patient' => $t['patient'], 'handy' => Absage::selbst($t) ? '' : $t['handy'], 'rueckruf' => $t['rueckruf'], 'anliegen' => array_map(static fn(array $a): string => (string)$a['id'], $t['anliegen']),
                'anlass' => $t['anlass'], 'beratung' => $t['beratung'] ? '1' : '', 'rezept' => $t['rezept'] ? '1' : '', 'au_fragen' => $t['au_fragen'] || $t['au'], 'notiz' => $t['notiz'], 'schon' => '1'], $wer);
            // Immer dieser Termin, auch wenn derselbe Patient noch einen anderen aus einem früheren Ausfall offen hat
            foreach (Speicher::zeilen('SELECT termin FROM ausfall_termine WHERE neu = ? AND termin <> ?', [$e['id'], $t['id']]) as $x) { Mehrere::umziehen($e['id'], (int)$x['termin']); Mehrere::umziehen($t['id'], $e['id']); }
            Speicher::tun('UPDATE ausfall_termine SET neu = NULL WHERE neu = ? AND termin <> ?', [$e['id'], $t['id']]);
            Speicher::tun('UPDATE ausfall_termine SET neu = ? WHERE termin = ?', [$e['id'], $t['id']]);
            Speicher::tun("UPDATE termine SET link_hash = NULL, link_kennung = '' WHERE id = ?", [$t['id']]);
            Speicher::tun('UPDATE vorgaenge SET termin = ? WHERE termin = ?', [$e['id'], $t['id']]);
            self::notiz($k, $id, $notiz);
            if (Speicher::zahl("SELECT COUNT(*) FROM ausfall_termine x LEFT JOIN termine n ON n.id = x.neu WHERE x.zeile = ? AND x.behalten = 0 AND (x.neu IS NULL OR n.stand = 'abgesagt')", [$id])) Speicher::tun("UPDATE telefonliste SET stand = 'offen', fassung = fassung + 1 WHERE id = ?", [$id]);
            else self::fertig($id, 'termin', $wer);
            Absage::anhalten($k);
            return $e;
        });
    }

    /** „Rückgängig“ nach dem Vergeben: der neue Termin geht, die Zeile steht wieder da. */
    public static function vergebenZurueck(\PraxisherzModul $k, int $id, int $termin, string $wer): void {
        Speicher::schreiben(static function () use ($k, $id, $termin, $wer): void {
            $alt = (int)(Speicher::zeile('SELECT termin FROM ausfall_termine WHERE neu = ? AND zeile = ?', [$termin, $id])['termin'] ?? 0);
            if (!$alt) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
            Speicher::tun('UPDATE vorgaenge SET termin = ? WHERE termin = ?', [$alt, $termin]);
            Termine::absagen($k, $termin, $wer, null, 'zurückgenommen');
            Speicher::tun('UPDATE ausfall_termine SET neu = NULL WHERE termin = ?', [$alt]);
            self::wiederOffen($id);
        });
    }

    /** Zeile wieder öffnen („Rückgängig“ nach dem Abhaken) */
    public static function wiederOffen(int $id): void {
        $z = Speicher::zeile('SELECT ausfall, person, stand FROM telefonliste WHERE id = ?', [$id]);
        if (!$z) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
        if ($z['stand'] !== 'offen' && Speicher::zahl("SELECT COUNT(*) FROM telefonliste WHERE ausfall = ? AND person = ? AND stand = 'offen'", [$z['ausfall'], $z['person']])) return;
        Speicher::tun("UPDATE telefonliste SET stand = 'offen', wer = '', ruft_login = '', ruft_name = '', ruft_seit = 0, fassung = fassung + 1 WHERE id = ?", [$id]);
    }

    /** „Kommt“ und „Doch behalten“: Der Termin steht wieder, auch in der Zeit eines Ausfalls. Wirft Belegt, wenn die Zeit inzwischen vergeben ist. */
    public static function kommt(\PraxisherzModul $k, int $id, int $fassung, mixed $notiz, string $login, string $wer): void {
        Speicher::schreiben(static function () use ($k, $id, $fassung, $notiz, $login, $wer): void {
            if ((int)self::offen($id, $fassung, $login)['sagen']) throw new \InvalidArgumentException('Der Termin ist schon verlegt.');
            $ids = array_map('intval', array_column(Speicher::zeilen("SELECT x.termin FROM ausfall_termine x JOIN termine t ON t.id = x.termin WHERE x.zeile = ? AND x.behalten = 0 AND x.neu IS NULL AND t.stand = 'abgesagt' AND t.beginn > CAST(? AS INTEGER)", [$id, Zeit::jetzt()]), 'termin'));
            if (!$ids) throw new \InvalidArgumentException('Der Termin ist schon vorbei. Bitte eine neue Zeit wählen.');
            foreach ($ids as $t) try { Termine::zurueckholen($k, $t, $wer, false, false); } catch (Belegt) { throw new Belegt('Die alte Zeit ist inzwischen vergeben. Bitte eine neue wählen.', false); }
            self::notiz($k, $id, $notiz);
            self::fertig($id, 'kommt', $wer);
            Absage::anhalten($k);
        });
    }
}
