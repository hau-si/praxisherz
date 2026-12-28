<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Scores zum Ausfüllen durch Arzt oder Praxisteam: Felder, Rechenformeln (Formel), Stufen und ein frei gestaltbarer Ausgabetext.
 * Praxisherz liefert Scores mit (Ordner „scores“ des Moduls), aber immer ausgeschaltet und ohne Gewähr; weitere legt die Praxis selbst an
 * oder übernimmt sie als Datei (Format praxisherz-score). Die Verantwortung für Formeln, Grenzen und Wortlaut liegt bei der Praxis,
 * die einen Score einschaltet.
 */
final class Scores {
    public const FORMAT = 'praxisherz-score';
    public const TYPEN = ['janein' => 'Ja/Nein', 'auswahl' => 'Auswahl (eine)', 'mehrfach' => 'Mehrfachauswahl', 'zahl' => 'Zahl'];
    public const ARTEN = ['' => 'neutral', 'ok' => 'grün', 'warn' => 'gelb', 'err' => 'rot'];
    public const MAX_FELDER = 60;
    public const MAX_ERGEBNISSE = 8;
    public const MAX_SCORES = 500;
    /** Feste Namen in Formeln, die der Patient mitbringt bzw. die Praxisherz bildet. */
    public const FEST = ['alter' => 'Alter in Jahren', 'weiblich' => '1 bei einer Frau, sonst 0', 'maennlich' => '1 bei einem Mann, sonst 0', 'summe' => 'Punkte aller Ja/Nein- und Auswahlfelder'];
    /**
     * Gemeinsame Angaben: Felder mit derselben Angabe teilen sich den Wert je Patient (einmal eingeben, in allen Scores vorbelegt).
     * Kennung → [Name, Art, Einheit, kleinster, größter Wert]. Feste Liste, damit ausgetauschte Scores zusammenpassen.
     */
    public const ANGABEN = [
        'groesse' => ['Körpergröße', 'zahl', 'cm', 30, 250], 'gewicht' => ['Gewicht', 'zahl', 'kg', 1, 400], 'bauchumfang' => ['Bauchumfang', 'zahl', 'cm', 20, 250],
        'blutdruck_sys' => ['Blutdruck systolisch', 'zahl', 'mmHg', 40, 300], 'blutdruck_dia' => ['Blutdruck diastolisch', 'zahl', 'mmHg', 20, 200],
        'puls' => ['Puls', 'zahl', '/min', 20, 300], 'atemfrequenz' => ['Atemfrequenz', 'zahl', '/min', 2, 80], 'temperatur' => ['Temperatur', 'zahl', '°C', 30, 45],
        'sauerstoff' => ['Sauerstoffsättigung', 'zahl', '%', 40, 100],
        'kreatinin' => ['Kreatinin', 'zahl', 'mg/dl', 0.1, 30], 'harnstoff' => ['Harnstoff', 'zahl', 'mg/dl', 1, 500], 'hba1c' => ['HbA1c', 'zahl', '%', 3, 20],
        'cholesterin' => ['Gesamtcholesterin', 'zahl', 'mg/dl', 50, 800], 'hdl' => ['HDL-Cholesterin', 'zahl', 'mg/dl', 5, 200], 'ldl' => ['LDL-Cholesterin', 'zahl', 'mg/dl', 5, 600],
        'raucher' => ['Raucher', 'janein', '', 0, 1], 'diabetes' => ['Diabetes mellitus', 'janein', '', 0, 1], 'hypertonie' => ['Bluthochdruck', 'janein', '', 0, 1],
        'herzinsuffizienz' => ['Herzinsuffizienz', 'janein', '', 0, 1], 'schlaganfall' => ['Schlaganfall oder TIA', 'janein', '', 0, 1],
        'gefaesserkrankung' => ['Gefäßerkrankung', 'janein', '', 0, 1], 'vorhofflimmern' => ['Vorhofflimmern', 'janein', '', 0, 1],
    ];
    public const AUSGABE_VORGABE = '{{titel}}: {{ergebnis}} ({{stufe}})';
    public const HINWEIS = 'Scores stammen von ihren Verfassern, nicht von Praxisherz. Formeln, Grenzwerte und Wortlaut bitte vor dem Einschalten selbst prüfen; die Bewertung des Ergebnisses bleibt ärztliche Aufgabe.';

    private static function text(mixed $w, int $max, bool $zeilen = false): string {
        $s = is_string($w) || is_int($w) || is_float($w) ? (string)$w : '';
        $s = (string)preg_replace($zeilen ? '/[^\P{C}\n]+/u' : '/\p{C}+/u', ' ', str_replace(["\r\n", "\r"], "\n", $s));
        return mb_substr(trim($s), 0, $max);
    }

