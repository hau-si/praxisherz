<?php
declare(strict_types=1);
namespace PraxisherzKalender;

use Praxisherz\Core\Verzeichnis;

/**
 * Terminerinnerung: wann, an wen und mit welchem Text (Dienst praxisherz-kalender-erinnern, alle fünf Minuten). Vorgabe aus. Erinnert wird nur, wer dem im Verzeichnis zugestimmt hat,
 * und nur an seine hinterlegte Nummer oder Adresse. Jede Erinnerung wird erst beansprucht (Tabelle erinnerungen, einmal je Termin und Stufe) und dann abgelegt: Bricht es dazwischen
 * ab, fehlt sie, aber nie geht eine zweimal hinaus. lage() ist die einzige Stelle, die entscheidet; Dienst, Tagesliste, Vergeben und die Zahlen in den Einstellungen benutzen sie.
 */
final class Erinnerung {
    /** Auswahl „Wann?“: Wert → [Tage vorher, Text]. Eine Stufe = so viele Tage vorher */
    public const TAGE = ['1' => [[1], '1 Tag vorher'], '2' => [[2], '2 Tage vorher'], '7' => [[7, 1], '1 Woche und 1 Tag vorher']];
    public const WEGE = ['sms' => 'SMS, sonst E-Mail', 'mail' => 'E-Mail, sonst SMS'];
    public const UHR = [8, 18];
    /** Verschickt wird nur in diesen Stunden. */
    private const NACHTRUHE = [8, 20];
    /** So lange nach dem Vergeben kommt keine Erinnerung: Die Bestätigung war gerade erst da. */
    private const KURZ = 86400;
    /** Nachgeholt wird bis so lange nach dem Zeitpunkt und bis so lange vor dem Termin. */
    private const NACHHOLEN = 86400;
    private const VORHER = 10800;
    /** Je Lauf höchstens so viele: Von den SMS einer Stunde bleiben genug für Bestätigungen. */
    private const JE_LAUF = 2;
    /** Beansprucht, aber nie im Ausgang angekommen (abgestürzt) */
    private const HAENGT = 600;
    /** So viele SMS gehen in einer Stunde höchstens hinaus, bevor Erinnerungen warten; die Basis verschickt 60 je Modul, der Rest scheitert dort. */
    private const JE_STUNDE = 40;
    /** Aus dem Ausgang zurückgeholt (meldung). Ging sie nicht doch gerade hinaus, verschwindet die Zeile nach so vielen Sekunden, und die Erinnerung ist wieder offen. */
    private const ZURUECK = 'zurückgeholt';
    private const SICHER_WEG = 180;

    // Gründe, warum es keine Erinnerung gibt; so stehen sie am Termin
    public const FRAGE = 'noch nicht zugestimmt';
    public const NEIN = 'möchte keine';
    public const OHNE = 'keine hinterlegte Handynummer oder E-Mail';
    public const FREMD = 'Nummer gehört auch jemand anderem';
    public const ANDERE = 'am Termin steht eine andere Handynummer';
    public const KEINE_SMS = 'möchte keine SMS';
    public const KURZFRISTIG = 'Termin war kurzfristig';
    public const SPAET = 'war dafür zu spät';
    public const SICHERUNG = 'war fällig, als die Daten aus einer Sicherung kamen';
    public const ZU = 'Praxis hat dann geschlossen';
    public const UNSICHER = 'hat beim Buchen nicht zugestimmt';
    public const KLAEREN = 'Termin ist noch zu klären';

    /** Schalter „Patienten automatisch an Termine erinnern“; Vorgabe aus */
    public static function an(): bool { return Speicher::wert('erinnern_an') === '1'; }
    public static function wahl(): string { return isset(self::TAGE[$w = Speicher::wert('erinnern_tage', '1')]) ? (string)$w : '1'; }
    public static function uhr(): int { return max(self::UHR[0], min(self::UHR[1], (int)Speicher::wert('erinnern_uhr', '10'))); }
    public static function weg(): string { return Speicher::wert('erinnern_weg') === 'mail' ? 'mail' : 'sms'; }

    /** Tage vorher, an denen Termine dieser Terminart erinnert werden; [] = sie macht nicht mit. @return list<int> */
    public static function stufen(?array $art): array {
        $t = json_decode((string)($art['erinnerung'] ?? ''), true);
        return array_values(array_filter(is_array($t) ? $t : [], static fn(mixed $x): bool => is_int($x) && $x > 0 && $x < 30));
    }

