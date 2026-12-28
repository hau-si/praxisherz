<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Stand der vier Lieferungen aus der T2med-Sicherung (Kasten „Lesen“, T2medLesen): wartet, liest, zuletzt gelesen, nicht geklappt, nicht verbunden, Zustimmung fehlt.
 * Drei Quellen, alle ohne Patientendaten: der Schalter (SicherungsWeg), was der Agent über sich meldet (T2medDatensicherung::bericht) und die letzte Antwort. Die steht beim Patientenverzeichnis hier in
 * der Basis, bei den drei Lieferungen des Moduls Auswertung in dessen Datei t2med-stand.json (Ordner der Verbindung „arbeitsplatz“, docs/MODUL-SCHNITTSTELLE.md, „Stand der Lieferungen“).
 * Geschrieben wird hier nie etwas.
 */
final class T2medLieferstand {
    public const DATEI = 't2med-stand.json';
    /** Name auf den Karten und in den Sätzen */
    public const NAMEN = ['auswertung' => 'Zahlen für die Auswertung', 'verzeichnis' => 'Patientenverzeichnis', 'hinweise' => 'Hinweise je Patient', 'rechnungen' => 'Bezahlte Rechnungen'];
    /** So heißen sie beim Modul und beim Agent */
    private const LIEFERUNG = ['auswertung' => 'summen', 'verzeichnis' => 'verzeichnis', 'hinweise' => 'hinweise', 'rechnungen' => 'rechnungen'];
    /** Nach so vielen Sekunden ohne Antwort sagt es die Karte. */
    public const STUMM = 600;
    /** Länger liest der Agent nie an einer Sicherung (sDauerMax 15 Minuten, dazu das Senden). */
    private const LESEN = 1200;
    /** Rund um die Sicherungszeiten von T2med liest der Agent nicht (sSperreVor, sSperreNach; Test) */
    public const VOR = 20 * 60;
    public const NACH = 45 * 60;
    /** So lange hält die Sicherung von T2med höchstens den Knopf gesperrt; danach hängt sie wohl, oder die Uhrzeiten stimmen nicht. */
    public const LANGE = 3 * 3600;
    private const DAUER = 'Das dauert meist ein bis drei Minuten.';
    private const HIER = '/verwaltung/t2med?reiter=auswertung';

    /** Grund → [was los ist, nächster Schritt, Link]; {was} = Name der Lieferung. Je Grund genau ein Schritt. */
    private const GRUND = [
        'zustimmung' => ['Am T2med-Server fehlt noch die Zustimmung.', 'Dort als Administrator zustimmen. So geht es: Zuordnung', self::HIER . '#zuordnung'],
        'verboten' => ['Die Zuordnungsdatei am T2med-Server erlaubt „{was}“ nicht.', 'Unter „Zuordnung“ eine Fassung laden, die es erlaubt, und am T2med-Server zustimmen', self::HIER . '#zuordnung'],
        'ordner' => ['Die Angaben zur Datensicherung am T2med-Server passen nicht.', 'Ordner und Uhrzeiten der Datensicherung prüfen', self::HIER . '#datensicherung'],
        'programm' => ['Das Leseprogramm am T2med-Server fehlt oder passt nicht mehr.', 'Leseprogramm suchen lassen und speichern', self::HIER . '#datensicherung'],
        'keine' => ['Im eingetragenen Ordner liegt keine Datensicherung von T2med.', 'Ordner der Datensicherung prüfen', self::HIER . '#datensicherung'],
        'alt' => ['Die neueste Datensicherung von T2med ist älter als 7 Tage.', 'Prüfen, ob T2med nachts noch sichert.', ''],
        'beschaedigt' => ['Die Datensicherung von T2med ist unvollständig oder nicht lesbar.', 'Die nächste Sicherung abwarten. Praxisherz versucht es dann von selbst.', ''],
        'werkzeug' => ['Am T2med-Server ist noch nicht alles eingerichtet.', 'Angaben zur Datensicherung prüfen', self::HIER . '#datensicherung'],
        'erneut' => ['Beim letzten Mal war am T2med-Server noch nicht alles eingerichtet. Inzwischen ist es das.', '', '#lesen'],
        'aufbau' => ['T2med hat den Aufbau geändert, meist durch ein Update.', 'Neue Fassung der Zuordnung laden', self::HIER . '#zuordnung'],
        'werte' => ['Zu viele Angaben in der Sicherung sind der Zuordnung unbekannt.', 'Neue Fassung der Zuordnung laden', self::HIER . '#zuordnung'],
        'grenze' => ['Das Lesen hat zu lange gedauert oder zu viel Speicher gebraucht.', 'Am besten abends noch einmal lesen.', ''],
        'format' => ['Die Lieferung war unvollständig oder nicht lesbar. Meist ist der Agent am T2med-Server älter als Praxisherz.', 'Agent am T2med-Server aktualisieren, meist mit einem Klick am Symbol neben der Uhr', self::HIER . '#agent-neu'],
        'agent' => ['Der Agent am T2med-Server ist zu alt, um Patienten auszulassen.', 'Agent am T2med-Server aktualisieren, meist mit einem Klick am Symbol neben der Uhr', self::HIER . '#agent-neu'],
        'regeln' => ['Für Ihre Fachrichtung oder Ihr Bundesland gibt es noch keine Regeln.', 'Fachrichtung und Bundesland in der Auswertung prüfen', 'modul:/einstellungen#paket'],
        'wenig' => ['In der neuen Sicherung stehen deutlich weniger Patienten als bisher. Es gilt weiter der bisherige Stand.', 'In der Auswertung ansehen und entscheiden', 'modul:/patienten'],
    ];