    private static function zahl(mixed $w): ?float {
        if (is_int($w) || is_float($w)) return is_finite((float)$w) ? (float)$w : null;
        if (is_string($w) && preg_match('/^\s*-?\d{1,9}(?:[.,]\d{1,6})?\s*$/D', $w)) return (float)str_replace(',', '.', trim($w));
        return null;
    }

    private static function kennung(mixed $w, string $was): string {
        $id = is_string($w) ? strtolower(trim($w)) : '';
        if (!preg_match('/^[a-z][a-z0-9_]{0,23}$/D', $id)) throw new \InvalidArgumentException($was . ': Die Kennung „' . mb_substr($id, 0, 30) . '“ geht nicht (Kleinbuchstaben, Ziffern und _, mit einem Buchstaben beginnen, höchstens 24 Zeichen).');
        if (isset(self::FEST[$id]) || isset(Formel::FUNKTIONEN[$id]) || in_array($id, ['und', 'oder', 'nicht', 'titel', 'datum', 'ergebnis', 'stufe', 'angaben', 'geschlecht', 'patient'], true)) {
            throw new \InvalidArgumentException($was . ': Die Kennung „' . $id . '“ ist vergeben. Bitte eine andere wählen.');
        }
        return $id;
    }

    /** Prüft und bereinigt die Beschreibung eines Scores (aus dem Editor oder einer Datei). Wirft InvalidArgumentException. */
    public static function pruefen(array $d): array {
        $o = ['hinweis' => self::text($d['hinweis'] ?? '', 1500, true), 'quelle' => self::text($d['quelle'] ?? '', 300), 'verfasser' => self::text($d['verfasser'] ?? '', 80), 'kategorien' => [], 'felder' => [], 'ergebnisse' => []];
        foreach (is_array($d['kategorien'] ?? null) ? $d['kategorien'] : [] as $kat) {
            $kat = self::text($kat, 30);
            if ($kat !== '' && !in_array(mb_strtolower($kat), array_map('mb_strtolower', $o['kategorien']), true) && count($o['kategorien']) < 6) $o['kategorien'][] = $kat;
        }
        $felder = is_array($d['felder'] ?? null) ? array_values($d['felder']) : [];
        if (count($felder) > self::MAX_FELDER) throw new \InvalidArgumentException('Höchstens ' . self::MAX_FELDER . ' Felder je Score.');
        $ids = [];
        foreach ($felder as $i => $f) {
            if (!is_array($f)) throw new \InvalidArgumentException('Feld ' . ($i + 1) . ' ist nicht lesbar.');
            $typ = is_string($f['typ'] ?? null) ? $f['typ'] : '';
            if (!isset(self::TYPEN[$typ])) throw new \InvalidArgumentException('Feld ' . ($i + 1) . ': unbekannte Art.');
            $frage = self::text($f['frage'] ?? '', 300);
            if ($frage === '') throw new \InvalidArgumentException('Feld ' . ($i + 1) . ': Die Frage fehlt.');
            $id = self::kennung($f['id'] ?? '', '„' . $frage . '“');
            if (isset($ids[$id])) throw new \InvalidArgumentException('Die Kennung „' . $id . '“ kommt zweimal vor.');
            $ids[$id] = true;
            $n = ['id' => $id, 'typ' => $typ, 'frage' => $frage, 'hilfe' => self::text($f['hilfe'] ?? '', 300), 'freiwillig' => ($f['freiwillig'] ?? false) === true];
            $angabe = is_string($f['angabe'] ?? null) ? $f['angabe'] : '';
            if ($angabe !== '') {
                if (!isset(self::ANGABEN[$angabe])) throw new \InvalidArgumentException('„' . $frage . '“: Die gemeinsame Angabe „' . mb_substr($angabe, 0, 30) . '“ kennt Praxisherz nicht.');
                if (self::ANGABEN[$angabe][1] !== $typ) throw new \InvalidArgumentException('„' . $frage . '“: Die Angabe „' . self::ANGABEN[$angabe][0] . '“ passt nur zu einem Feld der Art „' . self::TYPEN[self::ANGABEN[$angabe][1]] . '“.');
                $n['angabe'] = $angabe;
            }
            if ($typ === 'zahl') {
                $n['einheit'] = $angabe !== '' ? self::ANGABEN[$angabe][2] : self::text($f['einheit'] ?? '', 20);
                foreach (['min', 'max'] as $g) {
                    $z = self::zahl($f[$g] ?? null);
                    if ($z !== null) $n[$g] = $z;
                }
                if ($angabe !== '') {
                    $n['min'] = max((float)self::ANGABEN[$angabe][3], $n['min'] ?? -INF);
                    $n['max'] = min((float)self::ANGABEN[$angabe][4], $n['max'] ?? INF);
                }
                if (isset($n['min'], $n['max']) && $n['min'] > $n['max']) throw new \InvalidArgumentException('„' . $frage . '“: Die kleinste Zahl ist größer als die größte.');
            } elseif ($typ === 'janein') {
                $n['punkte'] = self::zahl($f['punkte'] ?? 1) ?? 1.0;
                $n['punkte_nein'] = self::zahl($f['punkte_nein'] ?? 0) ?? 0.0;
            } else {
                $n['optionen'] = [];
                foreach (is_array($f['optionen'] ?? null) ? $f['optionen'] : [] as $opt) {
                    $t = self::text(is_array($opt) ? ($opt['text'] ?? '') : $opt, 200);
                    if ($t === '') continue;
                    $n['optionen'][] = ['text' => $t, 'punkte' => is_array($opt) ? (self::zahl($opt['punkte'] ?? 0) ?? 0.0) : 0.0];
                }
                if (count($n['optionen']) < 2 || count($n['optionen']) > 30) throw new \InvalidArgumentException('„' . $frage . '“: Bitte 2 bis 30 Antwortmöglichkeiten angeben.');
            }
            $o['felder'][] = $n;
        }
        if (!$o['felder']) throw new \InvalidArgumentException('Ein Score braucht mindestens ein Feld.');
        $ergebnisse = is_array($d['ergebnisse'] ?? null) ? array_values($d['ergebnisse']) : [];
        if (!$ergebnisse) throw new \InvalidArgumentException('Ein Score braucht mindestens ein Ergebnis mit Formel (z. B. „summe“).');
        if (count($ergebnisse) > self::MAX_ERGEBNISSE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_ERGEBNISSE . ' Ergebnisse je Score.');
        $bekannt = $ids + self::FEST;
        foreach ($ergebnisse as $i => $e) {
            if (!is_array($e)) throw new \InvalidArgumentException('Ergebnis ' . ($i + 1) . ' ist nicht lesbar.');
            $titel = self::text($e['titel'] ?? '', 80);
            if ($titel === '') throw new \InvalidArgumentException('Ergebnis ' . ($i + 1) . ': Der Name fehlt.');
            $id = self::kennung($e['id'] ?? '', 'Ergebnis „' . $titel . '“');
            if (isset($bekannt[$id])) throw new \InvalidArgumentException('Die Kennung „' . $id . '“ kommt zweimal vor.');
            $formel = self::text($e['formel'] ?? '', Formel::MAX_LAENGE);
            try {
                $baum = Formel::lesen($formel);
            } catch (\InvalidArgumentException $x) {
                throw new \InvalidArgumentException('Ergebnis „' . $titel . '“ – ' . $x->getMessage());
            }
            foreach (Formel::namen($baum) as $name) {
                if (!isset($bekannt[$name])) throw new \InvalidArgumentException('Ergebnis „' . $titel . '“: Die Formel nennt „' . $name . '“, das gibt es nicht (Kennung eines Felds oder eines früheren Ergebnisses, oder: ' . implode(', ', array_keys(self::FEST)) . ').');
            }
            $stellen = is_int($e['stellen'] ?? null) || (is_string($e['stellen'] ?? null) && ctype_digit($e['stellen'])) ? max(0, min(3, (int)$e['stellen'])) : 0;
            $stufen = [];
            foreach (is_array($e['stufen'] ?? null) ? $e['stufen'] : [] as $s) {
                $ab = is_array($s) ? self::zahl($s['ab'] ?? null) : null;
                $t = is_array($s) ? self::text($s['text'] ?? '', 120) : '';
                if ($ab === null || $t === '') continue;
                $art = is_string($s['art'] ?? null) && isset(self::ARTEN[$s['art']]) ? $s['art'] : '';
                $stufen[] = ['ab' => $ab, 'text' => $t, 'art' => $art];
            }
            if (count($stufen) > 20) throw new \InvalidArgumentException('Ergebnis „' . $titel . '“: höchstens 20 Stufen.');
            usort($stufen, static fn($a, $b) => $a['ab'] <=> $b['ab']);
            $o['ergebnisse'][] = ['id' => $id, 'titel' => $titel, 'formel' => $formel, 'einheit' => self::text($e['einheit'] ?? '', 20), 'stellen' => $stellen, 'stufen' => $stufen];
            $bekannt[$id] = true;
        }
        $o['ausgabe'] = self::text($d['ausgabe'] ?? '', 2000, true);
        if ($o['ausgabe'] === '') $o['ausgabe'] = self::AUSGABE_VORGABE;
        foreach (self::platzhalter($o['ausgabe']) as $p) {
            $name = explode('.', $p)[0];
            if (!isset($bekannt[$name]) && !in_array($name, ['titel', 'datum', 'ergebnis', 'stufe', 'angaben', 'geschlecht', 'patient', 'kommentar'], true)) {
                throw new \InvalidArgumentException('Ausgabetext: Den Platzhalter {{' . $p . '}} gibt es nicht.');
            }
        }
        return $o;
    }