    /** Wird an Termine dieser Art erinnert, fragt das Buchungsformular danach (Feld „erinnern“ in soll.json): so viele Tage vorher, [] = nicht fragen. @return array{}|array{erinnern:int} */
    public static function fuerHomepage(array $art): array { return self::an() && ($s = self::stufen($art)) ? ['erinnern' => min($s)] : []; }

    /** Marke für den Dienst: Ohne sie läuft er gar nicht erst an. */
    public static function marke(): string { return Speicher::$data . '/erinnern.an'; }
    public static function markeSetzen(): void { if (self::an()) { if (!is_file(self::marke())) @file_put_contents(self::marke(), "1\n"); } else @unlink(self::marke()); }

    /** „Terminerinnerung“ speichern: an, tage (1|2|7), uhr, weg, arten (Kennungen). @return bool wurde gerade eingeschaltet */
    public static function speichern(\PraxisherzModul $k, array $in): bool {
        $an = !empty($in['an']); $war = self::an();
        $tage = is_scalar($in['tage'] ?? null) ? (string)$in['tage'] : '';
        $uhr = is_scalar($in['uhr'] ?? null) ? trim((string)$in['uhr']) : '';
        if (!isset(self::TAGE[$tage]) || !isset(self::WEGE[is_string($in['weg'] ?? null) ? $in['weg'] : ''])) throw new \InvalidArgumentException('Bitte auswählen, wann und wie erinnert wird.');
        if (!ctype_digit($uhr) || (int)$uhr < self::UHR[0] || (int)$uhr > self::UHR[1]) throw new \InvalidArgumentException('Uhrzeit: bitte eine volle Stunde von ' . self::UHR[0] . ' bis ' . self::UHR[1] . '.');
        $arten = array_filter(is_array($in['arten'] ?? null) ? $in['arten'] : [], 'is_string');
        if ($an && !$war && !self::bereit($k)) throw new \InvalidArgumentException('Bitte zuerst SMS oder E-Mail einrichten.');
        if ($an && !array_filter(Terminarten::liste(), static fn(array $a): bool => in_array($a['kennung'], $arten, true))) throw new \InvalidArgumentException('Bitte mindestens eine Terminart auswählen.');
        Speicher::schreiben(static function () use ($an, $tage, $uhr, $in, $arten): void {
            foreach (['erinnern_an' => $an ? '1' : '0', 'erinnern_tage' => $tage, 'erinnern_uhr' => (string)(int)$uhr, 'erinnern_weg' => $in['weg']] as $n => $w) Speicher::setzen($n, $w);
            foreach (Terminarten::liste() as $a) Speicher::tun('UPDATE terminarten SET erinnerung = ? WHERE kennung = ?', [json_encode(in_array($a['kennung'], $arten, true) ? self::TAGE[$tage][0] : []), $a['kennung']]);
        });
        self::markeSetzen();
        return $an && !$war;
    }

    /** Kann die Basis überhaupt etwas verschicken? */
    public static function bereit(\PraxisherzModul $k): bool { $n = $k->nachrichtenBereit(); return $n['sms'] || $n['mail']; }

    // ---- Wer, wann, wie ---------------------------------------------------------------------------------------------

    /** Zeitpunkt einer Stufe: Kalendertage vorher zur eingestellten Uhrzeit. */
    private static function zeitpunkt(string $tag, int $stufe, int $uhr): int { return (int)Zeit::punkt(Zeit::plus($tag, -$stufe), $uhr * 60); }

    /**
     * Was wird aus den Stufen dieses Termins? $t = Zeile mit id, tag, beginn, vereinbart. @param list<int> $stufen
     * @return array{stufe:int, ab:int, bis:int, grund:string} stufe = die nächste, die noch kommt (0 = keine, dann grund)
     */
    private static function plan(array $t, array $stufen, int $uhr, array $schon): array {
        $grund = self::KURZFRISTIG;
        $halt = Sicherungshalt::faellig();
        rsort($stufen);
        foreach ($stufen as $s) {
            $ab = self::zeitpunkt((string)$t['tag'], $s, $uhr);
            $bis = min($ab + self::NACHHOLEN, (int)$t['beginn'] - self::VORHER);
            if (isset($schon[$s]) || $ab < (int)$t['vereinbart'] + self::KURZ) continue;
            if ($ab <= $halt) { $grund = self::SICHERUNG; continue; }                                    // ging vielleicht schon hinaus: nie noch einmal, nie gesammelt nachholen
            if (Zeit::jetzt() <= $bis) return ['stufe' => $s, 'ab' => $ab, 'bis' => $bis, 'grund' => ''];
            $grund = self::SPAET;
        }
        return ['stufe' => 0, 'ab' => 0, 'bis' => 0, 'grund' => $grund];
    }

