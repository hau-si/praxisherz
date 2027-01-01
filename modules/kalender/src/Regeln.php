<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Regeln je Patient: für wen eine Terminart gedacht ist (bekannt, Versicherung, Alter), wie viele je Quartal, ab wann das Team jemanden wegen verpasster Termine ansprechen soll, und eine befristete
 * Online-Sperre. Alles ist ab Werk aus und nur ein Hinweis für das Team; von selbst wird nichts abgewiesen oder abgesagt. Wer selbst
 * bucht, bekommt immer dieselbe Antwort, sonst ließe sich ausprobieren, wer hier Patient ist. Dringende Terminarten (Akuttermin) sind immer ausgenommen.
 * Für welche Versicherung eine Terminart ist und ob sie Erst- und Zweitbesuch unterscheidet, darf die Homepage den Patienten fragen (Klasse Besuch); verglichen wird seine Angabe nur für das Team.
 * Eine Sperre braucht eine abgeschlossene Rückfrage beim Patienten; das erzwingt auch die Datenbank (sperren_nur_nach_rueckfrage).
 */
final class Regeln {
    public const VERSICHERUNG = ['privat' => 'Privat', 'hzv' => 'HZV', 'gesetzlich' => 'Gesetzlich', 'unbekannt' => 'Nicht hinterlegt'];
    /** Monate, die eine Sperre dauern darf; die erste ist die Vorgabe */
    public const MONATE = [3 => '3 Monate', 1 => '1 Monat', 6 => '6 Monate', 12 => '12 Monate'];
    private const LEER = ['bekannt' => 0, 'versicherung' => [], 'alter_von' => null, 'alter_bis' => null];

    // ---- Für wen ist diese Terminart? -------------------------------------------------------------------------------

    /** @return array{bekannt:int, versicherung:list<string>, alter_von:?int, alter_bis:?int, grenzen:array<string,int>} */
    public static function fuer(array $art): array {
        $w = array_intersect_key((array)json_decode((string)($art['fuer_wen'] ?? '{}'), true), self::LEER) + self::LEER;
        $w['grenzen'] = array_map('intval', array_column(Speicher::zeilen('SELECT versicherung, je_quartal FROM grenzen WHERE terminart = ? AND je_quartal > 0', [$art['kennung']]), 'je_quartal', 'versicherung'));
        return $w;
    }

    public static function speichern(string $art, array $in): void {
        $a = Terminarten::eine($art);
        if (!$a || (int)$a['dringend']) throw new \InvalidArgumentException('Für dringende Termine gibt es keine Regeln.');
        $alter = static function (string $f) use ($in): ?int {
            $w = is_scalar($in[$f] ?? null) ? trim((string)$in[$f]) : '';
            if ($w === '') return null;
            return ctype_digit($w) && (int)$w <= 120 ? (int)$w : throw new \InvalidArgumentException('Alter: bitte 0 bis 120 Jahre oder leer lassen.');
        };
        [$von, $bis] = [$alter('alter_von'), $alter('alter_bis')];
        if ($von !== null && $bis !== null && $von > $bis) throw new \InvalidArgumentException('Alter: „von“ ist größer als „bis“.');
        $v = array_values(array_intersect(['privat', 'hzv', 'gesetzlich'], is_array($in['versicherung'] ?? null) ? $in['versicherung'] : []));
        $g = [];
        foreach (self::VERSICHERUNG as $x => $name) {
            $w = is_scalar($in['grenze'][$x] ?? null) ? trim((string)$in['grenze'][$x]) : '';
            if ($w !== '' && (!ctype_digit($w) || (int)$w > 99)) throw new \InvalidArgumentException('Höchstens je Quartal: bitte 1 bis 99 oder leer lassen.');
            $g[$x] = (int)$w;
        }
        // Neue Patienten, Erst- und Zweitbesuch: nur, wenn das Formular die Felder kennt
        $besuch = Besuch::lesen($in); $neu = array_key_exists('besuch', $in) ? (int)!empty($in['neu']) : null;
        if ($neu && !empty($in['bekannt'])) throw new \InvalidArgumentException('Bitte nur eines wählen: für neue oder nur für bekannte Patienten.');
        Speicher::schreiben(static function () use ($art, $in, $von, $bis, $v, $g, $besuch, $neu): void {
            if ($neu !== null) Speicher::tun('UPDATE terminarten SET neu = CAST(? AS INTEGER), besuch = ?, zweit_ab = CAST(? AS INTEGER), zweit_wen = ? WHERE kennung = ?', [$neu, $besuch['besuch'], $besuch['zweit_ab'], $besuch['zweit_wen'], $art]);
            Speicher::tun('UPDATE terminarten SET fuer_wen = ? WHERE kennung = ?', [json_encode(['bekannt' => (int)!empty($in['bekannt']), 'versicherung' => count($v) === 3 ? [] : $v, 'alter_von' => $von, 'alter_bis' => $bis]), $art]);
            Speicher::tun('DELETE FROM grenzen WHERE terminart = ?', [$art]);
            foreach ($g as $x => $n) if ($n) Speicher::tun('INSERT INTO grenzen(terminart, versicherung, je_quartal) VALUES(?, ?, ?)', [$art, $x, $n]);
        });
    }