    /** @return list<string> Platzhalter eines Ausgabetexts (ohne Klammern) */
    public static function platzhalter(string $text): array {
        preg_match_all('/\{\{\s*([a-z][a-z0-9_]{0,23}(?:\.stufe)?)\s*\}\}/', $text, $m);
        return array_values(array_unique($m[1]));
    }

    // ---- Rechnen ------------------------------------------------------------------------------------------------------------

    public static function zahlText(float $w, int $stellen): string {
        return number_format(Formel::runden($w, $stellen), $stellen, ',', '');
    }

    /** Eine Antwort prüfen: Zahl in den Grenzen, 'ja'/'nein', Nummer der Antwort, Liste von Nummern. Ungültiges zählt als „fehlt“. */
    private static function antwort(array $f, mixed $w): mixed {
        switch ($f['typ']) {
            case 'zahl':
                $z = self::zahl($w);
                if ($z === null) return null;
                if (isset($f['min']) && $z < $f['min'] || isset($f['max']) && $z > $f['max']) throw new \InvalidArgumentException('„' . $f['frage'] . '“: bitte eine Zahl von '
                    . (isset($f['min']) ? self::kurz($f['min']) : '…') . ' bis ' . (isset($f['max']) ? self::kurz($f['max']) : '…') . ($f['einheit'] !== '' ? ' ' . $f['einheit'] : '') . '.');
                return $z;
            case 'janein':
                return $w === 'ja' || $w === 'nein' ? $w : null;
            case 'auswahl':
                return (is_int($w) || is_string($w) && ctype_digit($w)) && isset($f['optionen'][(int)$w]) ? (int)$w : null;
            default:
                if (!is_array($w)) return null;
                $o = [];
                foreach ($w as $x) if ((is_int($x) || is_string($x) && ctype_digit($x)) && isset($f['optionen'][(int)$x])) $o[(int)$x] = true;
                ksort($o);
                return array_keys($o);
        }
    }