    /**
     * Darf dieser Patient erinnert werden, und wohin? null = zurzeit nicht zu beantworten (Verzeichnis oder Verbindung fehlt): Dann wird nichts beansprucht.
     * @param array<string,mixed> $t Termine::eins(), dazu sicher @return array{weg:string, an:string, grund:string, frage:bool}|null frage = ein Klick des Teams vermerkt die Zustimmung
     * $egal = Gäbe es einen Weg, wenn er zustimmte? (Erinnerungsanruf: angerufen wird nur, wer keinen hat)
     */
    public static function wohin(\PraxisherzModul $k, array $t, bool $egal = false): ?array {
        $nein = static fn(string $grund, bool $frage = false): array => ['weg' => '', 'an' => '', 'grund' => $grund, 'frage' => $frage];
        $bereit = $k->nachrichtenBereit();
        if ((!$bereit['sms'] && !$bereit['mail']) || \PraxisherzPatienten::verzeichnis() === null) return null;
        // Steht er unter „Termine klären“ (geschlossen, andere Zeiten an dem Tag, Arzt nicht da)? Eine Erinnerung schickte den Patienten vielleicht vor verschlossene Türen
        if (isset($t['id']) && ($frage = Termine::offeneFrage($k, (int)$t['id'])) !== '') return $nein($frage === 'zu' ? self::ZU : self::KLAEREN);
        $e = Kontakt::eintrag($t['patient']);
        // Beim Buchen gefragt: Die Antwort gilt für diesen Termin, auch wenn noch nicht feststeht, wer das ist. „Ja“ geht wie die Bestätigung an die Nummer, die er dort angegeben hat.
        $selbst = Termine::selbstGebucht($t) ? (string)($t['erinnern'] ?? '') : '';
        if ($selbst === 'nein') return $nein(self::NEIN);
        if ($selbst === 'ja' && $t['handy'] !== '') return $bereit['sms'] ? ['weg' => 'sms', 'an' => (string)$t['handy'], 'grund' => '', 'frage' => false] : $nein(self::OHNE);
        if (self::vomPatienten($t) && empty($t['sicher'])) return $nein(self::UNSICHER);
        if (!$e) return $nein(self::OHNE);
        $ja = (string)($e['einw_erinnerung'] ?? '');
        if ($ja === 'nein') return $nein(self::NEIN);
        if ($ja !== 'ja' && !$egal) return $nein(self::FRAGE, self::fragen($e));
        $grund = self::OHNE;
        foreach (self::weg() === 'mail' ? ['mail', 'sms'] : ['sms', 'mail'] as $weg) {
            if (!$bereit[$weg]) continue;
            if ($weg === 'mail') { if (($m = Kontakt::mail($t))['mail'] !== '') return ['weg' => 'mail', 'an' => $m['mail'], 'grund' => '', 'frage' => false]; continue; }
            // Kam die Nummer am Termin aus dem Verzeichnis, gilt die, die jetzt dort steht
            $s = Kontakt::sms($t['handy'] !== '' && ($t['handy_von'] !== 'verzeichnis' || \PraxisherzPatienten::seine($e, $t['handy'])) ? $t : ['handy' => (string)Verzeichnis::eigenerKontakt($e)['handy'], 'handy_von' => 'verzeichnis'] + $t);
            if ($s['eigen'] && Kontakt::vonSelbst($s)) return ['weg' => 'sms', 'an' => $s['handy'], 'grund' => '', 'frage' => false];
            if ($s['fremd']) $grund = self::FREMD; elseif ($s['anders'] !== '') $grund = self::ANDERE; elseif ($s['eigen'] && $s['keine']) $grund = self::KEINE_SMS;
        }
        return $nein($grund);
    }

    /** Hat er selbst gebucht und dabei eine Handynummer angegeben? @param array<string,mixed> $t */
    private static function vomPatienten(array $t): bool { return Termine::selbstGebucht($t) && ($t['handy_von'] ?? '') === 'patient' && \PraxisherzModul::handy((string)($t['handy'] ?? '')) !== ''; }

    /** Lässt sich die mündliche Zustimmung vermerken? Nur bei sicher gefundenem Patienten, bei dem noch nichts steht. */
    private static function fragen(array $e): bool { return in_array((string)($e['einw_erinnerung'] ?? ''), ['', 'geschickt'], true) && ltrim((string)($e['nummer'] ?? ''), '0') !== '' && !self::gemeldet($e); }

