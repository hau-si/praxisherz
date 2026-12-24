<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * „Gehen“ vergessen oder ein ganzer Arbeitstag ohne Zeit: Die Person bekommt beim nächsten Anmelden (Leiste der Basis), auf „Mein Bereich“ und auf der Startseite
 * die Frage mit dem Vorschlag aus dem veröffentlichten Dienstplan („17:00 stimmt“ | „Andere Zeit“). Eingetragen wird nur auf Knopfdruck und nur über dieselben
 * Wege wie von Hand (Zeiten::aendern|nachtragen|beantragen): Grund, Protokoll, Kette, Freigabe und Monatsabschluss gelten unverändert. Ohne Dienstplan kein Vorschlag.
 */
final class Stempelluecken {
    /** Ganze Tage fragt das Modul nur so weit zurück nach; Älteres steht bei der Praxisleitung unter „Auffälliges“. */
    public const TAGE = 14;
    public const GRUND_GEHT = 'Gehen vergessen', GRUND_TAG = 'Stempeln vergessen', NACH_PLAN = ', Zeit laut Dienstplan bestätigt';

    /**
     * Offene Lücken der Person, erst fehlende Abmeldungen, dann ganze Tage, je neueste zuerst; nur was sie selbst eintragen oder beantragen darf und wofür noch kein Antrag wartet.
     * @return list<array{art:string, tag:string, id:int, kommt:string, geht:string, pausen:string, offen:string, schluessel:string}> art = geht | tag; geht '' = kein Vorschlag;
     *         offen = was der Vorschlag nicht weiß (Pause ohne Ende oder ohne Uhrzeit): Dann gibt es keinen Knopf „stimmt“, sonst ginge die Pause still verloren
     */
    public static function offene(array $m, bool $leitung = false, ?int $jetzt = null): array {
        $jetzt ??= Zeiten::jetzt();
        if (!Zeiten::an() || (int)($m['zeit'] ?? 0) !== 1) return [];
        $ma = (int)$m['id'];
        $heute = date('Y-m-d', $jetzt);
        $pdo = Speicher::pdo();
        $antraege = [];
        $st = $pdo->prepare("SELECT eintrag, art, tag FROM zeit_antraege WHERE mitarbeiter = ? AND status = 'offen'");
        $st->execute([$ma]);
        foreach ($st->fetchAll() as $a) $antraege[(int)$a['eintrag'] > 0 ? 'e' . $a['eintrag'] : 't' . $a['tag']] = true;
        $geht = static fn(string $tag): bool => ($leitung || Zeiten::selbstErlaubt($tag)) && Abschluss::zeile($ma, substr($tag, 0, 7))['zu'] === 0;
        $out = [];
        $st = $pdo->prepare('SELECT id FROM zeiten WHERE mitarbeiter = ? AND geht = 0 AND geloescht = 0 AND kommt < CAST(? AS INTEGER) ORDER BY kommt DESC LIMIT 20');
        $st->execute([$ma, $jetzt - Zeiten::OFFEN_MAX]);
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $e = Zeiten::eintrag((int)$id);
            if (!$e || isset($antraege['e' . $id]) || !$geht($e['tag'])) continue;
            $pausen = array_values(array_filter($e['pausen'], static fn(array $p): bool => $p['bis'] > 0));
            $laeuft = array_values(array_filter($e['pausen'], static fn(array $p): bool => $p['bis'] <= 0));
            $ende = self::ende($ma, $e, $e['pausen']);
            $out[] = self::mitSchluessel(['art' => 'geht', 'tag' => $e['tag'], 'id' => (int)$id, 'kommt' => Zeiten::uhr($e['kommt']), 'geht' => $ende,
                'pausen' => implode(', ', array_map(static fn(array $p): string => Zeiten::uhr($p['von']) . '-' . Zeiten::uhr($p['bis']), $pausen)),
                'offen' => $laeuft ? 'Die Pause ab ' . Zeiten::uhr($laeuft[0]['von']) . ' wurde nicht beendet.' : '']);
        }
        foreach (self::leereTage($m, $heute) as $tag) {
            if (isset($antraege['t' . $tag]) || !$geht($tag)) continue;
            $out[] = self::mitSchluessel(['art' => 'tag', 'tag' => $tag, 'id' => 0] + self::plan($ma, $tag));
        }
        usort($out, static fn(array $a, array $b): int => strcmp($a['art'], $b['art']) ?: strcmp($b['tag'], $a['tag']));       // „Gehen“ vergessen zuerst
        return $out;
    }

    /** Der Schlüssel nennt genau das, was auf dem Knopf steht: Hat sich Eintrag oder Dienstplan inzwischen geändert, gilt der Tipp nicht. */
    private static function mitSchluessel(array $l): array { return $l + ['schluessel' => $l['art'] . ':' . $l['id'] . ':' . $l['tag'] . ':' . substr(hash('sha256', $l['kommt'] . '|' . $l['geht'] . '|' . $l['pausen'] . '|' . $l['offen']), 0, 12)]; }

    /** @return list<array> Dienste des Tages, nur aus einer veröffentlichten Woche */
    private static function dienste(int $ma, string $tag): array { return Dienst::veroeffentlicht(Zeiten::montag($tag)) ? Dienst::amTag($ma, $tag) : []; }

    private static function uhr(int $min): string { return sprintf('%02d:%02d', intdiv($min, 60) % 24, $min % 60); }

    /** Dienstende zu einem Eintrag ohne „Gehen“, '' = kein brauchbarer Vorschlag. */
    private static function ende(int $ma, array $e, array $pausen): string {
        $um = static fn(int $min): int => (int)strtotime(($min >= 1440 ? Zeiten::plus($e['tag'], 1) : $e['tag']) . sprintf(' %02d:%02d:00', intdiv($min, 60) % 24, $min % 60));
        $naechster = PHP_INT_MAX;                    // geteilter Dienst: nicht in die nächste Anwesenheit hinein
        foreach (Zeiten::eintraege($ma, $e['tag'], $e['tag']) as $x) if ($x['kommt'] > $e['kommt']) $naechster = min($naechster, $x['kommt']);
        $ab = max($e['kommt'], 0, ...array_column($pausen, 'bis'), ...array_column($pausen, 'von'));
        $wahl = '';
        foreach (self::dienste($ma, $e['tag']) as $d) if ($um((int)$d['bis']) > $ab && $um((int)$d['bis']) <= $naechster) $wahl = self::uhr((int)$d['bis']);
        return $wahl;
    }

    /** Vorschlag für einen ganzen Tag: vom ersten Beginn bis zum letzten Ende, Pausen und die Zeit zwischen zwei Diensten. */
    private static function plan(int $ma, string $tag): array {
        $dienste = self::dienste($ma, $tag);
        foreach (Urlaub::liste($ma, $tag, $tag, ['genehmigt', 'beantragt']) as $a) $dienste = [];        // halber Tag frei: Der Plan passt dann vielleicht nicht
        if (!$dienste) return ['kommt' => '', 'geht' => '', 'pausen' => '', 'offen' => ''];
        $pausen = [];
        $ende = $dauer = 0;
        foreach ($dienste as $d) {
            if ($ende > 0 && (int)$d['von'] > $ende) $pausen[] = [$ende, (int)$d['von']];
            array_push($pausen, ...Dienst::pausen($d));
            if (!Dienst::pausen($d)) $dauer += (int)$d['pause'];             // nur „60 Min.“, ohne Uhrzeit
            $ende = max($ende, (int)$d['bis']);
        }
        // Die gesetzliche Pause zieht die Zeiterfassung von selbst ab; steht im Plan mehr, muss die Person sagen, wann sie war.
        $pflicht = 0;
        if (Zeiten::einstellung('zeit_pause_auto') === '1') foreach (Zeiten::PFLICHT as [$ab, $min]) if ($ende - (int)$dienste[0]['von'] - $min > $ab) { $pflicht = $min; break; }
        return ['offen' => $dauer > $pflicht ? 'Im Dienstplan stehen ' . $dauer . ' Min. Pause ohne Uhrzeit.' : '', 'kommt' => self::uhr((int)$dienste[0]['von']), 'geht' => self::uhr($ende), 'pausen' => implode(', ', array_map(static fn(array $p): string => self::uhr($p[0]) . '-' . self::uhr($p[1]), $pausen))];
    }

    /** Arbeitstage der letzten TAGE ohne Zeit und ohne Abwesenheit, erst ab dem ersten gestempelten Tag. Steht die Person in der veröffentlichten Woche im Plan, gilt der Plan. @return list<string> */
    private static function leereTage(array $m, string $heute): array {
        $ma = (int)$m['id'];
        $von = Zeiten::plus($heute, -self::TAGE);
        $bis = Zeiten::plus($heute, -1);
        $st = Speicher::pdo()->prepare('SELECT MIN(tag) FROM zeiten WHERE mitarbeiter = ? AND geloescht = 0');
        $st->execute([$ma]);
        $erster = (string)$st->fetchColumn();
        if ($erster === '') return [];
        $von = max($von, $erster, (string)$m['eintritt']);
        if ((string)$m['austritt'] !== '') $bis = min($bis, (string)$m['austritt']);
        $weg = [];
        foreach (Zeiten::eintraege($ma, $von, $bis) as $e) $weg[$e['tag']] = true;
        foreach (Urlaub::liste($ma, $von, $bis, ['genehmigt', 'beantragt']) as $a) {
            if ($a['halb'] !== '') continue;
            for ($d = max((string)$a['von'], $von); $d <= min((string)$a['bis'], $bis); $d = Zeiten::plus($d, 1)) $weg[$d] = true;
        }
        $woche = [];
        $out = [];
        for ($d = $bis; $d >= $von; $d = Zeiten::plus($d, -1)) {
            if (isset($weg[$d]) || Dienst::geschlossen($d) !== '') continue;      // Praxis zu: Dort fehlt niemand, auch wenn der Dienst noch im Plan steht
            $mo = Zeiten::montag($d);
            if (!isset($woche[$mo])) {
                $woche[$mo] = Dienst::veroeffentlicht($mo) ? (Dienst::wochenDienste($mo)[$ma] ?? []) : [];
            }
            if ($woche[$mo] ? isset($woche[$mo][$d]) : Urlaub::soll($m, $d) > 0) $out[] = $d;
        }
        return $out;
    }

    /** „Gestern“, „Vorgestern“ oder „Mi 02.12.“ */
    public static function wann(string $tag): string {
        $heute = Zeiten::heute();
        return $tag === Zeiten::plus($heute, -1) ? 'Gestern' : Zeiten::wochentag($tag) . ' ' . substr(Personal::d($tag), 0, 6);
    }

    /** Gibt es den Knopf „17:00 stimmt“? */
    public static function tippbar(array $l): bool { return $l['geht'] !== '' && $l['offen'] === ''; }

    public static function text(array $l): string { return self::satz($l) . ($l['offen'] !== '' ? ' ' . $l['offen'] : ''); }

    private static function satz(array $l): string {
        if ($l['art'] === 'geht') return self::wann($l['tag']) . ' nicht ausgestempelt (gekommen ' . $l['kommt'] . ')' . ($l['geht'] !== '' ? ', Dienstende war ' . $l['geht'] . '.' : '.');
        return self::wann($l['tag']) . ' keine Arbeitszeit gestempelt' . ($l['geht'] !== '' ? ', Dienst war ' . $l['kommt'] . '–' . $l['geht'] . ($l['pausen'] !== '' ? ' (Pause ' . str_replace('-', '–', $l['pausen']) . ')' : '') . '.' : '.');
    }

    public static function knopf(array $l): string { return ($l['art'] === 'geht' ? $l['geht'] : $l['kommt'] . '–' . $l['geht']) . ' stimmt'; }

    /**
     * Ein Tipp: genau den angezeigten Vorschlag eintragen – oder beantragen, wenn für den Tag eine Freigabe nötig ist (gleich wie zeit-aendern|zeit-nachtragen).
     * $leitung = Recht „zeiten“ der Person. @return string Satz für die Person
     */
    public static function bestaetigen(array $m, string $schluessel, array $wer, bool $leitung): string {
        foreach (self::offene($m, $leitung) as $l) {
            if ($l['schluessel'] !== $schluessel || !self::tippbar($l)) continue;
            $ma = (int)$m['id'];
            $vier = $leitung && Zeiten::zweitePerson($ma, $ma);
            $lt = $leitung && !$vier;
            $d = ['tag' => $l['tag'], 'kommt' => $l['kommt'], 'geht' => $l['geht'], 'pausen' => $l['pausen'], 'grund' => ($l['art'] === 'geht' ? self::GRUND_GEHT : self::GRUND_TAG) . self::NACH_PLAN];
            $was = self::wann($l['tag']) . ': ' . ($l['art'] === 'geht' ? 'Gehen ' . $l['geht'] : $l['kommt'] . '–' . $l['geht']);
            if (!$lt && !Zeiten::ohneAntrag($l['tag'])) {
                Zeiten::beantragen($l['art'] === 'geht' ? 'aendern' : 'nachtragen', $l['id'], $d, $wer, $ma, $vier);
                return $was . ' beantragt. Es gilt, sobald die Praxisleitung es freigibt.';
            }
            if ($l['art'] === 'geht') Zeiten::aendern($l['id'], $d, $wer, $lt, $ma); else Zeiten::nachtragen($ma, $d, $wer, $lt, $ma);
            return $was . ' eingetragen.';
        }
        throw new InvalidArgumentException('Das hat sich inzwischen geändert. Bitte unter Personal noch einmal nachsehen.');
    }
}