    /** Kurz für die Liste der Einstellungen */
    public static function wert(array $art): string {
        $w = self::fuer($art);
        $alter = $w['alter_von'] !== null && $w['alter_bis'] !== null ? $w['alter_von'] . ' bis ' . $w['alter_bis'] . ' Jahre' : ($w['alter_von'] !== null ? 'ab ' . $w['alter_von'] . ' Jahren' : ($w['alter_bis'] !== null ? 'bis ' . $w['alter_bis'] . ' Jahre' : ''));
        return implode(', ', array_filter([(int)($art['neu'] ?? 0) ? 'neue Patienten' : '', $w['bekannt'] ? 'bekannte Patienten' : '', implode(' und ', array_map(static fn(string $v): string => self::VERSICHERUNG[$v], $w['versicherung'])), $alter, $w['grenzen'] ? 'Höchstzahl je Quartal' : '', isset($art['besuch']) ? Besuch::wert($art) : ''])) ?: 'alle';
    }

    /** Erster und letzter Tag des Quartals. @return array{0:string, 1:string} */
    public static function quartal(string $tag): array {
        $m = intdiv((int)substr($tag, 5, 2) - 1, 3) * 3 + 1;
        $von = substr($tag, 0, 5) . sprintf('%02d', $m) . '-01';
        return [$von, Zeit::plus($m === 10 ? ((int)substr($tag, 0, 4) + 1) . '-01-01' : substr($tag, 0, 5) . sprintf('%02d', $m + 3) . '-01', -1)];
    }

    /** Termine dieser Terminart im Quartal: was noch im Kalender steht und was die Pflege beim Löschen gemerkt hat. Abgesagt, verlegt und nicht erschienen zählt nicht. $ohne = Termin, der nicht mitzählt */
    public static function imQuartal(\PraxisherzModul $k, array $patient, string $art, string $tag, int $ohne = 0): int {
        $p = Termine::personenVon($k, $patient);
        if (!$p) return 0;
        [$von, $bis] = self::quartal($tag); $j = json_encode($p);
        return Speicher::zahl("SELECT COUNT(*) FROM termine WHERE person IN (SELECT value FROM json_each(?)) AND terminart = ? AND tag BETWEEN ? AND ? AND stand IN ('vorgemerkt', 'gebucht', 'da', 'fertig') AND id <> CAST(? AS INTEGER)", [$j, $art, $von, $bis, $ohne])
            + Speicher::zahl("SELECT COUNT(*) FROM zaehler WHERE person IN (SELECT value FROM json_each(?)) AND terminart = ? AND tag BETWEEN ? AND ? AND was = 'termin'", [$j, $art, $von, $bis]);
    }