    /** Eben zugestimmt, die Basis trägt es gerade ein. Nie Grundlage für den Versand. */
    private static function gemeldet(array $e): bool {
        foreach (\PraxisherzPatienten::wartend(['nummer' => (string)$e['nummer']]) as $m) if (($m['einwilligung_erinnerung'] ?? '') === 'ja') return true;
        return false;
    }

    /**
     * Wie steht es um die Erinnerung an diesen Termin? art: geplant (am = Zeitpunkt) | verschickt (am) | fehler (grund) | gemeldet (Zustimmung wird eingetragen) | keine (grund,
     * frage) | '' = nichts zu sagen. $stufen und $uhr nur für die Zahlen in den Einstellungen, sonst was gespeichert ist.
     * @param array<string,mixed> $t Termine::eins() @return array{art:string, am:int, grund:string, frage:bool}
     */
    public static function lage(\PraxisherzModul $k, array $t, ?array $stufen = null): array {
        $o = static fn(string $art, int $am = 0, string $grund = '', bool $frage = false): array => ['art' => $art, 'am' => $am, 'grund' => $grund, 'frage' => $frage];
        if (!in_array($t['stand'], ['vorgemerkt', 'gebucht'], true) || $t['beginn'] <= Zeit::jetzt()) return $o('');
        $z = Speicher::zeile('SELECT vereinbart, sicher FROM termine WHERE id = ?', [$t['id']]);
        $da = array_column(Speicher::zeilen('SELECT * FROM erinnerungen WHERE termin = ? AND meldung <> ? ORDER BY zeit, id', [$t['id'], self::ZURUECK]), null, 'stufe');
        $letzte = $da ? end($da) : null;
        if ($letzte && $letzte['stand'] === 'fehler') return self::erledigt((int)$t['id'], (int)$letzte['zeit']) ? $o('') : $o('fehler', (int)$letzte['zeit'], (string)$letzte['meldung']);
        $stufen ??= self::an() ? self::stufen(Terminarten::eine((string)$t['terminart'])) : [];
        $p = $stufen ? self::plan((array)$z + $t, $stufen, self::uhr(), $da) : null;
        if ($letzte && !($p['stufe'] ?? 0)) return $o('verschickt', (int)$letzte['zeit']);
        if (!$p) return $o('');
        if (!$p['stufe']) return $o('keine', 0, $p['grund']);
        $w = self::wohin($k, $t + ['sicher' => (int)$z['sicher']]);
        if ($w === null) return $o('');
        if ($w['grund'] === self::FRAGE && !$w['frage'] && ($e = Kontakt::eintrag($t['patient'])) && self::gemeldet($e)) return $o('gemeldet');
        return $w['weg'] !== '' ? $o('geplant', $p['ab']) : $o('keine', 0, $w['grund'], $w['frage']);
    }

    /** Hat das Team nach der gescheiterten Erinnerung selbst eine SMS zum Termin geschickt? */
    private static function erledigt(int $termin, int $seit): bool { return Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND stand IN ('wartet', 'gesendet') AND art <> 'verzug' AND zeit >= CAST(? AS INTEGER)", [$termin, $seit]) > 0; }

    /** Beim Vergeben, ohne Termin: frage | gemeldet | ja | nein | ohne (kein hinterlegter Weg) | '' = nichts zu sagen */
    public static function patient(\PraxisherzModul $k, array $patient): string {
        $w = self::wohin($k, ['patient' => $patient, 'handy' => '', 'handy_von' => '', 'quelle' => 'team', 'sicher' => 1]);
        $e = $w ? Kontakt::eintrag($patient) : null;
        if (!$w || !$e) return '';
        return match ($w['grund']) { '' => 'ja', self::NEIN => 'nein', self::FRAGE => $w['frage'] ? 'frage' : (self::gemeldet($e) ? 'gemeldet' : ''), default => 'ohne' };
    }

    /** Der Patient hat mündlich zugestimmt: an das Verzeichnis melden, mit Name und Zeit. Ein „möchte keine“ überschreibt das nie. @return string Meldung für das Team */
    public static function zustimmen(\PraxisherzModul $k, array $patient, string $wer): string {
        $e = Kontakt::eintrag($patient);
        if (!$e) return 'Die Zustimmung ließ sich nicht eintragen: Der Patient steht nicht im Verzeichnis.';
        if (($e['einw_erinnerung'] ?? '') === 'nein') return 'Beim Patienten steht „möchte keine Erinnerungen“. Das wurde nicht geändert.';
        if (($e['einw_erinnerung'] ?? '') === 'ja' || self::gemeldet($e)) return '';
        $geb = (string)($e['geburt'] ?? '');
        return self::fragen($e) && \PraxisherzPatienten::melden(['patient' => ['nummer' => (string)$e['nummer'], 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) ? $geb : ''],
            'einwilligung_erinnerung' => 'ja', 'einw_quelle' => 'muendlich', 'wer' => mb_substr($wer, 0, 80)]) ? 'Zustimmung zu Erinnerungen eingetragen.' : 'Die Zustimmung ließ sich nicht eintragen. Bitte im Verzeichnis nachtragen.';
    }