    /** @param string $modul Webpfad des Moduls Auswertung, '' = nicht installiert @param string $neu neueste Version des Agents, '' = unbekannt */
    public function __construct(private Database $db, private string $modul, private ?int $jetzt = null, private string $neu = '') {}

    private function zeit(): int { return $this->jetzt ?? time(); }

    // ---- Was zuletzt ankam
    private static function eintrag(mixed $x): ?array {
        if (!is_array($x) || !is_int($x['zeit'] ?? null) || $x['zeit'] < 1) return null;
        $t = static fn(string $n, string $muster): string => is_string($x[$n] ?? null) && preg_match($muster, $x[$n]) === 1 ? $x[$n] : '';
        return ['zeit' => $x['zeit'], 'marke' => $t('marke', '/^[0-9a-f]{8}$/D'), 'grund' => $t('grund', '/^[a-z]{1,20}$/D'), 'stand' => $t('stand', '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D'), 'zahl' => max(0, is_int($x['zahl'] ?? null) ? $x['zahl'] : 0), 'offen' => ($x['offen'] ?? null) === true];
    }

    /** @return array{zuletzt:?array, fehler:?array, lauf:?array} */
    public function antwort(string $art): array {
        if ($art === 'verzeichnis') {
            $w = fn(string $n): ?array => is_array($x = json_decode((string)$this->db->setting(VerzeichnisAbgleich::KEY . $n), true)) ? $x : null;
            $l = $w('lauf'); $z = $w('letzte'); $offen = ($l['phase'] ?? '') === 'offen'; $f = $w('fehler');
            if (($f['grund'] ?? '') === 'wahl') $f = null;          // die Auswahl änderte sich mitten im Lesen: Der Agent liest schon noch einmal
            $x = ['zuletzt' => $offen ? ['offen' => true] + $l : ($z === null ? null : ['zahl' => (int)($z['zahlen']['zeilen'] ?? 0)] + $z), 'fehler' => $f, 'lauf' => $offen ? null : $l];
        } else {
            $d = Bereiche::ordner(SicherungsWeg::MODUL) . '/' . self::DATEI;
            $x = @is_file($d) && !is_link($d) && (int)@filesize($d) < 5000 ? json_decode((string)@file_get_contents($d), true) : null;
            $x = is_array($x) && ($x['format'] ?? 0) === 1 && is_array($x[self::LIEFERUNG[$art]] ?? null) ? $x[self::LIEFERUNG[$art]] : [];
        }
        return ['zuletzt' => self::eintrag($x['zuletzt'] ?? null), 'fehler' => self::eintrag($x['fehler'] ?? null), 'lauf' => self::eintrag($x['lauf'] ?? null)];
    }