    private static function kurz(float $z): string { return rtrim(rtrim(number_format($z, 3, ',', ''), '0'), ','); }

    /** Antwort als Text für Ausgabe und Verlauf. */
    public static function antwortText(array $f, mixed $w): string {
        if ($w === null) return '–';
        return match ($f['typ']) {
            'zahl' => Boegen::mitEinheit(self::kurz((float)$w), $f['einheit']),
            'janein' => $w === 'ja' ? 'ja' : 'nein',
            'auswahl' => (string)($f['optionen'][$w]['text'] ?? '–'),
            default => $w ? implode(', ', array_map(static fn($i) => (string)$f['optionen'][$i]['text'], $w)) : 'nichts davon',
        };
    }

    /**
     * Rechnet einen Score. $patient: ['alter' => ?int, 'geschlecht' => 'w'|'m'|sonst, 'name' => …].
     * @return array{antworten:array, ergebnisse:list<array>, offen:list<string>, fehlt:list<string>, fertig:bool, ausgabe:string}
     *   offen = Fragen ohne Antwort, fehlt = „alter“/„geschlecht“, wenn die Formel sie braucht und der Patient sie nicht mitbringt.
     */
    public static function rechnen(string $titel, array $daten, array $roh, array $patient, ?int $jetzt = null, mixed $kommentar = ''): array {
        $antworten = [];
        $werte = ['alter' => is_int($patient['alter'] ?? null) ? (float)$patient['alter'] : null, 'weiblich' => null, 'maennlich' => null];
        $g = (string)($patient['geschlecht'] ?? '');
        if ($g === 'w' || $g === 'm') { $werte['weiblich'] = $g === 'w' ? 1.0 : 0.0; $werte['maennlich'] = $g === 'm' ? 1.0 : 0.0; }
        $summe = 0.0;
        $summeOffen = false;
        $offen = [];
        foreach ($daten['felder'] as $f) {
            $w = self::antwort($f, $roh[$f['id']] ?? null);
            $antworten[$f['id']] = $w;
            if ($w === null && !$f['freiwillig']) $offen[] = $f['id'];
            $z = match (true) {
                $w === null => $f['freiwillig'] ? 0.0 : null,
                $f['typ'] === 'zahl' => (float)$w,
                $f['typ'] === 'janein' => $w === 'ja' ? (float)$f['punkte'] : (float)$f['punkte_nein'],
                $f['typ'] === 'auswahl' => (float)$f['optionen'][$w]['punkte'],
                default => (float)array_sum(array_map(static fn($i) => $f['optionen'][$i]['punkte'], $w)),
            };
            $werte[$f['id']] = $z;
            if ($f['typ'] !== 'zahl') { if ($z === null) $summeOffen = true; else $summe += $z; }
        }
        $werte['summe'] = $summeOffen ? null : $summe;
        $ergebnisse = [];
        $fehlt = [];
        $fertig = true;
        foreach ($daten['ergebnisse'] as $e) {
            $zeile = ['id' => $e['id'], 'titel' => $e['titel'], 'wert' => null, 'text' => '', 'einheit' => $e['einheit'], 'stufe' => '', 'art' => '', 'fehler' => ''];
            try {
                $w = Formel::runden(Formel::rechnen(Formel::lesen($e['formel']), $werte), $e['stellen']);
                $zeile['wert'] = $w;
                $zeile['text'] = Boegen::mitEinheit(self::zahlText($w, $e['stellen']), $e['einheit']);
                foreach ($e['stufen'] as $s) if ($w >= $s['ab'] - 1e-9) { $zeile['stufe'] = $s['text']; $zeile['art'] = $s['art']; }
            } catch (FormelFehlt $x) {
                $fertig = false;
                if ($x->name === 'alter') $fehlt['alter'] = true;
                if ($x->name === 'weiblich' || $x->name === 'maennlich') $fehlt['geschlecht'] = true;
            } catch (\RuntimeException | \InvalidArgumentException $x) {
                $fertig = false;
                $zeile['fehler'] = 'Nicht berechenbar: ' . $x->getMessage();
            }
            $werte[$e['id']] = $zeile['wert'];
            $ergebnisse[] = $zeile;
        }
        $o = ['antworten' => $antworten, 'ergebnisse' => $ergebnisse, 'offen' => $offen, 'fehlt' => array_keys($fehlt), 'fertig' => $fertig && !$offen];
        $o['kommentar'] = self::kommentar($kommentar);
        $o['ausgabe'] = $o['fertig'] ? self::ausgabe($titel, $daten, $o, $patient, $jetzt ?? time()) : '';
        return $o;
    }