    // ---- Wortlaut ---------------------------------------------------------------------------------------------------

    /** Der Satz in der Nachricht: [„wir erinnern an Ihren Termin am …“, „Ihr Termin ist am …“]; am Telefontermin derselbe wie beim Vergeben, mit Datum und nie mit „morgen“ */
    private static function satz(string $was, string $wann, bool $anruf): array {
        if ($anruf) return [$s = str_replace(Anruf::WAS, $was, Anruf::satz('neu', $wann)), ucfirst($s)];
        return ['wir erinnern an Ihren Termin' . $was . ' am ' . $wann . '.', 'Ihr Termin' . $was . ' ist am ' . $wann . '.'];
    }

    /**
     * Wortlaut, einzige Stelle, auch für jede Vorschau. In eine SMS passt die erste Fassung bis 160 Zeichen; Name und Terminart nur, wenn die Praxis das erlaubt hat, in der SMS
     * nur, wenn alles samt Link hineinpasst. Grund und Vorbereitung stehen nie darin. $code = Code des Links samt Zusatz, '' = ohne Link, null = Vorschau.
     * @param array<string,mixed> $t Termine::eins() oder tag, uhr, art_name, patient
     */
    public static function text(\PraxisherzModul $k, array $t, string $weg = 'sms', ?string $code = null): string {
        $anruf = Anruf::istAnruf($t);
        $wann = Zeit::satz($t['tag'], $t['uhr'], $anruf);
        $link = Aenderlink::mitCode($code ?? (Absagelink::gilt($k) ? Aenderlink::platz($t) : ''));
        $beides = Aenderlink::verschieben($t) && ($code === null || mb_strlen($code) !== mb_strlen(Aenderlink::PLATZ));      // der Code allein führt nur zum Absagen
        // An eine Nummer, die nicht beim Patienten hinterlegt ist, nie Name oder Terminart
        $eigen = !self::vomPatienten($t) || \PraxisherzPatienten::seine(Kontakt::eintrag($t['patient']), (string)$t['handy']);
        $name = $eigen && $k->darfNennen('name') ? $k->textEinsetzen('{{anrede}}', ['anrede' => \PraxisherzModul::anrede($t['patient'])], $weg) : '';
        $was = $eigen && $k->darfNennen('termin') ? ' (' . $t['art_name'] . ')' : '';
        if ($weg === 'mail') {
            $telefon = Woerter::praxis($k)[1];
            return ($name !== '' ? $name : 'Guten Tag') . ",\n\n" . self::satz($was, $wann, $anruf)[0] . "\n\n" . ($link !== '' ? ($beides ? 'Ändern oder absagen: ' : 'Absagen: ') . $link . "\n\n" : '')
                . ($telefon !== '' ? 'Haben Sie Fragen? Rufen Sie uns an: ' . $telefon . "\n\n" : '') . $k->signatur();
        }
        $gruss = ' ' . Nachricht::gruss($k);
        $f = [];
        if ($name . $was !== '') foreach ($beides ? [' Ändern oder absagen: ', ' Absagen: '] : [' Absagen: '] as $was2) $f[] = [($name !== '' ? $name : 'Guten Tag') . ', ' . self::satz($was, $wann, $anruf)[0], $was2];
        [$lang, $kurz] = self::satz('', $wann, $anruf);
        if ($beides) array_push($f, ['Guten Tag, ' . $lang, ' Ändern oder absagen: '], [ucfirst($lang), ' Ändern oder absagen: ']);
        array_push($f, [ucfirst($lang), ' Absagen: '], [$kurz, ' Absagen: ']);
        $f = array_map(static fn(array $x): array => [$x[0] . $x[1], $link, $gruss], $link !== '' ? $f : []);
        if ($link === '' && $name . $was !== '') $f[] = ($name !== '' ? $name : 'Guten Tag') . ', ' . self::satz($was, $wann, $anruf)[0] . $gruss;
        return Nachricht::kuerzen([...$f, 'Guten Tag, ' . $lang . $gruss], $wann);
    }

