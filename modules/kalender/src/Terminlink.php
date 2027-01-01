<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Terminlink „Patient wählt selbst“ (Tabelle terminlinks): https://www.example.org/?pb#<Code>. Wer ihn hat, wählt auf der Homepage genau einen Termin dieser Terminart; seinen Namen braucht er dort nicht.
 * Ablauf: anlegen (wartet) → Zeiten und Prüfwert stehen auf der Homepage, bestätigt (offen) → erst dann geht die SMS hinaus → gebucht oder abgelaufen. So führt nie eine SMS auf eine leere Seite.
 * Der Code steht nie in der Datenbank, nur sein Prüfwert; Handynummer und Anlass nur verschlüsselt. Zum Anliegen des Telefons schreibt meldeStand() eine Standdatei ohne Patient.
 */
final class Terminlink {
    /** So viele Tage gilt ein Link. */
    public const TAGE = 14;
    /** So viele Links dürfen zugleich unterwegs sein: vom Team, und zusammen mit denen aus Absagen (so viele nimmt die Homepage). */
    private const HOECHSTENS = 100;
    private const HOECHSTENS_ALLE = 300;
    /** Mit weniger freien Zeiten ist es keine Wahl: Dann vergibt das Team den Termin selbst. */
    public const MINDEST = 3;
    /** Frühestens in so vielen Tagen */
    public const AB = [0 => 'sofort', 7 => 'in 1 Woche', 14 => 'in 2 Wochen', 28 => 'in 4 Wochen', 42 => 'in 6 Wochen'];
    /** So lange (Sekunden) darf die Homepage höchstens still sein, und so lange wartet ein neuer Link auf ihre Bestätigung. */
    private const STILL = 600;
    /** Steht nach so vielen Sekunden noch keine passende Zeit draußen, geht keine SMS hinaus. */
    private const OHNE_ZEIT = 1500;
    private const KEINE_ZEIT = 'Auf der Homepage ist gerade keine passende Zeit frei. Es ging keine SMS hinaus.';
    /** So lange kann die Homepage einen beendeten Link noch annehmen: Ein Angebot gilt dort 15 Minuten ohne neue Übertragung. */
    private const NOCH = 1800;
    public const OFFEN = "('wartet', 'offen')";
    /** Steht in job, solange die SMS beansprucht, aber noch nicht abgelegt ist */
    private const ABGELEGT = 'abgelegt';
    /** Steht in folge, wenn die Zeile unter „Bitte klären“ weggeräumt ist */
    private const WEG = -1;
    /** Diese Links stehen in einer Nachricht, die ein anderer verschickt (Absage, Recall der Basis): Von hier geht dafür keine SMS hinaus. */
    private const IN_ANDERER = "('absage', 'recall')";
    private static function inAnderer(string $quelle): bool { return in_array($quelle, ['absage', 'recall'], true); }
    /** So viele Tage zeigt die Seite „Terminlinks“ zurück; aufgehoben werden sie mindestens 45 Tage (fristen.json), bis die Homepage sie sicher vergessen hat. */
    public const ZEIGEN = 30;
    public const STAENDE = ['wartet' => 'wird verschickt', 'offen' => 'unterwegs', 'gebucht' => 'gebucht', 'abgelaufen' => 'nicht benutzt', 'fehler' => 'kam nicht an', 'zurueck' => 'zurückgezogen', 'ersetzt' => 'durch neuen ersetzt', 'erledigt' => 'erledigt, Termin vergeben'];

    // ---- Code, Adresse, Wortlaut ------------------------------------------------------------------------------------

    /** Code im Link (22 Zeichen); er entsteht jedes Mal neu aus der Kennung und steht nirgends. */
    public static function code(\PraxisherzModul $k, string $kennung): string { return rtrim(strtr(base64_encode(substr(hash_hmac('sha256', 'terminlink|' . $kennung, Speicher::geheim($k, 'absage_schluessel'), true), 0, 16)), '+/', '-_'), '='); }
    /** Prüfwert für die Datenbank und die Homepage: Der Browser schickt den inneren Wert, dort und hier liegt nur der äußere. */
    public static function hash(string $code): string { return hash('sha256', hash('sha256', 'praxisherz-terminlink-v1|' . $code)); }
    /** Dahinter nie ein Satzzeichen, am Handy gehörte es zur Adresse. '' = Adresse der Homepage unbekannt */
    public static function adresse(string $code): string { $a = Speicher::wert('online_adresse'); return $a !== '' ? $a . '/?pb#' . $code : ''; }

    /** Wortlaut der SMS, auch für jede Vorschau ($code '' = „…“). Nie Name, Terminart oder Anlass. Passt sie nicht in eine SMS, entfällt „Guten Tag, “, dann die Unterschrift; reicht auch das nicht, sind es zwei. */
    public static function text(\PraxisherzModul $k, string $bis, string $code = ''): string {
        $platz = str_repeat('…', 22);
        $l = self::adresse($code !== '' ? $code : $platz);
        $satz = 'itte wählen Sie bis zum ' . Zeit::tagMonat($bis) . ' Ihren Termin: '; $gruss = ' ' . Nachricht::gruss($k);
        $f = [['Guten Tag, b' . $satz, $l, $gruss], ['B' . $satz, $l, $gruss], ['B' . $satz, $l, '']];
        $t = Nachricht::kuerzen($f);
        if (mb_strlen($t) > Nachricht::EINE) $t = Nachricht::kuerzen([$f[0]]);
        return $code !== '' ? $t : str_replace($platz, '…', $t);
    }

    /** Länge der SMS zu einem Text mit „…“ statt Code */
    public static function zeichen(string $text): int { return mb_strlen($text) + (str_contains($text, '#…') ? 21 : 0); }

    public static function bis(): string { return Zeit::plus(Zeit::heute(), self::TAGE); }

    // ---- Geht es? ---------------------------------------------------------------------------------------------------

    /** Warum lässt sich für diese Terminart gerade kein Link verschicken? '' = es geht. @param array<string,mixed> $a Terminart */
    public static function grund(\PraxisherzModul $k, array $a): string {
        $s = Online::kontakt($ist = Online::ist());
        return match (true) {
            !OnlineArten::istWeitere($a) || OnlineArten::weg($a) === 'aus' || !(int)$a['aktiv'] => 'Der Terminlink ist an dieser Terminart ausgeschaltet.',
            Online::halt() !== null => 'Die Online-Buchung ist angehalten.',
            !$k->nachrichtenBereit()['sms'] => 'Dafür braucht es SMS (Einrichtung → Verbindungen).',
            !OnlineArten::kann() => OnlineArten::wartet() ?: 'Noch kein Kontakt zur Homepage.',
            $s === null || $s > self::STILL || !$ist['tabellen'] || Speicher::wert('online_adresse') === '' => 'Die Homepage antwortet gerade nicht.',
            default => '',
        };
    }