    public const KOMMENTAR_MAX = 500;

    /** Freier Kommentar zu einem ausgefüllten Score: eine Zeile, höchstens KOMMENTAR_MAX Zeichen. */
    public static function kommentar(mixed $roh): string {
        return is_string($roh) ? self::text($roh, self::KOMMENTAR_MAX) : '';
    }

    /**
     * Setzt den Ausgabetext des Scores zusammen (Akteneintrag, Kopieren, Verlauf). Der Kommentar ($r['kommentar']) steht am Platzhalter {{kommentar}};
     * nennt der Ausgabetext ihn nicht, kommt er als eigene Zeile „Kommentar: …“ ans Ende.
     */
    public static function ausgabe(string $titel, array $daten, array $r, array $patient, int $zeit): string {
        $felder = array_column($daten['felder'], null, 'id');
        $erg = array_column($r['ergebnisse'], null, 'id');
        $erstes = $r['ergebnisse'][0] ?? ['text' => '', 'stufe' => ''];
        $angaben = [];
        foreach ($daten['felder'] as $f) {
            $w = $r['antworten'][$f['id']] ?? null;
            if ($w !== null) $angaben[] = $f['frage'] . ': ' . self::antwortText($f, $w);
        }
        $g = (string)($patient['geschlecht'] ?? '');
        $kommentar = (string)($r['kommentar'] ?? '');
        $text = (string)preg_replace_callback('/\{\{\s*([a-z][a-z0-9_]{0,23})(\.stufe)?\s*\}\}/', static function (array $m) use ($titel, $felder, $erg, $erstes, $angaben, $patient, $g, $zeit, $r, $kommentar): string {
            $n = $m[1];
            if (isset($m[2])) return isset($erg[$n]) ? (string)$erg[$n]['stufe'] : '';
            return match (true) {
                $n === 'titel' => $titel,
                $n === 'datum' => date('d.m.Y', $zeit),
                $n === 'ergebnis' => (string)$erstes['text'],
                $n === 'stufe' => (string)$erstes['stufe'],
                $n === 'angaben' => implode('; ', $angaben),
                $n === 'alter' => is_int($patient['alter'] ?? null) ? (string)$patient['alter'] : '',
                $n === 'geschlecht' => ['w' => 'weiblich', 'm' => 'männlich', 'd' => 'divers'][$g] ?? '',
                $n === 'patient' => (string)($patient['name'] ?? ''),
                $n === 'kommentar' => $kommentar,
                $n === 'weiblich', $n === 'maennlich' => $g === ($n === 'weiblich' ? 'w' : 'm') ? 'ja' : 'nein',
                $n === 'summe' => '',
                isset($erg[$n]) => (string)$erg[$n]['text'],
                isset($felder[$n]) => self::antwortText($felder[$n], $r['antworten'][$n] ?? null),
                default => '',
            };
        }, $daten['ausgabe']);
        // Leere Klammern und doppelte Leerzeichen, wenn ein Platzhalter nichts ergab (z. B. keine Stufe)
        $text = (string)preg_replace(['/ ?\(\s*\)/u', '/[ \t]{2,}/', '/[ \t]+\n/'], ['', ' ', "\n"], $text);
        if ($kommentar !== '' && !in_array('kommentar', self::platzhalter($daten['ausgabe']), true)) $text = rtrim($text) . "\nKommentar: " . $kommentar;
        return mb_substr(trim($text), 0, 3000);
    }