    /** Folge in Zahlen: Termine der nächsten sieben Tage je Terminart und Auswahl „Wann?“. @return array<string, array<string, array{ja:int, einw:int, ohne:int, zeit:int}>> ohne Patienten */
    public static function zahlen(\PraxisherzModul $k): array {
        $o = [];
        foreach (Terminarten::liste() as $a) foreach (self::TAGE as $wahl => $_) $o[$a['kennung']][$wahl] = ['ja' => 0, 'einw' => 0, 'ohne' => 0, 'zeit' => 0];
        foreach (Speicher::zeilen("SELECT id FROM termine WHERE stand IN ('vorgemerkt', 'gebucht') AND beginn > CAST(? AS INTEGER) AND tag <= ? ORDER BY beginn LIMIT 400", [Zeit::jetzt(), Zeit::plus(Zeit::heute(), 7)]) as $z) {
            $t = Termine::eins($k, (int)$z['id']);
            if ($t && isset($o[$t['terminart']])) foreach (self::TAGE as $wahl => [$stufen]) {
                $l = self::lage($k, $t, $stufen);
                if (in_array($l['grund'], [self::ZU, self::KLAEREN], true)) continue;                                               // steht unter „Termine klären“
                $o[$t['terminart']][$wahl][match (true) { in_array($l['art'], ['geplant', 'verschickt'], true) => 'ja', in_array($l['grund'], [self::FRAGE, self::NEIN], true) || $l['art'] === 'gemeldet' => 'einw', in_array($l['grund'], [self::KURZFRISTIG, self::SPAET, self::SICHERUNG], true) => 'zeit', default => 'ohne' }]++;
            }
        }
        return $o;
    }

    // ---- Dienst -----------------------------------------------------------------------------------------------------

    /** Fällige Erinnerungen verschicken, frühester Termin zuerst. @return int Zahl der verschickten */
    public static function lauf(\PraxisherzModul $k): int {
        if (!self::an()) return 0;
        Nachricht::abgleichen($k);
        self::abgleichen($k);
        self::pruefen($k);
        if (Absage::wartet()) return 0;                                                               // Absagen gehen vor
        $jetzt = Zeit::jetzt();
        $stunde = intdiv(Zeit::minuteVon($jetzt), 60);
        if ($stunde < self::NACHTRUHE[0] || $stunde >= self::NACHTRUHE[1]) return 0;
        $frei = ['sms' => self::frei('sms'), 'mail' => self::frei('mail')];
        if (!array_sum($frei)) return 0;
        $stufen = [];
        foreach (Terminarten::liste() as $a) if ($s = self::stufen($a)) $stufen[$a['kennung']] = $s;
        if (!$stufen) return 0;
        $n = 0; $uhr = self::uhr();
        foreach (Speicher::zeilen("SELECT id, terminart, tag, beginn, vereinbart, sicher FROM termine WHERE stand IN ('vorgemerkt', 'gebucht') AND beginn >= CAST(? AS INTEGER) AND tag <= ? AND id NOT IN (SELECT angebot FROM warteliste WHERE stand = 'angeboten' AND angebot IS NOT NULL) ORDER BY beginn, id", [$jetzt + self::VORHER, Zeit::plus(Zeit::heute(), max(array_map('max', $stufen)))]) as $z) {
            if (!isset($stufen[$z['terminart']])) continue;
            $p = self::plan($z, $stufen[$z['terminart']], $uhr, array_column(Speicher::zeilen('SELECT stufe FROM erinnerungen WHERE termin = ?', [$z['id']]), 'stufe', 'stufe'));
            if (!$p['stufe'] || $p['ab'] > $jetzt) continue;
            $t = Termine::eins($k, (int)$z['id']);
            $w = $t ? self::wohin($k, $t + ['sicher' => (int)$z['sicher']]) : null;
            if ($w === null) return $n;                                                               // Verzeichnis oder Verbindung fehlt gerade: später
            if ($w['weg'] === '' || !$frei[$w['weg']]) continue;
            if (self::senden($k, (int)$z['id'], $p['stufe'], $w)) { $n++; $frei[$w['weg']]--; }
            if ($n >= self::JE_LAUF || !array_sum($frei)) break;
        }
        return $n;
    }