    /**
     * Was das Team vor oder nach der Vergabe wissen sollte, als ganze Sätze; [] = nichts. $tag = Tag des Termins ('' = noch keiner, dann heute), $ohne = der Termin selbst, $laut = Angaben des Patienten dazu (Besuch::angabe).
     * @return list<string>
     */
    public static function hinweise(\PraxisherzModul $k, array $patient, string $art, string $tag = '', int $ohne = 0, array $laut = []): array {
        $a = Terminarten::eine($art);
        if (!$a || (int)$a['dringend']) return [];
        $o = [];
        if ($s = self::gesperrt($k, $patient)) $o[] = 'Online-Sperre bis ' . Zeit::kurz($s['bis']) . substr($s['bis'], 0, 4) . '.';
        $w = self::fuer($a); $gewaehlt = $tag !== ''; $tag = $tag ?: Zeit::heute();
        if ($gewaehlt) array_push($o, ...Besuch::hinweise($k, $a, $patient, $tag, $ohne, $laut, $ohne ? Zeit::tagVon(Speicher::zahl('SELECT vereinbart FROM termine WHERE id = ?', [$ohne]) ?: Zeit::jetzt()) : Zeit::heute()));
        if (!$w['bekannt'] && !$w['versicherung'] && $w['alter_von'] === null && $w['alter_bis'] === null && !$w['grenzen']) return $o;
        $e = Kontakt::eintrag($patient); $v = (string)($e['versicherung'] ?? '');
        if ($w['bekannt'] && $e === null) $o[] = 'Diese Terminart ist nur für bekannte Patienten. Er steht so nicht im Verzeichnis.';
        if ($w['versicherung'] && $e !== null && !in_array($v, $w['versicherung'], true)) $o[] = $v === '' ? 'Versicherung ist nicht hinterlegt. Bitte klären.' : 'Diese Terminart ist für ' . implode(' und ', array_map(static fn(string $x): string => self::VERSICHERUNG[$x], $w['versicherung'])) . '. Hinterlegt ist ' . (self::VERSICHERUNG[$v] ?? $v) . '.';
        $geb = (string)($patient['geburtsdatum'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) && ($w['alter_von'] !== null || $w['alter_bis'] !== null)) {
            $alter = (int)substr($tag, 0, 4) - (int)substr($geb, 0, 4) - (substr($tag, 5) < substr($geb, 5) ? 1 : 0);
            if (($w['alter_von'] !== null && $alter < $w['alter_von']) || ($w['alter_bis'] !== null && $alter > $w['alter_bis'])) $o[] = 'Alter passt nicht: ' . $alter . ' Jahre, gedacht ' . ($w['alter_von'] !== null ? 'ab ' . $w['alter_von'] : '') . ($w['alter_bis'] !== null ? ($w['alter_von'] !== null ? ' ' : '') . 'bis ' . $w['alter_bis'] : '') . '.';
        }
        $g = $w['grenzen'][isset(self::VERSICHERUNG[$v]) ? $v : 'unbekannt'] ?? 0;
        if ($g && ($n = self::imQuartal($k, $patient, $art, $tag, $ohne) + 1) > $g) $o[] = 'Das ' . ($ohne ? 'ist' : 'wäre') . ' der ' . $n . '. Termin in diesem Quartal, vorgesehen ' . ($g === 1 ? 'ist einer' : 'sind ' . $g) . '.';
        return $o;
    }

    /** Nach einer Buchung auf der Homepage oder der Zuordnung am Telefon: Passt etwas nicht, steht der Termin unter „Bitte klären“. Nach außen ändert sich nichts. */
    public static function gebucht(\PraxisherzModul $k, int $termin): void {
        $t = Termine::eins($k, $termin);
        if ($t && self::hinweise($k, $t['patient'], (string)$t['terminart'], (string)$t['tag'], $termin, $t['laut'])) Klaeren::melden('regel', $termin);
    }