    /** Ist der Terminlink für diese Terminart eingerichtet? Ohne kurze Störungen, sonst wechselte die Auskunft an die Basis ständig. */
    public static function moeglich(\PraxisherzModul $k, array $a): bool { return OnlineArten::istWeitere($a) && OnlineArten::weg($a) !== 'aus' && (int)$a['aktiv'] && $k->nachrichtenBereit()['sms'] && Speicher::wert('online_adresse') !== ''; }

    /** So viele Zeiten könnte der Patient ab diesem Tag ('' = sofort) gerade wählen, $ende = letzter Tag; bei $genug wird aufgehört zu zählen. */
    public static function frei(\PraxisherzModul $k, array $a, string $ab = '', int $genug = PHP_INT_MAX, string $ende = ''): int {
        $n = 0; $a = OnlineArten::wirksam($a); $paket = Oeffnung::paket($k);
        foreach (OnlineAngebot::tage($a, $paket) as $tag) if ($tag >= $ab && ($ende === '' || $tag <= $ende) && ($n += OnlineAngebot::waehlbar($a, $tag, $paket)) >= $genug) break;
        return $n;
    }

    /** Dasselbe für jede Wahl unter „Frühestens“, die in den buchbaren Zeitraum passt. @return array<int,int> Tage bis zum frühesten Termin → freie Zeiten */
    public static function freiJe(\PraxisherzModul $k, array $a): array {
        $a = OnlineArten::wirksam($a); $paket = Oeffnung::paket($k); $heute = Zeit::heute();
        $o = array_map(static fn(): int => 0, array_filter(self::AB, static fn(int $t): bool => $t < (int)$a['vorlauf_tage'], ARRAY_FILTER_USE_KEY));
        foreach (OnlineAngebot::tage($a, $paket) as $tag) { $n = OnlineAngebot::waehlbar($a, $tag, $paket); $i = Zeit::abstand($heute, $tag); foreach ($o as $t => $_) if ($i >= $t) $o[$t] += $n; }
        return $o;
    }

    /** „In diesem Zeitraum sind nur 2 Zeiten frei. …“, '' = es sind genug */
    public static function zuWenig(int $n): string { return $n >= self::MINDEST ? '' : 'In diesem Zeitraum ' . ($n < 1 ? 'ist keine Zeit' : ($n === 1 ? 'ist nur 1 Zeit' : 'sind nur ' . $n . ' Zeiten')) . ' frei. Bitte vergeben Sie den Termin selbst.'; }

    /** So viele Links mehr dürfen für diese Terminart in Absagen stehen (gefragt sind höchstens $wunsch): so viele, wie nach den schon offenen noch freie Zeiten da sind, aber nur, wenn es überhaupt eine Wahl ist. */
    public static function platz(\PraxisherzModul $k, array $a, string $ab = '', int $wunsch = 1, string $ende = ''): int { $o = self::offene((string)$a['kennung']); $n = self::frei($k, $a, $ab, max(self::MINDEST, $o + $wunsch), $ende); return $n < self::MINDEST ? 0 : max(0, min($wunsch, $n - $o)); }

    /** Offene Links dieser Terminart */
    public static function offene(string $art): int { return Speicher::zahl('SELECT COUNT(*) FROM terminlinks WHERE terminart = ? AND stand IN ' . self::OFFEN, [$art]); }

    /** Offener Link dieses Patienten zu dieser Terminart. @return array<string,mixed>|null */
    public static function unterwegs(\PraxisherzModul $k, array $patient, string $art): ?array {
        $p = Termine::personenVon($k, $patient);
        return $p ? Speicher::zeile('SELECT * FROM terminlinks WHERE terminart = ? AND person IN (SELECT value FROM json_each(?)) AND stand IN ' . self::OFFEN . ' ORDER BY id DESC LIMIT 1', [$art, json_encode($p)]) : null;
    }

    // ---- Anlegen ----------------------------------------------------------------------------------------------------