    /**
     * Wie viele dürfen über diesen Weg jetzt hinaus? Keine, solange im Ausgang noch eine liegt: Dann stockt der Versand, und was jetzt dazukäme, scheiterte nach einer halben Stunde.
     * Ging die letzte nicht hinaus, folgt eine Stunde Pause und dann je Stunde eine als Probe. Alle anderen bleiben unberührt und kommen, sobald es wieder geht. Bestätigungen und
     * Absagen gehen vor.
     */
    private static function frei(string $weg): int {
        $jetzt = Zeit::jetzt();
        if (Speicher::zahl("SELECT COUNT(*) FROM erinnerungen WHERE weg = ? AND stand = 'wartet' AND meldung = '' AND zeit > CAST(? AS INTEGER)", [$weg, $jetzt - 86400])) return 0;
        if ($weg === 'sms') {
            if (Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE stand = 'wartet' AND job <> '' AND zeit BETWEEN CAST(? AS INTEGER) AND CAST(? AS INTEGER)", [$jetzt - 86400, $jetzt - 180])) return 0;
            if (Speicher::zahl("SELECT (SELECT COUNT(*) FROM nachrichten WHERE stand IN ('wartet', 'gesendet') AND zeit > CAST(? AS INTEGER)) + (SELECT COUNT(*) FROM erinnerungen WHERE weg = 'sms' AND stand = 'gesendet' AND zeit > CAST(? AS INTEGER))", [$jetzt - 3600, $jetzt - 3600]) >= self::JE_STUNDE) return 0;
        }
        $letzte = Speicher::zeile('SELECT stand, zeit FROM erinnerungen WHERE weg = ? AND meldung <> ? ORDER BY zeit DESC, id DESC LIMIT 1', [$weg, self::ZURUECK]);
        if (!$letzte || $letzte['stand'] !== 'fehler' || (int)$letzte['zeit'] <= $jetzt - 86400) return self::JE_LAUF;
        return (int)$letzte['zeit'] > $jetzt - 3600 ? 0 : 1;
    }

    /** Was noch im Ausgang liegt, muss auch jetzt noch stimmen: Termin abgesagt, Zustimmung widerrufen, Praxis geschlossen oder Arzt nicht da ⇒ zurückholen. */
    private static function pruefen(\PraxisherzModul $k): void {
        foreach (Speicher::zeilen("SELECT e.termin, e.weg, t.sicher FROM erinnerungen e JOIN termine t ON t.id = e.termin WHERE e.stand = 'wartet' AND e.job <> '' AND e.meldung = ''") as $z) {
            $t = Termine::eins($k, (int)$z['termin']);
            $w = $t && in_array($t['stand'], ['vorgemerkt', 'gebucht'], true) ? self::wohin($k, $t + ['sicher' => (int)$z['sicher']]) : ['weg' => ''];
            if ($w !== null && $w['weg'] !== $z['weg']) self::anhalten($k, (int)$z['termin']);
        }
    }

    /** Erinnerungen an diesen Termin, die noch im Ausgang liegen, zurückholen (abgesagt, verlegt, andere Nummer). */
    public static function anhalten(\PraxisherzModul $k, int $termin): void {
        foreach (Speicher::zeilen("SELECT id, job FROM erinnerungen WHERE termin = ? AND stand = 'wartet' AND job <> '' AND meldung = ''", [$termin]) as $e) if ($k->nachrichtZurueck((string)$e['job'], true)) Speicher::tun('UPDATE erinnerungen SET meldung = ?, zeit = ? WHERE id = ?', [self::ZURUECK, Zeit::jetzt(), $e['id']]);
    }

    /** Erst beanspruchen, dann ablegen. false = jemand war schneller, oder der Termin gilt nicht mehr */
    private static function senden(\PraxisherzModul $k, int $termin, int $stufe, array $w): bool {
        $link = Absagelink::gilt($k);
        $n = Speicher::schreiben(static function () use ($k, $termin, $stufe, $w, $link): int {
            if (!Speicher::tun("INSERT OR IGNORE INTO erinnerungen(termin, stufe, weg, stand, job, meldung, zeit) SELECT id, CAST(? AS INTEGER), ?, 'wartet', '', '', CAST(? AS INTEGER) FROM termine WHERE id = ? AND stand IN ('vorgemerkt', 'gebucht')", [$stufe, $w['weg'], Zeit::jetzt(), $termin])) return 0;
            $n = (int)Speicher::pdo()->lastInsertId();
            if ($link) Termine::linkGeben($k, $termin);
            return $n;
        });
        if (!$n) return false;
        $t = (array)Termine::eins($k, $termin);
        try {
            // Verschieben kann nur, wer danach auch eine SMS mit der neuen Zeit bekommt; sonst führt der Link allein zum Absagen
            $text = self::text($k, $t, $w['weg'], !$link ? '' : (Kontakt::antwort($t) !== '' ? Aenderlink::code($k, $t) : Termine::absageCode($k, $t['link'])));
            // Stockt der Versand: nie in der Nacht und nie kurz vor dem Termin
            $job = $w['weg'] === 'mail' ? $k->mailSenden($w['an'], 'Ihr Termin in unserer Praxis', $text) : $k->smsSenden($w['an'], $text, 0, max(300, min(14400, $t['beginn'] - self::VORHER - Zeit::jetzt(), (int)Zeit::punkt(Zeit::heute(), self::NACHTRUHE[1] * 60) - Zeit::jetzt())));
            Speicher::tun('UPDATE erinnerungen SET job = ? WHERE id = ?', [$job, $n]);
        } catch (\Throwable $e) {
            Speicher::tun("UPDATE erinnerungen SET stand = 'fehler', meldung = ? WHERE id = ?", [$e instanceof \RuntimeException || $e instanceof \InvalidArgumentException ? mb_substr($e->getMessage(), 0, 300) : 'Nicht verschickt.', $n]);
        }
        return true;
    }

    /** Stand der verschickten Erinnerungen nachtragen (jeder Lauf und stündlich mit der Pflege) */
    public static function abgleichen(\PraxisherzModul $k): void {
        foreach (Speicher::zeilen("SELECT id, job, meldung, zeit FROM erinnerungen WHERE stand = 'wartet' ORDER BY id LIMIT 200") as $n) {
            $alt = Zeit::jetzt() - (int)$n['zeit'];
            $s = $n['job'] !== '' ? $k->nachricht((string)$n['job']) : ['stand' => 'unbekannt', 'meldung' => ''];
            if ($n['meldung'] === self::ZURUECK && $s['stand'] !== 'gesendet') { if ($alt > self::SICHER_WEG) Speicher::tun('DELETE FROM erinnerungen WHERE id = ?', [$n['id']]); continue; }
            if ($s['stand'] === 'unbekannt' && $alt > ($n['job'] === '' ? self::HAENGT : 3600)) $s = ['stand' => 'fehler', 'meldung' => 'Nicht bekannt, ob die Erinnerung verschickt wurde.'];
            if (in_array($s['stand'], ['gesendet', 'fehler'], true)) Speicher::tun('UPDATE erinnerungen SET stand = ?, meldung = ? WHERE id = ?', [$s['stand'], $s['stand'] === 'fehler' ? mb_substr((string)$s['meldung'], 0, 300) : '', $n['id']]);
        }
    }

    // ---- Anzeige ----------------------------------------------------------------------------------------------------

    /** Ändert sich, wenn die Tagesliste neu geladen werden soll; '' = nichts */
    public static function pruefwert(): string {
        $z = Speicher::zeile("SELECT COUNT(*) AS n, COALESCE(SUM(stand = 'fehler'), 0) AS f, COALESCE(MAX(zeit), 0) AS z FROM erinnerungen");
        return self::an() || (int)$z['n'] ? implode('.', array_map('strval', $z)) . '|' . (int)self::an() : '';
    }

    /** Zeilen für Seitenleiste und Startseite der Basis, nie mit Patient (Recht „kalender“). @return list<array<string,mixed>> wie Hinweise::liste */
    public static function hinweise(\PraxisherzModul $k, string $base): array {
        self::abgleichen($k);
        $z = array_values(array_filter(Speicher::zeilen("SELECT t.id, t.tag, MAX(e.zeit) AS zeit, (SELECT stand FROM erinnerungen WHERE termin = t.id ORDER BY zeit DESC, id DESC LIMIT 1) AS stand FROM erinnerungen e JOIN termine t ON t.id = e.termin
            WHERE t.stand IN ('vorgemerkt', 'gebucht') AND t.beginn > CAST(? AS INTEGER) GROUP BY t.id ORDER BY t.beginn", [Zeit::jetzt()]), static fn(array $x): bool => $x['stand'] === 'fehler' && !self::erledigt((int)$x['id'], (int)$x['zeit'])));
        return $z ? [['titel' => 'Erinnerungen nicht verschickt', 'text' => (count($z) === 1 ? '1 Termin' : count($z) . ' Termine, zuerst') . ' ' . (count($z) === 1 ? 'am ' : '') . Zeit::kurz((string)$z[0]['tag']), 'marke' => 'Erinnerung', 'stufe' => 'warn', 'zahl' => count($z), 'link' => $base . '/?tag=' . $z[0]['tag']]] : [];
    }

    /** Stündliche Pflege, in derselben Schreibsperre wie das Löschen alter Termine; deren Erinnerungen löscht Pflege selbst. Mehr ist nicht zu tun. */
    public static function loeschen(): void {}
}
