<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Anmeldung zur Lehrpraxis (Blockpraktikum, Famulatur, PJ) über einen Fragebogen: Eine Mehrfachauswahl mit dem Baustein-Feld
 * `quelle: lehrwochen` bekommt beim Anlegen der Einladung die freien Wochen aus dem Modul Personal als Antwortmöglichkeiten
 * (Austauschordner fragebogen_personal, `freie-wochen.json` – nur Montage, nie Namen). Nach dem Ausfüllen geht die Anmeldung als
 * `anmeldung/<kennung>.json` an Personal, das daraus eine Anfrage macht; die Praxis bestätigt dort. Format: docs/MODUL-SCHNITTSTELLE.md.
 */
final class Lehranmeldung {
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_personal';
    public const QUELLE = 'lehrwochen';
    public const MAX_WOCHEN = 60;
    /** Reihenfolge der Antworten der Frage `lpart` im Muster */
    public const ARTEN = ['block', 'famulatur', 'pj'];
    public const ZIELE_MAX = 1000;
    public static ?string $heute = null;   // nur Tests

    /** @return list<string> freie Wochen (Montage, JJJJ-MM-TT) ab heute, wie von Personal gemeldet; [] wenn nichts gemeldet ist */
    public static function wochen(): array {
        $d = json_decode((string)@file_get_contents(self::$austausch . '/freie-wochen.json'), true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_array($d['wochen'] ?? null)) return [];
        $heute = self::$heute ?? date('Y-m-d');
        $o = [];
        foreach ($d['wochen'] as $w) {
            if (is_string($w) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $w) && $w > $heute && date('N', (int)strtotime($w . ' 12:00:00')) === '1') $o[$w] = $w;
        }
        sort($o);
        return array_slice($o, 0, self::MAX_WOCHEN);
    }

    public static function wocheText(string $montag): string {
        $t = (int)strtotime($montag . ' 12:00:00');
        $fr = $t + 4 * 86400;
        return date('d.m.', $t) . '–' . date('d.m.Y', $fr) . ' (KW ' . (int)date('W', $t) . ')';
    }

    public static function hat(array $bogen): bool {
        foreach (is_array($bogen['bausteine'] ?? null) ? $bogen['bausteine'] : [] as $b) if (($b['quelle'] ?? '') === self::QUELLE) return true;
        return false;
    }

    /** Frage nach dem Namen: Die Praxis gibt beim Schicken nur die E-Mail-Adresse an, der Name kommt aus dem Bogen. */
    public const NAME_FRAGE = ['id' => 'lpname', 'typ' => 'text', 'frage' => 'Wie heißen Sie (Vor- und Nachname)?', 'hilfe' => '', 'pflicht' => true];

    public const ADRESSE_FRAGE = ['id' => 'lpadr', 'typ' => 'textlang', 'frage' => 'Wie lautet Ihre Anschrift?', 'hilfe' => 'Straße, Hausnummer, Postleitzahl und Ort', 'pflicht' => true];

    /** Gleich den Fragen im Muster (Test); „wenn“ verweist auf die Antwort Famulatur der Frage `lpart`. */
    public const FAMULATUR_FRAGE = ['id' => 'lpfamu', 'typ' => 'auswahl', 'frage' => 'Die wievielte Famulatur ist es?', 'pflicht' => true, 'kurz' => 'Famulatur', 'akte' => true,
        'optionen' => [['text' => 'die erste', 'punkte' => 0], ['text' => 'die zweite', 'punkte' => 0], ['text' => 'die dritte', 'punkte' => 0], ['text' => 'die vierte', 'punkte' => 0], ['text' => 'eine weitere', 'punkte' => 0]],
        'wenn' => ['id' => 'lpart', 'wert' => 1]];
    public const ZIELE_FRAGE = ['id' => 'lpziel', 'typ' => 'textlang', 'frage' => 'Was sind Ihre persönlichen Ziele für die Zeit bei uns?', 'hilfe' => 'Freiwillig. Zum Beispiel: Ultraschall üben, eigene Gespräche führen.',
        'pflicht' => false, 'kurz' => 'Ziele', 'akte' => true];

    /** Setzt die freien Wochen als Antwortmöglichkeiten ein (Bögen ohne solche Frage bleiben, wie sie sind). */
    public static function einsetzen(array $bogen): array {
        if (!self::hat($bogen)) return $bogen;
        // Ältere Fassungen des Musters kennen Name, Anschrift, wievielte Famulatur und Ziele noch nicht: ergänzen (Ziele und Famulatur hinter
        // Semester, Uni bzw. Art).
        $da = array_column($bogen['bausteine'], 'id');
        $nach = max(array_map(static fn($i) => (int)array_search($i, $da, true), array_intersect(['lpart', 'lpuni', 'lpsem'], $da)) ?: [-1]);
        if ($nach >= 0 && in_array('lpart', $da, true)) {
            array_splice($bogen['bausteine'], $nach + 1, 0, array_values(array_filter([self::FAMULATUR_FRAGE, self::ZIELE_FRAGE], static fn($f) => !in_array($f['id'], $da, true))));
        }
        if (!in_array('lpadr', $da, true)) array_unshift($bogen['bausteine'], self::ADRESSE_FRAGE);
        if (!in_array('lpname', $da, true)) array_unshift($bogen['bausteine'], self::NAME_FRAGE);
        $wochen = self::wochen();
        if (!$wochen) throw new \InvalidArgumentException(@is_file(self::$austausch . '/freie-wochen.json') ? 'Derzeit ist in der Lehrpraxis kein Zeitraum frei (Personal → Team → Lehrpraxis).'
            : 'Die freien Zeiträume der Lehrpraxis fehlen. Bitte einmal Personal → Team → Lehrpraxis öffnen.');
        foreach ($bogen['bausteine'] as &$b) {
            if (($b['quelle'] ?? '') !== self::QUELLE) continue;
            $b['optionen'] = array_map(static fn($w) => ['text' => self::wocheText($w), 'punkte' => 0, 'woche' => $w], $wochen);
            unset($b['sonstiges']);
        }
        unset($b);
        // Sprachfassungen kennen die eingesetzten Wochen nicht: deren Antworttexte für diese Frage entfernen
        foreach (is_array($bogen['sprachen'] ?? null) ? array_keys($bogen['sprachen']) : [] as $s) {
            foreach ($bogen['bausteine'] as $b) if (($b['quelle'] ?? '') === self::QUELLE) unset($bogen['sprachen'][$s][$b['id']]['optionen']);
        }
        return $bogen;
    }

    /** @return array{name:string,adresse:string,art:string,uni:string,semester:string,telefon:string,email:string,wochen:list<string>,notiz:string,famulatur:int,ziele:string}|null */
    public static function anmeldung(array $e, array $inhalt): ?array {
        $antworten = is_array($inhalt['antworten'] ?? null) ? $inhalt['antworten'] : [];
        $bausteine = is_array($e['bogen']['bausteine'] ?? null) ? $e['bogen']['bausteine'] : [];
        $wochen = null;
        $o = ['name' => (string)($e['name'] ?? ''), 'art' => '', 'uni' => '', 'semester' => '', 'telefon' => (string)($e['telefon'] ?? ''), 'email' => (string)($e['email'] ?? ''), 'notiz' => '', 'adresse' => '', 'famulatur' => 0, 'ziele' => ''];
        $tel = $mail = '';
        foreach ($bausteine as $b) {
            $w = $antworten[$b['id']] ?? null;
            if (($b['quelle'] ?? '') === self::QUELLE) {
                $wochen = [];
                foreach (is_array($w) ? $w : [] as $i) if (is_int($i) && is_string($b['optionen'][$i]['woche'] ?? null)) $wochen[] = $b['optionen'][$i]['woche'];
                continue;
            }
            if ($b['id'] === 'lpart' && is_int($w) && isset(self::ARTEN[$w])) $o['art'] = self::ARTEN[$w];
            if ($b['id'] === 'lpfamu' && is_int($w) && $w >= 0 && $w <= 4) $o['famulatur'] = $w + 1;   // 5 = eine weitere
            if (!is_string($w) || $w === '') continue;
            if ($b['id'] === 'lpname') $o['name'] = mb_substr(trim($w), 0, 80);
            if ($b['id'] === 'lpadr') $o['adresse'] = mb_substr(trim(str_replace("\r", '', $w)), 0, 200);
            if ($b['id'] === 'lpuni') $o['uni'] = mb_substr($w, 0, 120);
            if ($b['id'] === 'lpsem') $o['semester'] = mb_substr($w, 0, 40);
            if ($b['id'] === 'lpziel') $o['ziele'] = mb_substr(trim(str_replace("\r", '', $w)), 0, self::ZIELE_MAX);
            if ($b['id'] === 'lpnotiz') $o['notiz'] = mb_substr($w, 0, 600);
            if ($b['typ'] === 'telefon' && $tel === '') $tel = $w;
            if ($b['typ'] === 'email' && $mail === '') $mail = $w;
        }
        if ($wochen === null || $o['name'] === '') return null;
        if ($tel !== '') $o['telefon'] = $tel;
        if ($mail !== '') $o['email'] = $mail;
        if ($o['art'] !== 'famulatur') $o['famulatur'] = 0;
        sort($wochen);
        return $o + ['wochen' => array_values(array_unique($wochen))];
    }

    /** Im Bogen angegebener Name ('' ohne Antwort). */
    public static function name(array $e, array $inhalt): string {
        $w = $inhalt['antworten']['lpname'] ?? null;
        return is_string($w) && self::hat($e['bogen']) ? mb_substr(trim($w), 0, 80) : '';
    }

    /** Anmeldung an Personal geben. false: kein solcher Bogen, Personal nicht installiert oder Schreiben misslungen. */
    public static function melden(array $e, array $inhalt): bool {
        $a = self::anmeldung($e, $inhalt);
        if ($a === null || !@is_dir(self::$austausch)) return false;
        $ordner = self::$austausch . '/anmeldung';
        if (!is_dir($ordner) && !@mkdir($ordner, 0770) && !is_dir($ordner)) return false;
        @chmod($ordner, 0770);
        $datei = $ordner . '/' . substr(hash('sha256', (string)$e['id']), 0, 16) . '.json';
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, (string)json_encode(['format' => 1, 'zeit' => time()] + $a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) return false;
        @chmod($tmp, 0660);
        if (!@rename($tmp, $datei)) return false;
        Speicher::setzen('lehr_uebergeben', (string)json_encode([(string)$e['id'] => time()] + self::uebergeben()));
        return true;
    }

    /** Kopie hier so viele Tage nach der Übergabe löschen (die Fristen für die Anmeldung selbst führt Personal). */
    public const KOPIE_TAGE = 30;
    /** Bögen ohne vermerkte Übergabe (vor dieser Fassung ausgefüllt), wenn es das Modul Personal gibt. */
    public const OHNE_VERMERK_TAGE = 365;

    public static function personalDa(): bool { return @is_dir(self::$austausch); }

    /** @return array<string,int> Kennung der Einladung → Zeit der Übergabe an Personal */
    private static function uebergeben(): array {
        $d = json_decode(Speicher::wert('lehr_uebergeben'), true);
        return is_array($d) ? array_filter($d, 'is_int') : [];
    }

    /**
     * Ausgefüllte Anmeldungen löschen, die Personal übernommen hat: Sonst bliebe hier eine Kopie über die Löschfristen von Personal hinaus.
     * Liegt die Übergabedatei noch (Personal hat sie nicht abgeholt) oder fehlt Personal, bleibt der Bogen. @return int Zahl
     */
    public static function aufraeumen(int $jetzt): int {
        if (!@is_dir(self::$austausch)) return 0;
        $zeiten = self::uebergeben();
        $n = 0;
        $st = Speicher::pdo()->prepare("SELECT id, bogen, ausgefuellt FROM einladungen WHERE status IN ('ausgefuellt', 'abgelegt') AND ausgefuellt > 0 AND ausgefuellt < ? AND bogen LIKE '%lehrwochen%' AND " . Warnzeichen::loeschbar($jetzt));
        $st->execute([$jetzt - self::KOPIE_TAGE * 86400]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $e) {
            $bogen = json_decode((string)$e['bogen'], true);
            if (!is_array($bogen) || !self::hat($bogen)) continue;
            $ab = isset($zeiten[$e['id']]) ? $zeiten[$e['id']] + self::KOPIE_TAGE * 86400 : (int)$e['ausgefuellt'] + self::OHNE_VERMERK_TAGE * 86400;
            if ($ab >= $jetzt || @is_file(self::$austausch . '/anmeldung/' . substr(hash('sha256', (string)$e['id']), 0, 16) . '.json')) continue;
            Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$e['id']]);
            $n++;
        }
        $da = array_flip(Speicher::pdo()->query('SELECT id FROM einladungen')->fetchAll(\PDO::FETCH_COLUMN));
        if ($rest = array_diff_key($zeiten, $da)) Speicher::setzen('lehr_uebergeben', (string)json_encode((object)array_diff_key($zeiten, $rest)));
        return $n;
    }
}