    /**
     * Link anlegen. $in: terminart, patient, handy, handy_von (verzeichnis | team | patient), quelle (team | anliegen | recall | absage), ab (JJJJ-MM-TT, '' = sofort), ende (letzter wählbarer Tag, '' = ohne), anlass, vorgang und fuer (Anliegen im Telefon),
     * kennung (32 Hex: derselbe Klick zweimal ergibt einen Link), fremd und anders (Marken, die auf der Seite standen, wie Nachricht::senden), vonSelbst (ohne Rückfrage auf der Seite), neu (ein Link, der schon unterwegs
     * ist, wird ersetzt), statt (abgelaufener Link, den dieser ersetzt), ohne_sms (der Link steht in einer anderen Nachricht, zum Beispiel in der Absage), geprueft (genug freie Zeiten hat der Aufrufer schon gezählt).
     * Aus einer Absage und für den Recall gilt ein Link, der schon unterwegs ist, einfach weiter. Wirft InvalidArgumentException; dann ging nichts hinaus. @return int Nummer
     */
    public static function anlegen(\PraxisherzModul $k, array $in, string $wer): int {
        $a = Terminarten::eine(is_string($in['terminart'] ?? null) ? $in['terminart'] : '') ?? throw new \InvalidArgumentException('Bitte eine Terminart wählen.');
        if (($g = self::grund($k, $a)) !== '') throw new \InvalidArgumentException($g . ' Es wurde nichts verschickt.');
        $patient = Angaben::patient(is_array($in['patient'] ?? null) ? $in['patient'] : []);
        $quelle = in_array($in['quelle'] ?? '', ['anliegen', 'recall', 'absage'], true) ? $in['quelle'] : 'team';
        $t = static fn(string $f): string => is_string($in[$f] ?? null) ? $in[$f] : '';
        $kennung = preg_match('/^[0-9a-f]{32}$/D', $t('kennung')) ? $t('kennung') : bin2hex(random_bytes(16));
        if ($da = self::zurKennung($kennung)) return (int)$da['id'];
        $ab = Zeit::tag($in['ab'] ?? null) ?? '';
        if ($ab <= Zeit::heute()) $ab = '';
        $ende = Zeit::tag($in['ende'] ?? null) ?? ''; $bis = $ende !== '' ? min($ende, self::bis()) : self::bis();
        $daten = ['handy' => \PraxisherzModul::handy($t('handy')), 'handy_von' => $t('handy_von'), 'anlass' => mb_substr($t('anlass'), 0, Angaben::TEXT_MAX)];
        if (empty($in['ohne_sms'])) self::darfSms(Kontakt::sms(['patient' => $patient] + $daten), $in);
        if (empty($in['geprueft']) && ($g = self::zuWenig(self::frei($k, $a, $ab, self::MINDEST, $ende))) !== '') throw new \InvalidArgumentException($g);
        return Speicher::schreiben(static function () use ($k, $a, $in, $t, $patient, $quelle, $kennung, $ab, $ende, $bis, $daten, $wer): int {
            if ($da = self::zurKennung($kennung)) return (int)$da['id'];
            $art = (string)$a['kennung']; $vorgang = $t('vorgang'); $fuer = $t('fuer');
            $person = Termine::person($k, $patient);
            $offen = Speicher::zeilen("SELECT * FROM terminlinks WHERE ((person = ? AND terminart = ?) OR (vorgang = ? AND vorgang <> '')) AND stand IN " . self::OFFEN, [$person, $art, $vorgang]);
            if ($offen && self::inAnderer($quelle)) {
                // Die nächste Nachricht nennt denselben Link: Er gilt wieder volle 14 Tage
                if ($ende !== '' && $offen[0]['quelle'] === 'recall') self::aendern((int)$offen[0]['id'], ['ab' => $ab, 'ende' => $ende, 'bis' => $bis]);
                return (int)$offen[0]['id'];
            }
            if ($offen && empty($in['neu'])) throw new Schon('Ein Link ist schon unterwegs, gültig bis ' . Zeit::kurz((string)$offen[0]['bis']) . ' Es wurde nichts verschickt.');
            if ($statt = Speicher::zeile("SELECT * FROM terminlinks WHERE id = ? AND stand IN ('abgelaufen', 'fehler')", [(int)($in['statt'] ?? 0)])) $offen[] = $statt;
            foreach ($offen as $z) {
                self::smsHolen($k, $z);
                self::aendern((int)$z['id'], ['stand' => 'ersetzt']);
                if ($vorgang === '' && $z['vorgang'] !== '') [$vorgang, $fuer] = [(string)$z['vorgang'], (string)$z['fuer']];      // das Anliegen im Telefon wartet jetzt auf den neuen
            }
            $n = Speicher::zeile("SELECT COUNT(*) AS alle, COALESCE(SUM(quelle NOT IN " . self::IN_ANDERER . "), 0) AS team FROM terminlinks WHERE stand IN " . self::OFFEN);
            if ((int)$n['alle'] >= self::HOECHSTENS_ALLE || (!self::inAnderer($quelle) && (int)$n['team'] >= self::HOECHSTENS)) throw new \InvalidArgumentException('Es sind schon ' . (self::inAnderer($quelle) ? $n['alle'] : $n['team']) . ' Terminlinks unterwegs. Bitte vergeben Sie den Termin selbst.');
            Speicher::tun("INSERT INTO terminlinks(kennung, code_hash, terminart, person, daten, quelle, vorgang, fuer, ab, ende, bis, stand, fassung, wer, zeit, geaendert) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'wartet', CAST(? AS INTEGER), ?, ?, ?)",
                [$kennung, self::hash(self::code($k, $kennung)), $art, $person, $k->verschluesseln((string)json_encode($daten, JSON_UNESCAPED_UNICODE), 'termin'), $quelle, $vorgang, $fuer, $ab, $ende, $bis, self::fassung($vorgang), mb_substr($wer, 0, 120), Zeit::jetzt(), Zeit::jetzt()]);
            return (int)Speicher::pdo()->lastInsertId();
        });
    }

    /** Dieselben Rückfragen wie bei jeder SMS (Nachricht::senden). $s = Kontakt::sms() */
    private static function darfSms(array $s, array $in): void {
        $nein = ' Es wurde nichts verschickt.';
        if ($s['grund'] !== '') throw new \InvalidArgumentException($s['grund'] . $nein);
        if ($s['keine']) throw new \InvalidArgumentException('Der Patient möchte keine SMS.' . $nein);
        if (!empty($in['vonSelbst'])) {
            if (!Kontakt::vonSelbst($s)) throw new \InvalidArgumentException('Bitte zuerst die Handynummer prüfen.' . $nein);
            return;
        }
        if (\PraxisherzPatienten::fremdPruefen($s['fremd'], $in['fremd'] ?? '') !== '') throw new \InvalidArgumentException('Die Handynummer gehört jemand anderem oder nicht nur dem Patienten. Es wurde nichts verschickt. Bitte prüfen und noch einmal senden.');
        if ($s['anders'] !== '' && ($in['anders'] ?? '') !== $s['marke']) throw new \InvalidArgumentException('Beim Patienten steht eine andere Handynummer. Es wurde nichts verschickt. Bitte prüfen und noch einmal senden.');
    }

    /** Knopf „Link schicken“ auf „Termin vergeben“. $in = das ganze Formular; ab = Tage bis zum frühesten Termin. Aus dem Anliegen (vorgang) kommt der Patient nie aus dem Formular. */
    public static function ausFormular(\PraxisherzModul $k, array $in, string $login, string $wer): int {
        $v = is_string($in['vorgang'] ?? null) && $in['vorgang'] !== '' ? Anliegen::gemerkt($k, $in['vorgang'], $login) ?? throw new \InvalidArgumentException('Die Angaben aus dem Telefon sind nicht mehr da. Bitte dort noch einmal auf „Andere Zeit“ klicken.') : null;
        $patient = Angaben::patient($v['patient'] ?? (is_array($in['patient'] ?? null) ? $in['patient'] : []));
        $handy = Kontakt::angabe($patient, $in['handy'] ?? '', 'team');
        if ($handy['handy'] !== '' && is_string($in['stimmt'] ?? null) && \PraxisherzModul::handy($in['stimmt']) === $handy['handy']) Kontakt::bestaetigen($patient, $handy['handy'], $wer);
        $tage = is_scalar($in['ab_tage'] ?? null) && isset(self::AB[(int)$in['ab_tage']]) ? (int)$in['ab_tage'] : 0;
        $id = self::anlegen($k, ['patient' => $patient, 'ab' => $tage ? Zeit::plus(Zeit::heute(), $tage) : '', 'quelle' => $v && $v['vorgang'] !== '' ? 'anliegen' : 'team', 'vorgang' => $v['vorgang'] ?? '', 'fuer' => $v['fuer'] ?? ''] + $handy + array_intersect_key($in, array_flip(['terminart', 'kennung', 'anlass', 'fremd', 'anders', 'neu'])), $wer);
        Rueckgaengig::merken($login, 'link', [], [], '', 0, $id);
        self::meldeStand();
        return $id;
    }