    // ---- Was am T2med-Server fehlt
    /** @param array<string,mixed>|false|null $b T2medDatensicherung::bericht(); false = älterer Agent, null = noch nicht gemeldet */
    private static function hindernis(string $art, array|false|null $b): string {
        if (!is_array($b) || $b['stand'] === '') return '';
        $leer = $b['ordner'] === '' || $b['werkzeug'] === '' || $b['zeiten'] === [];
        return match (true) {
            $b['stand'] === 'zuordnung', $b['stand'] === 'wartet' && $leer => 'zustimmung',
            $b['stand'] === 'fehlt', $b['stand'] === 'fehler' => 'ordner',
            $b['programm'] !== '' => 'programm',
            isset($b['erlaubt']) && !in_array(self::LIEFERUNG[$art], $b['erlaubt'], true) => 'verboten',
            default => '',
        };
    }

    /** Ein Agent bis 2.32.0 meldet beim Modul „werkzeug“ für alles, was am T2med-Server fehlt; was genau, steht in seinem Bericht. */
    private static function grund(string $art, array $f, array|false|null $b): string {
        $g = isset(self::GRUND[$f['grund']]) ? $f['grund'] : 'format';
        if (!in_array($g, ['werkzeug', 'verboten'], true)) return $g;
        if (($h = self::hindernis($art, $b)) !== '') return $h;
        if (is_array($b) && $b['seit'] > $f['zeit']) return 'erneut';
        if (is_array($b) && isset($b['erlaubt'])) return 'erneut';          // Er meldet, dass es erlaubt ist, und nichts fehlt
        return is_array($b) && $b['stand'] === 'gilt' && $art !== 'auswertung' ? 'verboten' : $g;
    }

    /** Bis wann der Agent wegen der Sicherung von T2med wartet; 0 = gar nicht */
    public static function haelt(array $zeiten, int $jetzt): int {
        foreach ($zeiten as $z) foreach ([-1, 0, 1] as $tag) {
            $t = strtotime(date('Y-m-d', $jetzt) . ' ' . $z . ' ' . sprintf('%+d', $tag) . ' day');
            if ($t !== false && $jetzt >= $t - self::VOR && $jetzt < $t + self::NACH) return $t + self::NACH;
        }
        return 0;
    }

    private static function zahl(string $art, int $n): string {
        $w = ['auswertung' => ['Quartal', 'Quartale'], 'rechnungen' => ['Rechnung', 'Rechnungen']][$art] ?? ['Patient', 'Patienten'];
        return number_format($n, 0, ',', '.') . ' ' . $w[$n === 1 ? 0 : 1];
    }
    private function wann(int $t): string {
        $j = $this->zeit(); $tag = date('Y-m-d', $t);
        return ($tag === date('Y-m-d', $j) ? 'heute, ' : ($tag === date('Y-m-d', $j - 86400) ? 'gestern, ' : date('d.m.Y, ', $t))) . date('H:i', $t) . ' Uhr';
    }