    // ---- Speichern ----------------------------------------------------------------------------------------------------------

    private static function zeile(array $z): array {
        $z['id'] = (int)$z['id'];
        $z['aktiv'] = (int)$z['aktiv'] === 1;
        $z['version'] = (int)$z['version'];
        $z['geaendert'] = (int)$z['geaendert'];
        $z['daten'] = json_decode((string)$z['daten'], true) ?: [];
        return $z;
    }

    /** @return list<array> nach Titel sortiert */
    public static function alle(bool $nurAktiv = false): array {
        self::musterAnlegen();
        $o = array_map([self::class, 'zeile'], Speicher::pdo()->query('SELECT * FROM scores' . ($nurAktiv ? ' WHERE aktiv = 1' : ''))->fetchAll());
        usort($o, static fn($a, $b) => strnatcasecmp($a['titel'], $b['titel']));
        return $o;
    }

    public static function eins(int $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM scores WHERE id = ?');
        $s->execute([$id]);
        $z = $s->fetch();
        return $z ? self::zeile($z) : null;
    }

    public static function speichern(int $id, string $titel, string $kurz, bool $aktiv, array $daten, string $wer): int {
        $titel = self::text($titel, 80);
        if ($titel === '') throw new \InvalidArgumentException('Bitte einen Namen für den Score angeben.');
        $json = (string)json_encode(self::pruefen($daten), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $pdo = Speicher::pdo();
        if ($id > 0) {
            if (!self::eins($id)) throw new \InvalidArgumentException('Diesen Score gibt es nicht mehr.');
            $pdo->prepare('UPDATE scores SET titel = ?, kurz = ?, aktiv = ?, daten = ?, version = version + 1, geaendert = ?, geaendert_von = ? WHERE id = ?')
                ->execute([$titel, self::text($kurz, 120), $aktiv ? 1 : 0, $json, time(), mb_substr($wer, 0, 80), $id]);
            return $id;
        }
        if ((int)$pdo->query('SELECT COUNT(*) FROM scores')->fetchColumn() >= self::MAX_SCORES) throw new \InvalidArgumentException('Es sind schon ' . self::MAX_SCORES . ' Scores angelegt.');
        $pdo->prepare('INSERT INTO scores (titel, kurz, aktiv, daten, geaendert, geaendert_von) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$titel, self::text($kurz, 120), $aktiv ? 1 : 0, $json, time(), mb_substr($wer, 0, 80)]);
        return (int)$pdo->lastInsertId();
    }

    public static function einschalten(int $id, bool $an): void {
        Speicher::pdo()->prepare('UPDATE scores SET aktiv = ? WHERE id = ?')->execute([$an ? 1 : 0, $id]);
    }

    /** Löscht den Score; schon gerechnete Ergebnisse im Verlauf bleiben (sie tragen Titel und Text selbst). */
    public static function loeschen(int $id): void {
        $pdo = Speicher::pdo();
        $pdo->prepare('DELETE FROM score_favoriten WHERE score_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM scores WHERE id = ?')->execute([$id]);
    }

    /** @return list<int> */
    public static function favoriten(string $benutzer): array {
        $s = Speicher::pdo()->prepare('SELECT score_id FROM score_favoriten WHERE benutzer = ?');
        $s->execute([$benutzer]);
        return array_map('intval', $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function favorit(string $benutzer, int $id, bool $an): void {
        if ($benutzer === '' || !self::eins($id)) return;
        $pdo = Speicher::pdo();
        if ($an) $pdo->prepare('INSERT OR IGNORE INTO score_favoriten (benutzer, score_id) VALUES (?, ?)')->execute([$benutzer, $id]);
        else $pdo->prepare('DELETE FROM score_favoriten WHERE benutzer = ? AND score_id = ?')->execute([$benutzer, $id]);
    }

    // ---- Mitgelieferte Scores ------------------------------------------------------------------------------------------------

    /** Ordner mit den mitgelieferten Scores (je Datei ein Score im Austauschformat); leer = keine (Tests). */
    public static ?string $musterOrdner = null;
    private static bool $musterGeprueft = false;

    /** Mitgelieferte Scores. @return array<string, string> Name => Datei */
    public static function musterDateien(): array {
        $umgebung = getenv('PRAXISHERZ_FRAGEBOGEN_SCORES');   // nur für Tests und Vorschau
        $ordner = self::$musterOrdner ?? (is_string($umgebung) ? $umgebung : dirname(__DIR__) . '/scores');
        $aus = [];
        if ($ordner === '' || !is_dir($ordner)) return $aus;
        foreach (scandir($ordner) ?: [] as $f) if (preg_match('/^([a-z0-9][a-z0-9-]{0,39})\.json$/D', $f, $m)) $aus[$m[1]] = $ordner . '/' . $f;
        return $aus;
    }

    /**
     * Legt mitgelieferte Scores an, die diese Praxis noch nicht kennt – immer ausgeschaltet: Die Praxis prüft Formeln, Grenzwerte und Wortlaut
     * und schaltet erst dann ein. Jeder Score wird nur einmal angelegt (Merkliste): Gelöschte kommen nicht wieder, geänderte bleiben, wie sie
     * sind. Gibt es schon einen Score mit gleichem Namen (z. B. früher aus einer Datei übernommen), bleibt dieser und nichts wird doppelt.
     * @return int Zahl der neu angelegten Scores
     */
    public static function musterAnlegen(bool $erneut = false): int {
        if (self::$musterGeprueft && !$erneut) return 0;
        self::$musterGeprueft = true;
        $dateien = self::musterDateien();
        $geladen = array_diff_key(Zusatz::scores(), $dateien);      // Scores, deren Wortlaut anderen gehört: genauso, nur mit gültiger Unterschrift
        $bestand = Zusatz::bestand();                               // zuletzt, was eine frühere Version mitbrachte
        $dateien += $geladen + $bestand;
        if (!$dateien) return 0;
        $pdo = Speicher::pdo();
        $bekannt = array_flip($pdo->query('SELECT name FROM score_muster')->fetchAll(\PDO::FETCH_COLUMN));
        $offen = array_diff_key($dateien, $bekannt);
        if (!$offen) return 0;
        $vorhanden = array_map('mb_strtolower', $pdo->query('SELECT titel FROM scores')->fetchAll(\PDO::FETCH_COLUMN));
        $merken = $pdo->prepare('INSERT OR IGNORE INTO score_muster (name) VALUES (?)');
        $neu = 0;
        $pdo->beginTransaction();
        try {
            foreach ($offen as $name => $datei) {
                $d = isset($geladen[$name]) ? Zusatz::lesen($datei, self::FORMAT) : null;
                if ($d === null && ($roh = isset($geladen[$name]) ? $bestand[$name] ?? null : $datei) !== null) $d = json_decode((string)@file_get_contents($roh), true);
                $s = is_array($d) && ($d['format'] ?? '') === self::FORMAT && is_array($d['scores'][0] ?? null) ? $d['scores'][0] : null;
                if ($s === null) continue;
                $titel = self::text($s['titel'] ?? '', 80);
                if (!in_array(mb_strtolower($titel), $vorhanden, true)) {
                    try {
                        self::speichern(0, $titel, (string)($s['kurz'] ?? ''), false, $s, 'Praxisherz');
                    } catch (\InvalidArgumentException) {
                        continue;   // unlesbar oder Höchstzahl erreicht: beim nächsten Mal wieder versuchen
                    }
                    $vorhanden[] = mb_strtolower($titel);
                    $neu++;
                }
                $merken->execute([$name]);
            }
            $pdo->commit();
        } catch (\Throwable $x) {
            $pdo->rollBack();
            throw $x;
        }
        return $neu;
    }

    // ---- Austausch als Datei -------------------------------------------------------------------------------------------------

    /** Datei zum Weitergeben: ein Score oder mehrere. Enthält nie Patientendaten oder Ergebnisse. */
    public static function export(array $scores): string {
        $liste = array_map(static fn(array $s) => ['titel' => $s['titel'], 'kurz' => $s['kurz']] + $s['daten'], array_values($scores));
        return (string)json_encode(['format' => self::FORMAT, 'version' => 1, 'hinweis' => 'Ohne Gewähr. Vor dem Einschalten Formeln, Grenzwerte und Wortlaut selbst prüfen.', 'scores' => $liste],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /**
     * Übernimmt Scores aus einer Datei: alles oder nichts. Übernommene Scores sind ausgeschaltet, bis jemand sie geprüft und eingeschaltet hat.
     * @return list<int> Nummern der neuen Scores
     */
    public static function import(mixed $d, string $wer): array {
        if (!is_array($d) || ($d['format'] ?? '') !== self::FORMAT) throw new \InvalidArgumentException('Das ist keine Score-Datei von Praxisherz.');
        if ((int)($d['version'] ?? 0) !== 1) throw new \InvalidArgumentException('Diese Score-Datei stammt aus einer neueren Fassung von Praxisherz. Bitte Praxisherz aktualisieren.');
        $liste = is_array($d['scores'] ?? null) ? array_values($d['scores']) : [];
        if (!$liste) throw new \InvalidArgumentException('Die Datei enthält keinen Score.');
        if (count($liste) > 200) throw new \InvalidArgumentException('Höchstens 200 Scores je Datei.');
        $vorhanden = array_map('mb_strtolower', array_column(self::alle(), 'titel'));
        $pdo = Speicher::pdo();
        $pdo->beginTransaction();
        try {
            $ids = [];
            foreach ($liste as $i => $s) {
                if (!is_array($s)) throw new \InvalidArgumentException('Score ' . ($i + 1) . ' ist nicht lesbar.');
                $titel = self::text($s['titel'] ?? '', 80);
                try {
                    $name = $titel;
                    for ($n = 2; in_array(mb_strtolower($name), $vorhanden, true) && $n < 50; $n++) $name = mb_substr($titel, 0, 74) . ' (' . $n . ')';
                    $ids[] = self::speichern(0, $name, (string)($s['kurz'] ?? ''), false, $s, $wer);
                    $vorhanden[] = mb_strtolower($name);
                } catch (\InvalidArgumentException $x) {
                    throw new \InvalidArgumentException(($titel !== '' ? '„' . $titel . '“' : 'Score ' . ($i + 1)) . ': ' . $x->getMessage());
                }
            }
            $pdo->commit();
            return $ids;
        } catch (\Throwable $x) {
            $pdo->rollBack();
            throw $x;
        }
    }

    // ---- Einstellungen -------------------------------------------------------------------------------------------------------

    /** @return array{verlauf_tage:int, angaben_tage:int, kuerzel:string} */
    public static function einstellungen(): array {
        $d = json_decode(Speicher::wert('score_einstellungen'), true);
        $d = is_array($d) ? $d : [];
        return ['verlauf_tage' => is_int($d['verlauf_tage'] ?? null) ? max(1, min(3650, $d['verlauf_tage'])) : 730,
            'angaben_tage' => is_int($d['angaben_tage'] ?? null) ? max(1, min(3650, $d['angaben_tage'])) : 180,
            'kuerzel' => is_string($d['kuerzel'] ?? null) && preg_match('/^[A-Za-z0-9ÄÖÜäöü]{1,10}$/Du', $d['kuerzel']) ? $d['kuerzel'] : 'SCORE'];
    }

    /** Ändert nur die mitgeschickten Angaben (sie stehen in drei Bereichen der Einstellungen: Aufbewahrung, Scores, Kürzel in T2med). */
    public static function einstellungenSpeichern(array $p): void {
        $o = self::einstellungen();
        foreach (['verlauf_tage' => 'Aufbewahrung des Verlaufs', 'angaben_tage' => 'Vorbelegen gemerkter Angaben'] as $n => $text) {
            if (!isset($p[$n])) continue;
            $w = trim((string)$p[$n]);
            if (!preg_match('/^\d{1,4}$/D', $w) || (int)$w < 1 || (int)$w > 3650) throw new \InvalidArgumentException($text . ': bitte 1 bis 3650 Tage.');
            $o[$n] = (int)$w;
        }
        if (isset($p['score_kuerzel'])) {
            $kuerzel = trim((string)$p['score_kuerzel']);
            if (!preg_match('/^[A-Za-z0-9ÄÖÜäöü]{1,10}$/Du', $kuerzel)) throw new \InvalidArgumentException('Kürzel für „Scores“: 1 bis 10 Buchstaben oder Ziffern.');
            $o['kuerzel'] = $kuerzel;
        }
        Speicher::setzen('score_einstellungen', (string)json_encode($o, JSON_UNESCAPED_UNICODE));
    }
}