    /** „Noch einmal schicken“: ein neuer Link für denselben Patienten, dieselbe Terminart und Nummer; „Frühestens“ gilt weiter, der alte Link gilt nicht mehr. */
    public static function nochmal(\PraxisherzModul $k, int $id, string $login, string $wer): int {
        $l = self::eins($id);
        if ($l['stand'] === 'gebucht') throw new \InvalidArgumentException('Der Patient hat schon einen Termin gewählt.');
        $offen = in_array($l['stand'], ['wartet', 'offen'], true);
        $d = self::auf($k, $l);
        $neu = self::anlegen($k, ['terminart' => $l['terminart'], 'patient' => Termine::patientVon($k, (int)$l['person']), 'quelle' => self::inAnderer((string)$l['quelle']) ? 'team' : $l['quelle'], 'vorgang' => $l['vorgang'], 'fuer' => $l['fuer'], 'ab' => $l['ab'], 'ende' => $l['ende'], 'vonSelbst' => true, 'neu' => true, 'statt' => $offen ? 0 : $id] + $d, $wer);
        Rueckgaengig::merken($login, 'link', [], [], '', 0, $neu);
        self::meldeStand();
        return $neu;
    }

    // ---- Lesen und Schreiben ----------------------------------------------------------------------------------------

    private static function zurKennung(string $kennung): ?array { return Speicher::zeile('SELECT * FROM terminlinks WHERE kennung = ?', [$kennung]); }
    public static function eins(int $id): array { return Speicher::zeile('SELECT * FROM terminlinks WHERE id = ?', [$id]) ?? throw new \InvalidArgumentException('Diesen Terminlink gibt es nicht mehr.'); }

    /** @return array{handy:string, handy_von:string, anlass:string} */
    private static function auf(\PraxisherzModul $k, array $l): array {
        try { $d = json_decode($k->entschluesseln((string)$l['daten'], 'termin'), true); } catch (\Throwable) { $d = null; }
        return ['handy' => is_string($d['handy'] ?? null) ? $d['handy'] : '', 'handy_von' => is_string($d['handy_von'] ?? null) ? $d['handy_von'] : '', 'anlass' => is_string($d['anlass'] ?? null) ? $d['anlass'] : ''];
    }

    /** Steigt je Anliegen immer, auch mit einem neuen Link und nach einer zurückgespielten Sicherung */
    private static function fassung(string $vorgang): int { return max(Zeit::jetzt(), $vorgang === '' ? 0 : 1 + Speicher::zahl('SELECT COALESCE(MAX(fassung), 0) FROM terminlinks WHERE vorgang = ?', [$vorgang])); }

    /** Einzige Stelle, die einen Link ändert. @param array<string, string|int> $neu Spalte → Wert */
    private static function aendern(int $id, array $neu): void {
        $neu += ['geaendert' => Zeit::jetzt(), 'fassung' => self::fassung((string)self::eins($id)['vorgang'])];
        Speicher::tun('UPDATE terminlinks SET ' . implode(', ', array_map(static fn(string $f): string => $f . ' = ' . (is_int($neu[$f]) ? 'CAST(? AS INTEGER)' : '?'), array_keys($neu))) . ' WHERE id = ?', [...array_values($neu), $id]);
    }

    /** SMS, die noch wartet, anhalten. @return bool true = es ging nichts hinaus */
    private static function smsHolen(\PraxisherzModul $k, array $l): bool {
        if ($l['sms'] !== 'wartet') return $l['sms'] === 'fehler';
        if ($l['job'] === '') return true;
        if ($l['job'] === self::ABGELEGT || !$k->nachrichtZurueck((string)$l['job'])) return false;
        Speicher::tun("UPDATE terminlinks SET job = '' WHERE id = ?", [$l['id']]);
        return true;
    }

    // ---- Ablauf (Online::schritt) -----------------------------------------------------------------------------------

    /** Braucht noch ein Link den Dienst? */
    public static function laeuft(): bool { return Speicher::zahl('SELECT COUNT(*) FROM terminlinks WHERE stand IN ' . self::OFFEN . " OR (job <> '' AND sms = 'wartet')") > 0; }

    /** Früheste Tage, für die offene Links zu dieser Terminart Zeiten brauchen, je Woche einer. @return list<string> aufsteigend, [] = niemand hat einen Link */
    public static function fruehestens(string $art): array {
        $o = []; $heute = Zeit::heute();
        foreach (Speicher::zeilen('SELECT DISTINCT ab FROM terminlinks WHERE terminart = ? AND stand IN ' . self::OFFEN, [$art]) as $z) { $ab = max($heute, (string)$z['ab']); $w = $ab === $heute ? '' : Zeit::montag($ab); $o[$w] = max($o[$w] ?? '', $ab); }
        sort($o);
        return $o;
    }

    /** Letzter Tag, an dem noch jemand mit einem offenen Link zu dieser Terminart wählen darf; '' = einer hat kein Ende. */
    public static function spaetestens(string $art): string {
        $z = Speicher::zeile("SELECT MAX(ende) AS bis, SUM(ende = '') AS ohne FROM terminlinks WHERE terminart = ? AND stand IN " . self::OFFEN, [$art]);
        return $z && !(int)$z['ohne'] ? (string)$z['bis'] : '';
    }

    /** Gültige Links für soll.json (Feld links), ohne Patient; ende = ab dann ist keine Zeit mehr wählbar. @return list<array{h:string, nr:int, ab:int, bis:int, ende?:int}> */
    public static function fuerSoll(): array {
        return array_map(static fn(array $z): array => ['h' => (string)$z['code_hash'], 'nr' => (int)$z['nr'], 'ab' => (int)Zeit::punkt($z['ab'] !== '' ? (string)$z['ab'] : Zeit::tagVon((int)$z['zeit']), 0), 'bis' => (int)Zeit::punkt((string)$z['bis'], 1440)] + ($z['ende'] !== '' ? ['ende' => (int)Zeit::punkt((string)$z['ende'], 1440)] : []),
            Speicher::zeilen('SELECT l.code_hash, l.ab, l.ende, l.bis, l.zeit, a.nr FROM terminlinks l JOIN terminarten a ON a.kennung = l.terminart WHERE l.stand IN ' . self::OFFEN . ' AND l.bis >= ? ORDER BY l.id LIMIT ' . self::HOECHSTENS_ALLE, [Zeit::heute()]));
    }