    /**
     * @param array{an:bool, marke:string, gestellt:int, zeit?:int} $c SicherungsWeg::conf() @param ?array $pc der gewählte Rechner (Arbeitsplaetze::liste())
     * @return ?array{art:string, tag:string, klasse:string, text:string, schritt:string, link:string, laeuft:bool, sofort:bool, gesperrt:bool} null = ausgeschaltet oder der Rechner fehlt; sofort = noch einmal lesen ist der nächste Schritt; gesperrt = ein zweiter Klick wäre dieselbe Bitte noch einmal
     */
    public function lage(string $art, array $c, ?array $pc, array|false|null $b): ?array {
        if (!$c['an'] || $pc === null) return null;
        $j = $this->zeit(); $a = $this->antwort($art); [$z, $f, $l] = [$a['zuletzt'], $a['fehler'], $a['lauf']]; $online = (bool)$pc['online'];
        // Eine Antwort mit anderer Marke gehört zur vorigen Bitte: Der Agent liest gleich noch einmal (andere Auswahl, aus und wieder an, während er las)
        $gilt = static fn(?array $x): bool => $x !== null && ($x['marke'] !== '' ? $x['marke'] === $c['marke'] : $x['zeit'] >= $c['gestellt']);
        if ($f !== null && $z !== null && $z['zeit'] > $f['zeit']) $f = null;
        $fertig = $gilt($f) || $gilt($z);
        $aus = function (string $lage, string $tag, string $klasse, string $text, string $schritt = '', string $link = '', bool $laeuft = false) use ($art, $c, $j): array {
            $sofort = $link === '#lesen';
            return ['art' => $lage, 'tag' => $tag, 'klasse' => $klasse, 'text' => str_replace('{was}', self::NAMEN[$art], $text), 'schritt' => $schritt, 'link' => $sofort ? '' : str_replace('modul:', $this->modul, $link), 'laeuft' => $laeuft, 'sofort' => $sofort,
                'gesperrt' => in_array($lage, ['liest', 'wartet'], true) || ($lage === 'haelt' && $j - $c['gestellt'] < self::LANGE) || ($lage === 'getrennt' && $j - $c['gestellt'] < self::STUMM)];
        };
        $bisher = $z === null ? '' : ' Bisheriger Stand: ' . $this->wann($z['zeit']) . ($z['zahl'] > 0 ? ', ' . self::zahl($art, $z['zahl']) : '') . '.';
        // Liest gerade: der Agent sagt es selbst (ab 2.33.0), sonst ein begonnener Lauf ohne Antwort
        $seit = is_array($b) && $online ? (int)($b['liest'][self::LIEFERUNG[$art]] ?? 0) : 0;
        // Der neue Agent weiß es selbst. Beim älteren zählt der begonnene Lauf, aber keiner von vor dem Einschalten und keiner, solange T2med selbst sichert.
        if ($seit === 0 && !isset($b['erlaubt']) && $l !== null && $l['zeit'] >= ($c['zeit'] ?? 0) && (!is_array($b) || self::haelt($b['zeiten'], $j) === 0) && $l['zeit'] > max($f['zeit'] ?? 0, $z['zeit'] ?? 0) && $j - $l['zeit'] < self::LESEN) $seit = $l['zeit'];
        if ($seit > 0 && $online) return $aus('liest', 'liest gerade', 'warn', 'Der T2med-Server liest seit ' . date('H:i', $seit) . ' Uhr. ' . self::DAUER . $bisher, '', '', true);
        if (!$fertig) {
            if (!$online) return $aus('getrennt', 'nicht verbunden', 'warn', 'Der T2med-Server ist nicht verbunden. Gelesen wird von selbst, sobald er wieder da ist.' . $bisher, 'Prüfen, ob der Rechner läuft und der Praxisherz-Agent dort installiert ist.', '', true);
            if (($h = self::hindernis($art, $b)) !== '') return $aus($h, $h === 'zustimmung' ? 'Zustimmung fehlt' : 'nicht geklappt', $h === 'zustimmung' ? 'warn' : 'err', self::GRUND[$h][0] . $bisher, self::GRUND[$h][1], self::GRUND[$h][2], true);
            $lange = $j - $c['gestellt'] >= self::LANGE;
            if (is_array($b) && ($bis = self::haelt($b['zeiten'], $j)) > 0) return $aus('haelt', 'wartet', 'warn', 'T2med sichert um diese Zeit selbst. So lange liest der Agent nicht, spätestens ab ' . date('H:i', $bis) . ' Uhr geht es von selbst weiter.' . $bisher, $lange ? 'Uhrzeiten der Datensicherung prüfen' : '', $lange ? self::HIER . '#datensicherung' : '', true);
            if (is_array($b) && ($b['haelt'] ?? false)) return $aus('haelt', 'wartet', 'warn', 'T2med sichert gerade. Der Agent wartet, bis das fertig ist, und liest dann von selbst.' . $bisher, $lange ? 'Das dauert ungewöhnlich lange. Prüfen, ob die Datensicherung von T2med hängt.' : '', '', true);
            // Der Agent liest nacheinander: Solange er an einer anderen Lieferung ist, bleibt diese in der Reihe
            if (is_array($b) && ($and = array_intersect(self::LIEFERUNG, array_keys($b['liest'] ?? []))) !== []) return $aus('wartet', 'wartet', 'warn', 'Kommt danach dran. Gerade liest der T2med-Server „' . self::NAMEN[array_key_first($and)] . '“.' . $bisher, '', '', true);
            if ($j - $c['gestellt'] < self::STUMM) return $aus('wartet', 'wartet auf den Server', 'warn', 'Der T2med-Server holt sich den Auftrag gleich. ' . self::DAUER . $bisher, '', '', true);
            // Ein aktueller Agent braucht keine Aktualisierung; dann war es die Leitung oder die Sicherung von T2med
            if (isset($b['erlaubt'])) return $aus('stumm', 'keine Antwort', 'err', 'Seit ' . $this->wann($c['gestellt']) . ' kam vom T2med-Server keine Antwort, obwohl er verbunden ist.' . $bisher, '', '#lesen', true);
            return $aus('stumm', 'keine Antwort', 'err', 'Seit ' . $this->wann($c['gestellt']) . ' kam vom T2med-Server keine Antwort, obwohl er verbunden ist.' . $bisher, 'Agent am T2med-Server aktualisieren, meist mit einem Klick am Symbol neben der Uhr', self::HIER . '#agent-neu', true);
        }
        if ($f !== null) {
            $g = self::grund($art, $f, $b); $x = self::GRUND[$g];
            // Ein älterer Agent versteht die Angaben oft nur nicht: erst ihn aktualisieren, dann nach einer neuen Zuordnung sehen
            if ($g === 'werte' && SicherungsWeg::alt((string)($pc['version'] ?? ''), $this->neu)) $x = [$x[0] . ' Der Agent dort ist aber auch älter als Praxisherz. Oft liegt es daran.', ...array_slice(self::GRUND['agent'], 1)];
            return $aus($g, $g === 'zustimmung' ? 'Zustimmung fehlt' : 'nicht geklappt', 'err', $x[0] . ' Letzter Versuch: ' . $this->wann($f['zeit']) . '.' . $bisher, $x[1], $x[2]);
        }
        $vom = $z['stand'] === '' ? '' : ', Datensicherung vom ' . date('d.m.Y', (int)strtotime($z['stand']));
        $text = 'Zuletzt gelesen: ' . $this->wann($z['zeit']) . ($z['zahl'] > 0 ? ', ' . self::zahl($art, $z['zahl']) : '') . $vom . '.' . ($online ? '' : ' Der T2med-Server ist gerade nicht verbunden.');
        return $z['offen'] ? $aus('pruefen', 'gelesen, bitte prüfen', 'warn', $text, 'Ansehen, was sich ändern würde, und übernehmen', self::HIER . '#verzeichnis') : $aus('gelesen', 'gelesen', 'ok', $text);
    }