    /** Vor dem Löschen alter Termine: Wo eine Höchstzahl je Quartal gilt oder eine Terminart Erst- und Zweitbesuch unterscheidet, bleibt die Zahl bis zum Ende des Quartals. $alt = Abfrage der Termine, die gleich gelöscht werden */
    public static function merken(string $alt, array $grenze): void {
        Speicher::tun("DELETE FROM zaehler WHERE was = 'termin' AND tag < ?", [self::quartal(Zeit::heute())[0]]);
        Speicher::tun("INSERT OR IGNORE INTO zaehler(person, tag, was, terminart, termin_kennung) SELECT person, tag, 'termin', terminart, kennung FROM termine WHERE id IN ($alt) AND person IS NOT NULL AND tag >= ?
            AND ((stand IN ('gebucht', 'da', 'fertig') AND terminart IN (SELECT terminart FROM grenzen WHERE je_quartal > 0)) OR (stand IN ('da', 'fertig') AND EXISTS (SELECT 1 FROM terminarten WHERE besuch <> '' OR zweit_ab <> 0)))", [...$grenze, self::quartal(Zeit::heute())[0]]);
    }

    // ---- Bitte ansprechen -------------------------------------------------------------------------------------------

    /** Ab so vielen soll das Team ihn ansprechen; 0 = nie. @return array{nicht:int, kurz:int} */
    public static function schwellen(): array { return ['nicht' => (int)Speicher::wert('schwelle_nicht'), 'kurz' => (int)Speicher::wert('schwelle_kurz')]; }

    public static function schwellenSpeichern(array $in): void {
        foreach (['nicht', 'kurz'] as $f) {
            $w = is_scalar($in[$f] ?? null) ? trim((string)$in[$f]) : '';
            if ($w !== '' && (!ctype_digit($w) || (int)$w > 20)) throw new \InvalidArgumentException('Bitte 1 bis 20 eintragen oder leer lassen.');
            Speicher::setzen('schwelle_' . $f, (string)(int)$w);
        }
    }

    /**
     * Wer hat eine Schwelle erreicht und wurde seitdem nicht angesprochen? Nur, solange gezählt wird. Es zählt, was nach dem letzten Gespräch dazukam.
     * @return list<array{person:int, nicht:int, kurz:int}>
     */
    public static function ansprechen(): array {
        $s = self::schwellen();
        if (!Zaehler::an() || !array_filter($s)) return [];
        $seit = array_map(static fn(mixed $x): string => Zeit::tagVon((int)$x), array_column(Speicher::zeilen("SELECT person, MAX(zeit) AS zeit FROM rueckfragen WHERE stand = 'fertig' GROUP BY person"), 'zeit', 'person'));
        $o = [];
        foreach (Speicher::zeilen("SELECT person, tag, was FROM zaehler WHERE was <> 'termin' ORDER BY tag DESC, id DESC") as $z) {
            $p = (int)$z['person'];
            if ($z['tag'] <= ($seit[$p] ?? '')) continue;
            $o[$p] ??= ['person' => $p, 'nicht' => 0, 'kurz' => 0];
            if (isset(Zaehler::WAS[$z['was']])) $o[$p][$z['was'] === 'nicht_erschienen' ? 'nicht' : 'kurz']++;
        }
        return array_values(array_filter($o, static fn(array $z): bool => ($s['nicht'] && $z['nicht'] >= $s['nicht']) || ($s['kurz'] && $z['kurz'] >= $s['kurz'])));
    }

    /** Das Gespräch ist geführt. $sperren = Ergebnis „online sperren“ (Recht sperren, Begründung, Monate). @return int Nummer der Sperre, 0 = keine */
    public static function gesprochen(\PraxisherzModul $k, int $person, array $in, string $wer, bool $sperren): int {
        if (!Speicher::zahl('SELECT COUNT(*) FROM personen WHERE id = ?', [$person])) throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        if (empty($in['gesprochen'])) throw new \InvalidArgumentException('Bitte erst mit dem Patienten sprechen und das ankreuzen.');
        $text = is_string($in['begruendung'] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', $in['begruendung'])) : '';
        $monate = is_scalar($in['monate'] ?? null) ? (int)$in['monate'] : 0;
        if ($sperren && mb_strlen($text) < 10) throw new \InvalidArgumentException('Bitte eine Begründung mit mindestens zehn Zeichen eintragen.');
        if ($sperren && !isset(self::MONATE[$monate])) throw new \InvalidArgumentException('Bitte die Dauer wählen.');
        return Speicher::schreiben(static function () use ($k, $person, $wer, $sperren, $text, $monate): int {
            $wer = mb_substr($wer, 0, 120) ?: 'Praxis';
            Speicher::tun("INSERT INTO rueckfragen(person, grund, seit, stand, weg, ergebnis, wer, zeit) VALUES(?, 'verpasst', ?, 'fertig', 'gespraech', ?, ?, ?)", [$person, Zeit::jetzt(), $sperren ? 'sperren' : 'gut', $wer, Zeit::jetzt()]);
            if (!$sperren) return 0;
            $r = (int)Speicher::pdo()->lastInsertId();
            Speicher::tun('UPDATE sperren SET aufgehoben = ?, aufgehoben_wer = ? WHERE person = ? AND aufgehoben IS NULL', [Zeit::jetzt(), $wer, $person]);      // die neue ersetzt eine laufende
            $bis = (string)Speicher::zeile("SELECT date(?, '+' || CAST(? AS INTEGER) || ' months') AS d", [Zeit::heute(), $monate])['d'];
            Speicher::tun('INSERT INTO sperren(person, rueckfrage, von, bis, begruendung, wer) VALUES(?, ?, ?, ?, ?, ?)', [$person, $r, Zeit::heute(), $bis, $k->verschluesseln($text, 'termin'), $wer]);
            return (int)Speicher::pdo()->lastInsertId();
        });
    }

    // ---- Online-Sperre ----------------------------------------------------------------------------------------------

    /** Laufende Sperre dieses Patienten, null = keine. @return array{id:int, bis:string}|null */
    public static function gesperrt(\PraxisherzModul $k, array $patient): ?array {
        if (!Speicher::zahl('SELECT COUNT(*) FROM sperren WHERE aufgehoben IS NULL AND bis > ?', [Zeit::heute()]) || !($p = Termine::personenVon($k, $patient))) return null;
        $z = Speicher::zeile('SELECT id, bis FROM sperren WHERE person IN (SELECT value FROM json_each(?)) AND aufgehoben IS NULL AND bis > ? ORDER BY bis DESC LIMIT 1', [json_encode($p), Zeit::heute()]);
        return $z ? ['id' => (int)$z['id'], 'bis' => (string)$z['bis']] : null;
    }

    /** Alle laufenden. @return list<array{id:int, name:string, geburtsdatum:string, bis:string, begruendung:string, wer:string}> */
    public static function sperren(\PraxisherzModul $k): array {
        return array_map(static function (array $z) use ($k): array {
            $p = Termine::patientVon($k, (int)$z['person']);
            return ['id' => (int)$z['id'], 'name' => trim($p['vorname'] . ' ' . $p['nachname']), 'geburtsdatum' => (string)$p['geburtsdatum'], 'bis' => (string)$z['bis'], 'begruendung' => (string)$k->entschluesseln((string)$z['begruendung'], 'termin'), 'wer' => (string)$z['wer']];
        }, Speicher::zeilen('SELECT * FROM sperren WHERE aufgehoben IS NULL AND bis > ? ORDER BY bis, id', [Zeit::heute()]));
    }

    public static function aufheben(int $id, string $wer): void { Speicher::tun('UPDATE sperren SET aufgehoben = ?, aufgehoben_wer = ? WHERE id = ? AND aufgehoben IS NULL', [Zeit::jetzt(), mb_substr($wer, 0, 120), $id]); }

    /** Stündliche Pflege: Sperren und Gespräche nach der Löschfrist (ab ihrem Ende) löschen. */
    public static function loeschen(): void {
        if (($alt = kal_modul()->fristen()->tag('sperren', null, Zeit::jetzt())) === null) return;
        $punkt = (int)Zeit::punkt($alt, 0);
        Speicher::tun('DELETE FROM sperren WHERE bis < ? OR (aufgehoben IS NOT NULL AND aufgehoben < CAST(? AS INTEGER))', [$alt, $punkt]);
        Speicher::tun('DELETE FROM rueckfragen WHERE zeit < CAST(? AS INTEGER) AND id NOT IN (SELECT rueckfrage FROM sperren)', [$punkt]);
    }
}