    /** In der Schreibsperre von Online::schritt, bevor das Angebot gerechnet wird: abgelaufene beenden, bestätigte freigeben, was zu lange dauert, abbrechen. @param array<string,mixed>|null $ist Online::ist() */
    public static function schritt(\PraxisherzModul $k, ?array $ist): void {
        $jetzt = Zeit::jetzt();
        foreach (Speicher::zeilen('SELECT * FROM terminlinks WHERE stand IN ' . self::OFFEN) as $l) {
            $id = (int)$l['id']; $alt = $jetzt - (int)$l['zeit'];
            $ohneSms = !self::inAnderer((string)$l['quelle']) && $l['job'] === '';
            if ($l['bis'] < Zeit::heute()) self::aendern($id, ['stand' => 'abgelaufen']);
            elseif ($l['stand'] === 'wartet' && $ist && $ist['ok'] && (int)$l['folge'] > 0 && $ist['folge'] >= (int)$l['folge']) self::aendern($id, ['stand' => 'offen']);
            elseif ($l['stand'] === 'wartet' && $alt >= self::STILL && ((int)$l['folge'] > 0 || !Online::bereit($ist))) self::aendern($id, ['stand' => 'fehler', 'meldung' => 'Die Homepage antwortet nicht. Es ging keine SMS hinaus.']);
            elseif ($l['stand'] === 'wartet' && $alt >= self::OHNE_ZEIT) self::aendern($id, ['stand' => 'fehler', 'meldung' => self::KEINE_ZEIT]);
            elseif ($ohneSms && $alt >= self::OHNE_ZEIT && !Online::halt() && !self::wahl($l)) self::aendern($id, ['stand' => 'fehler', 'meldung' => self::KEINE_ZEIT]);
            elseif ($ohneSms && $alt >= self::OHNE_ZEIT && Online::halt()) self::aendern($id, ['stand' => 'fehler', 'meldung' => 'Die Online-Buchung ist angehalten. Es ging keine SMS hinaus.']);
        }
    }