    // ---- Anzeige
    /** Standblock zu lage(); core.js erneuert ihn von selbst. Ohne $admin bleiben die Wege in die Einrichtung Text. */
    public function block(string $art, array $l, bool $admin = true): string {
        $schritt = $l['sofort'] ? 'Bitte noch einmal lesen.' : ($l['schritt'] === '' ? '' : ($l['link'] === '' ? V::h($l['schritt']) : ($admin ? '<a href="' . V::h($l['link']) . '">' . V::h($l['schritt']) . '</a>' : V::h($l['schritt']) . ' (Admin)')));
        return '<div class="t2-stand t2-' . $l['klasse'] . '" role="status" aria-live="polite" data-t2-stand="' . $art . '" data-lage="' . $l['art'] . '" data-laeuft="' . ($l['laeuft'] ? 1 : 0) . '"><p>' . ($l['laeuft'] && in_array($l['art'], ['liest', 'wartet'], true) ? '<span class="t2-dreht">' . V::icon('aktualisieren') . '</span>' : '')
            . '<span class="tag ' . $l['klasse'] . '">' . V::h($l['tag']) . '</span> ' . V::h($l['text']) . '</p>' . ($schritt === '' ? '' : '<p class="t2-schritt"><strong>Nächster Schritt:</strong> ' . $schritt . '</p>') . '</div>';
    }
}