    /** Steht draußen gerade mindestens eine Zeit, die mit diesem Link wählbar ist? Zwischen Bestätigung und SMS kann viel liegen, zum Beispiel ein Ausfall: Dann führte der Link auf eine leere Seite. */
    private static function wahl(array $l): bool { return Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND stand = 'angeboten' AND tag >= ? AND (? = '' OR tag <= ?) AND bis > CAST(? AS INTEGER)", [$l['terminart'], $l['ab'], $l['ende'], $l['ende'], Zeit::jetzt()]) > 0; }

    /** Am Ende von OnlineAngebot::rechnen: Ab welcher Fassung stehen ein neuer Link und mindestens eine passende Zeit zusammen auf der Homepage? Erst wenn sie die bestätigt, geht die SMS hinaus. */
    public static function draussen(int $folge): void {
        if (OnlineArten::kann()) foreach (Speicher::zeilen("SELECT * FROM terminlinks WHERE stand = 'wartet' AND folge = 0") as $l)
            if (self::wahl($l)) Speicher::tun('UPDATE terminlinks SET folge = CAST(? AS INTEGER) WHERE id = ?', [$folge, $l['id']]);
    }

    /**
     * Nach der Schreibsperre: bestätigte Links per SMS verschicken, jede höchstens einmal: erst beansprucht, dann abgelegt; Stand der SMS nachlesen, Standdateien schreiben. „Rückgängig“ muss vorher vorbei sein.
     * Links aus einer Absage oder dem Recall stehen in deren Nachricht und gehen hier nicht hinaus.
     */
    public static function versenden(\PraxisherzModul $k): void {
        $jetzt = Zeit::jetzt();
        if (!Online::halt()) foreach (Speicher::zeilen("SELECT * FROM terminlinks WHERE stand = 'offen' AND sms = 'wartet' AND job = '' AND quelle NOT IN " . self::IN_ANDERER . " AND zeit <= CAST(? AS INTEGER) ORDER BY id LIMIT 30", [$jetzt - $k->rueckWarten()]) as $l) {
            if (Nachricht::platz() < 1) break;                                                         // in der nächsten Stunde weiter
            if (!self::wahl($l)) continue;                                                             // inzwischen ist nichts mehr frei: warten, sonst sagt es schritt() dem Team
            if (!Speicher::tun("UPDATE terminlinks SET job = ?, geaendert = ? WHERE id = ? AND job = '' AND stand = 'offen'", [self::ABGELEGT, $jetzt, $l['id']])) continue;
            try { Speicher::tun('UPDATE terminlinks SET job = ? WHERE id = ?', [$k->smsSenden(self::auf($k, $l)['handy'], self::text($k, (string)$l['bis'], self::code($k, (string)$l['kennung']))), $l['id']]); }
            catch (\Throwable $e) { self::gescheitert((int)$l['id'], $e instanceof \RuntimeException || $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Nicht verschickt.'); }
        }
        foreach (Speicher::zeilen("SELECT * FROM terminlinks WHERE job <> '' AND sms = 'wartet' ORDER BY id LIMIT 100") as $l) {
            $s = $l['job'] !== self::ABGELEGT ? $k->nachricht((string)$l['job']) : ['stand' => 'unbekannt', 'meldung' => ''];
            if ($s['stand'] === 'gesendet') self::aendern((int)$l['id'], ['sms' => 'gesendet']);
            elseif ($s['stand'] === 'fehler') self::gescheitert((int)$l['id'], (string)$s['meldung']);
            elseif ($s['stand'] === 'unbekannt' && $jetzt - (int)$l['geaendert'] > ($l['job'] === self::ABGELEGT ? self::STILL : 3600)) self::gescheitert((int)$l['id'], 'Nicht bekannt, ob die SMS verschickt wurde.');
        }
        self::meldeStand();
    }

    /** Die SMS kam nicht hinaus: Der Link gilt nicht mehr, das Team schaut nach. Wer schon gebucht hat, bleibt gebucht. */
    private static function gescheitert(int $id, string $meldung): void {
        self::aendern($id, ['sms' => 'fehler', 'meldung' => mb_substr($meldung, 0, 300)] + (self::eins($id)['stand'] === 'offen' ? ['stand' => 'fehler'] : []));
    }

    // ---- Der Patient wählt ------------------------------------------------------------------------------------------

    /** Link zu dem Code aus einem Paket, null = diesen Code gab es nie. Ist er inzwischen zurückgezogen oder abgelaufen, zählt die Buchung trotzdem: Der Patient hat sie schon auf dem Bildschirm. @return array<string,mixed>|null */
    public static function zumCode(mixed $code): ?array { return is_string($code) && preg_match('/^[A-Za-z0-9_-]{22}$/D', $code) ? Speicher::zeile('SELECT * FROM terminlinks WHERE code_hash = ?', [self::hash($code)]) : null; }

    /**
     * Galt der Link für diese Buchung? Das Plugin prüft nur, was offen neben dem Paket steht; im Paket selbst kann ein anderer Code stecken: schon benutzt, längst beendet, für eine andere
     * Terminart oder erst später. Wer gerade wählte, als der Link beendet wurde, hat recht. $eingang = wann das Paket auf dem Webspace ankam.
     */
    private static function galt(array $l, ?array $z, int $beginn, int $eingang): bool {
        return $l['stand'] !== 'gebucht' && ($z === null || $z['terminart'] === $l['terminart']) && Zeit::tagVon($beginn) >= $l['ab'] && ($l['ende'] === '' || Zeit::tagVon($beginn) <= $l['ende']) && $eingang < (int)Zeit::punkt((string)$l['bis'], 1440) + self::NOCH
            && (in_array($l['stand'], ['wartet', 'offen', 'abgelaufen', 'fehler'], true) || $eingang < (int)$l['geaendert'] + self::NOCH);
    }

    /** Buchung über einen Terminlink (in der Schreibsperre von OnlineEingang::annehmen): Termin anlegen, Link verbrauchen, Anliegen im Telefon erledigen. Galt er dafür nicht, bleibt er, wie er ist, und das Team schaut nach. @return int Nummer des Termins */
    public static function buchen(\PraxisherzModul $k, array $l, array $d, string $buchung, ?array $z, int $beginn, int $eingang): int {
        if (!self::galt($l, $z, $beginn, $eingang)) return Termine::online($k, $d, $buchung, $z, $beginn, ['galt' => false] + $l);
        // Zuerst „gebucht“: Der neue Termin beendet sonst jeden offenen Link dieses Patienten als erledigt (ueberholt)
        self::aendern((int)$l['id'], ['stand' => 'gebucht']);
        $id = Termine::online($k, $d, $buchung, $z, $beginn, $l);
        self::aendern((int)$l['id'], ['termin' => $id]);
        if ($l['quelle'] === 'absage') Ausfall::anliegenFolgt($id);
        if (Mehrere::hinweise($id)) Klaeren::melden('abstand', $id);
        if ($l['vorgang'] !== '') Anliegen::verbindenWennFrei((string)$l['vorgang'], $id, (string)$l['fuer']);
        return $id;
    }

    /** Wer über den Link bucht, tippt nichts ein: Patient, Angaben und Anlässe stehen hier. @param array<string,mixed> $link Zeile aus terminlinks @return array{0:array<string,string>, 1:array<string,mixed>, 2:list<int>} wie Angaben::online() */
    public static function angaben(\PraxisherzModul $k, array $link): array {
        $d = self::auf($k, $link);
        return [Termine::patientVon($k, (int)$link['person']), ['handy' => $d['handy'], 'handy_von' => $d['handy_von'], 'anlass' => $d['anlass'], 'beratung' => false, 'rezept' => false, 'au' => null, 'notiz' => '', 'fuer_kind' => false], []];
    }

    /** Dieser Patient hat gerade einen Termin derselben Art bekommen (in der Schreibsperre von Termine::anlegen, auch nach einer Buchung über den Link selbst): Ein offener Link gilt nicht mehr, ein vergeblicher ist erledigt. */
    public static function ueberholt(int $person, string $art): void {
        foreach (Speicher::zeilen("SELECT id FROM terminlinks WHERE person = ? AND terminart = ? AND stand IN ('wartet', 'offen', 'abgelaufen', 'fehler')", [$person, $art]) as $l) self::aendern((int)$l['id'], ['stand' => 'erledigt']);
    }

    /** Zu diesem Anliegen hat das Team gerade selbst einen Termin vergeben, vielleicht in einer anderen Terminart: Ein offener Link dazu gilt nicht mehr. */
    public static function anliegenHat(string $vorgang): void {
        foreach (Speicher::zeilen('SELECT id FROM terminlinks WHERE vorgang = ? AND stand IN ' . self::OFFEN, [$vorgang]) as $l) self::aendern((int)$l['id'], ['stand' => 'erledigt']);
    }

    // ---- Zurücknehmen -----------------------------------------------------------------------------------------------

    /** „Zurückziehen“: geht immer, solange niemand gewählt hat. Zweimal geklickt ist dasselbe. @return string Meldung */
    public static function zurueckziehen(\PraxisherzModul $k, int $id, string $wer): string {
        return Speicher::schreiben(static function () use ($k, $id, $wer): string {
            $l = self::eins($id);
            if ($l['stand'] === 'gebucht') throw new \InvalidArgumentException('Der Patient hat schon einen Termin gewählt. Bitte dort absagen.');
            if (!in_array($l['stand'], ['wartet', 'offen'], true)) return 'Der Terminlink gilt nicht mehr.';
            $still = self::smsHolen($k, $l);
            self::aendern($id, ['stand' => 'zurueck', 'wer' => mb_substr($wer, 0, 120), 'zeit' => Zeit::jetzt()]);
            return $still ? 'Terminlink zurückgezogen. Es ging keine SMS hinaus.' : 'Terminlink zurückgezogen. Der Patient hat die SMS schon. Der Link darin gilt nicht mehr.';
        });
    }

    // ---- In der Absage (Absage) -------------------------------------------------------------------------------------

    /** Link für eine Absage, die jetzt hinausgeht; null = die Homepage hat ihn noch nicht bestätigt, er gilt nicht mehr, oder inzwischen ist keine Zeit mehr frei: Dann geht sie ohne ihn hinaus. @return array{adresse:string, bis:string}|null */
    public static function inAbsage(\PraxisherzModul $k, int $id): ?array {
        $l = $id ? Speicher::zeile("SELECT kennung, terminart, ab, ende, bis FROM terminlinks WHERE id = ? AND stand = 'offen' AND bis >= ?", [$id, Zeit::heute()]) : null;
        return $l && self::wahl($l) && ($a = self::adresse(self::code($k, (string)$l['kennung']))) !== '' ? ['adresse' => $a, 'bis' => (string)$l['bis']] : null;
    }

    /** Diese Nachricht (nachrichten.id) kommt nicht oder ohne ihren Link an, oder der Termin gilt wieder: Ein Link, den es nur für sie gab, endet. Steht er noch in einer anderen, oder hat ihn das Team geschickt, bleibt er. */
    public static function absageEndet(int $nachricht): void {
        $l = Speicher::zeile("SELECT l.id FROM nachrichten n JOIN terminlinks l ON l.id = n.link WHERE n.id = ? AND l.quelle = 'absage' AND l.stand IN " . self::OFFEN
            . " AND NOT EXISTS(SELECT 1 FROM nachrichten x WHERE x.link = l.id AND x.id <> n.id AND x.stand IN ('wartet', 'gesendet'))", [$nachricht]);
        if ($l) self::aendern((int)$l['id'], ['stand' => 'zurueck']);
    }

    /** „Rückgängig“ nach „Link schicken“ (rueck.link). @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, int $id, string $wer): string {
        $l = self::eins($id);
        if (in_array($l['stand'], ['wartet', 'offen'], true) && !self::smsHolen($k, $l)) throw new \InvalidArgumentException('Die SMS ist schon verschickt. Sie können den Link zurückziehen.');
        return str_replace('Terminlink zurückgezogen.', 'Zurückgenommen.', self::zurueckziehen($k, $id, $wer));
    }

    /** „Erledigt“ unter „Bitte klären“: räumt nur die Zeile dort weg; ein Anliegen im Telefon bleibt offen, bis es dort jemand erledigt. */
    public static function wegraeumen(int $id): void { Speicher::tun("UPDATE terminlinks SET folge = CAST(? AS INTEGER) WHERE id = ? AND stand IN ('abgelaufen', 'fehler')", [self::WEG, $id]); }

    /** „Termin vergeben“ zu einem Link, den niemand benutzt hat: Patient, Nummer und Anlass stehen dann schon da, in der Adresse nur eine Kennung. @return string Ziel innerhalb des Moduls */
    public static function selbstVergeben(\PraxisherzModul $k, int $id, string $login): string {
        $l = self::eins($id); $d = self::auf($k, $l);
        return '/vergeben?art=' . $l['terminart'] . '&vorgang=' . Anliegen::merkenDaten($k, ['vorgang' => (string)$l['vorgang'], 'fuer' => (string)$l['fuer'], 'patient' => Termine::patientVon($k, (int)$l['person']), 'handy' => $d['handy'], 'rueckruf' => '', 'anlass' => $d['anlass'], 'rezept' => false, 'au' => false], $login);
    }

    // ---- Für die Seiten ---------------------------------------------------------------------------------------------

    /** Links, die niemand benutzt hat oder die nicht ankamen, noch nicht weggeräumt; ältester zuerst. Aus einer Absage oder dem Recall nie: Darum kümmern sich Telefonliste und Recall. @return list<array<string,mixed>> */
    public static function vergeblich(): array {
        return Speicher::zeilen("SELECT l.*, a.name AS art_name FROM terminlinks l JOIN terminarten a ON a.kennung = l.terminart WHERE l.stand IN ('abgelaufen', 'fehler') AND l.quelle NOT IN " . self::IN_ANDERER . " AND l.folge <> CAST(? AS INTEGER) AND l.geaendert > CAST(? AS INTEGER) ORDER BY l.id", [self::WEG, Zeit::jetzt() - self::ZEIGEN * 86400]);
    }

    public static function zahlUnterwegs(): int { return Speicher::zahl('SELECT COUNT(*) FROM terminlinks WHERE stand IN ' . self::OFFEN); }

    /** Alle der letzten 30 Tage, Offene zuerst. @return list<array<string,mixed>> */
    public static function liste(): array {
        return Speicher::zeilen('SELECT l.*, a.name AS art_name, a.symbol, t.tag AS termin_tag, t.beginn AS termin_beginn FROM terminlinks l JOIN terminarten a ON a.kennung = l.terminart LEFT JOIN termine t ON t.id = l.termin
            WHERE l.stand IN ' . self::OFFEN . ' OR l.geaendert > CAST(? AS INTEGER) ORDER BY l.stand IN ' . self::OFFEN . ' DESC, l.id DESC LIMIT 300', [Zeit::jetzt() - self::ZEIGEN * 86400]);
    }

    /** Für den Prüfwert der Tagesliste: ändert sich mit jedem Link, der etwas zu zeigen hat. */
    public static function pruefwert(): string {
        $z = (array)Speicher::zeile("SELECT COUNT(*) AS n, COALESCE(SUM(stand IN ('wartet', 'offen')), 0) AS o, COALESCE(SUM(stand IN ('abgelaufen', 'fehler') AND quelle NOT IN " . self::IN_ANDERER . " AND folge <> CAST(? AS INTEGER)), 0) AS v FROM terminlinks", [self::WEG]);
        return $z['n'] ? $z['o'] . '.' . $z['v'] : '';
    }

    /** Zeilen für Seitenleiste und Startseite, nie mit Patient. @return list<array<string,mixed>> */
    public static function hinweise(\PraxisherzModul $k, string $base): array {
        $n = count(self::vergeblich());
        return $n ? [['titel' => 'Terminlinks', 'text' => $n === 1 ? '1 Terminlink nicht benutzt' : $n . ' Terminlinks nicht benutzt', 'marke' => 'Link', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/']] : [];
    }

    /** Alte Links löschen (stündliche Pflege, in der Schreibsperre), mit ihrer Standdatei. */
    public static function loeschen(): void {
        if (($grenze = kal_modul()->fristen()->grenze('terminlinks', null, Zeit::jetzt())) !== null) {
            $alt = [$grenze];
            foreach (Speicher::zeilen("SELECT vorgang FROM terminlinks WHERE vorgang <> '' GROUP BY vorgang HAVING MAX(geaendert) < CAST(? AS INTEGER)", $alt) as $z) Anliegen::standWeg((string)$z['vorgang'], 'links');
            Speicher::tun('DELETE FROM terminlinks WHERE stand NOT IN ' . self::OFFEN . ' AND geaendert < CAST(? AS INTEGER)', $alt);
        }
        Speicher::tun('UPDATE terminlinks SET termin = NULL WHERE termin IS NOT NULL AND termin NOT IN (SELECT id FROM termine)');
    }

    // ---- Anliegen im Telefon ----------------------------------------------------------------------------------------

    /** Was das Telefon am Anliegen anbieten darf, null = nichts. art = feste Nummer der Terminart (terminarten.nr). @return array{arten:list<array{art:int, name:string}>, sms:string, zeichen:int, bis:string}|null */
    public static function angebot(\PraxisherzModul $k, array $patient): ?array {
        $arten = [];
        foreach (OnlineArten::liste() as $a) if (self::grund($k, $a) === '' && self::frei($k, $a, '', self::MINDEST) >= self::MINDEST) $arten[(int)$a['pos'] * 1000 + (int)$a['nr']] = ['art' => (int)$a['nr'], 'name' => (string)$a['name']];
        ksort($arten);
        return $arten ? ['arten' => array_values($arten), 'sms' => $t = self::text($k, self::bis()), 'zeichen' => self::zeichen($t), 'bis' => self::bis()] : null;
    }

    /** Schritt „link“ von POST /kalender/anliegen: Knopf „Link schicken“ am Anliegen. @param array<string,mixed> $in code, art, stimmt @return array<string,mixed> */
    public static function ausAnliegen(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $d = Anliegen::lesen($in['code'] ?? null, $login);
        $a = is_int($in['art'] ?? null) ? Speicher::zeile('SELECT * FROM terminarten WHERE nr = ?', [$in['art']]) : null;
        if (!$a) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr. Es wurde nichts verschickt.');
        if (($schon = Anliegen::schon($d['vorgang'])) !== '') throw new Schon($schon . ' Es wurde nichts verschickt.');
        if ($d['handy'] === '') throw new \InvalidArgumentException('Am Anliegen steht keine Handynummer. Es wurde nichts verschickt.');
        if (!empty($in['stimmt']) && $d['stimmt']) Kontakt::bestaetigen($d['patient'], $d['handy'], $wer);
        $id = self::anlegen($k, ['terminart' => $a['kennung'], 'quelle' => 'anliegen', 'vonSelbst' => true] + array_intersect_key($d, array_flip(['patient', 'vorgang', 'fuer', 'kennung', 'anlass'])) + Kontakt::angabe($d['patient'], $d['handy'], 'telefon'), $wer);
        Rueckgaengig::merken($login, 'link', [], [], '', 0, $id);
        self::meldeStand();                                                                           // vor der Antwort: Das Telefon glaubt nur der Datei
        Online::anstossen($k);
        return self::antwort($k, self::eins($id));
    }

    /** @return array{stand:string, bis:string, wann_bis:string, sms:string, rueck:int, grund:string} */
    private static function antwort(\PraxisherzModul $k, array $l): array {
        return ['stand' => 'link', 'bis' => (string)$l['bis'], 'wann_bis' => Zeit::kurz((string)$l['bis']), 'sms' => (string)$l['sms'], 'rueck' => $l['job'] === '' && in_array($l['stand'], ['wartet', 'offen'], true) ? $k->rueckRest((int)$l['zeit'], Zeit::jetzt()) : 0, 'grund' => (string)$l['meldung']];
    }

    /** Für Anliegen::stand: Entstand aus diesem Klick ein Link? null = nein. @return array<string,mixed>|null */
    public static function stand(\PraxisherzModul $k, string $kennung): ?array {
        $l = self::zurKennung($kennung);
        if (!$l || $l['vorgang'] === '') return null;
        self::meldeStand();
        return $l['stand'] === 'zurueck' ? ['stand' => 'zurueck'] : self::antwort($k, $l);
    }

    /** Schritt „link-zurueck“ von POST /kalender/anliegen; zweimal geschickt ist dieselbe Antwort. @param array<string,mixed> $in vorgang @return array{stand:string, sms:string} */
    public static function anliegenZurueck(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $l = is_string($in['vorgang'] ?? null) && preg_match(Anliegen::VORGANG, $in['vorgang']) ? Speicher::zeile('SELECT * FROM terminlinks WHERE vorgang = ? ORDER BY id DESC LIMIT 1', [$in['vorgang']]) : null;
        if (!$l) throw new \InvalidArgumentException('Zu diesem Anliegen gibt es keinen Terminlink mehr.');
        self::zurueckziehen($k, (int)$l['id'], $wer);
        self::meldeStand();
        Online::anstossen($k);
        return ['stand' => 'zurueck', 'sms' => (string)self::eins((int)$l['id'])['sms']];
    }

    /** Standdateien links/<Anliegen>.json schreiben, die fehlen oder nicht mehr stimmen; ohne Patient, Terminart und Code. Je Anliegen zählt der neueste Link. Wirft nie: Der nächste Aufruf holt es nach. */
    public static function meldeStand(): void {
        try {
            $offen = static fn(): array => array_filter(Speicher::zeilen("SELECT * FROM terminlinks l WHERE vorgang <> '' AND id = (SELECT MAX(id) FROM terminlinks WHERE vorgang = l.vorgang)"), static fn(array $l): bool => (int)$l['gemeldet'] !== (int)$l['fassung'] || !Anliegen::standDa((string)$l['vorgang'], 'links'));
            if (!Anliegen::ordnerDa() || !$offen()) return;
            Speicher::schreiben(static function () use ($offen): void {
                foreach ($offen() as $l) if (Anliegen::ablegen((string)$l['vorgang'], ['format' => 1, 'fassung' => (int)$l['fassung'], 'vorgang' => (string)$l['vorgang'], 'stand' => $l['stand'] === 'ersetzt' ? 'zurueck' : (string)$l['stand'], 'bis' => (string)$l['bis'], 'sms' => (string)$l['sms'], 'wer' => (string)$l['wer'], 'zeit' => (int)$l['zeit'], 'fuer' => (string)$l['fuer']], 'links'))
                    Speicher::tun('UPDATE terminlinks SET gemeldet = fassung WHERE id = ?', [$l['id']]);
            });
        } catch (\Throwable $e) { error_log('kalender: Stand des Terminlinks für das Telefon: ' . get_class($e)); }
    }
}
