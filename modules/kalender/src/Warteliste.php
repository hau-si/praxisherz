<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Warteliste: Wer gern früher käme, wird mit seinen Wunschzeiten vorgemerkt. Wird etwas frei, bekommt es einer nach dem anderen per SMS angeboten. Ein Angebot ist ein gewöhnlicher Termin, der bis zur
 * Frist gehalten wird: So bekommt ihn niemand sonst. Meldet sich der Patient nicht, wird die Zeit wieder frei. Vorgabe aus; „von selbst“ verschickt nur, solange die Praxis bis zum Ende der Frist offen ist.
 * Eine SMS geht nur an eine hinterlegte oder vom Team geprüfte Nummer. Zu- und absagen kann der Patient nur am Telefon; einen Link gibt es nicht.
 */
final class Warteliste {
    public const MODI = ['' => 'Aus', 'vorschlagen' => 'Das Team bietet an', 'selbst' => 'Von selbst anbieten'];
    /** Minuten, die ein Angebot gilt */
    public const FRISTEN = [30 => '30 Minuten', 60 => '1 Stunde', 120 => '2 Stunden', 180 => '3 Stunden'];
    /** So viel Zeit (Sekunden) bleibt nach der Frist mindestens bis zum Termin. */
    private const WEG = 3600;
    /** So viele Tage voraus wird gesucht. */
    private const VORAUS = 28;
    /** Nach so vielen Angeboten ohne Zusage fragt nichts mehr von selbst. */
    public const VERSUCHE = 3;
    /** Höchstens so viele Angebote je Lauf */
    private const JE_LAUF = 5;

    public static function modus(): string { return isset(self::MODI[$m = Speicher::wert('warte_modus')]) ? $m : ''; }
    public static function an(): bool { return self::modus() !== ''; }
    public static function frist(): int { return isset(self::FRISTEN[$f = (int)Speicher::wert('warte_frist', '120')]) ? $f : 120; }

    public static function einstellen(mixed $modus, mixed $frist): void {
        if (!is_string($modus) || !isset(self::MODI[$modus]) || !is_scalar($frist) || !isset(self::FRISTEN[(int)$frist])) throw new \InvalidArgumentException('Bitte eine der angezeigten Möglichkeiten wählen.');
        Speicher::setzen('warte_modus', $modus);
        Speicher::setzen('warte_frist', (string)(int)$frist);
        self::markeSetzen();
    }

    /** Der Dienst läuft nur, solange er etwas zu tun haben kann: Ein Angebot läuft, oder es soll von selbst angeboten werden und jemand wartet. */
    public static function marke(): string { return Speicher::$data . '/warteliste.an'; }
    public static function markeSetzen(): void {
        $an = Speicher::zahl("SELECT COUNT(*) FROM warteliste WHERE stand = 'angeboten'" . (self::modus() === 'selbst' ? " OR (stand = 'wartet' AND bis >= ?)" : ''), self::modus() === 'selbst' ? [Zeit::heute()] : []) > 0;
        if ($an !== is_file(self::marke())) { if ($an) @file_put_contents(self::marke(), "1\n"); else @unlink(self::marke()); }
    }

    // ---- Vormerken --------------------------------------------------------------------------------------------------

    /** Patient vormerken. $in: terminart, patient, handy, warte_bis (Tage, 0 = bis auf Weiteres), warte_ab (Tag, leer = sofort), warte_tage[] (1–7), warte_haelfte ('' | vm | nm), warte_notiz. Steht er schon da, gelten die neuen Wünsche. @return array{id:int, neu:bool} */
    public static function vormerken(\PraxisherzModul $k, array $in, string $wer): array {
        if (!self::an()) throw new \InvalidArgumentException('Die Warteliste ist ausgeschaltet.');
        $art = Terminarten::eine(is_string($in['terminart'] ?? null) ? $in['terminart'] : '');
        if (!$art || !(int)$art['aktiv']) throw new \InvalidArgumentException('Bitte eine Terminart wählen.');
        $p = Angaben::patient(is_array($in['patient'] ?? null) ? $in['patient'] : []);
        $frist = WartelisteFrist::lesen($in);
        $w = array_values(array_intersect(range(1, 7), array_map('intval', array_filter(is_array($in['warte_tage'] ?? null) ? $in['warte_tage'] : [], 'is_scalar'))));
        $h = in_array($in['warte_haelfte'] ?? '', ['vm', 'nm'], true) ? $in['warte_haelfte'] : '';
        $notiz = is_string($in['warte_notiz'] ?? null) ? mb_substr(trim((string)preg_replace('/\s+/u', ' ', $in['warte_notiz'])), 0, 200) : '';
        $daten = $k->verschluesseln((string)json_encode(Kontakt::angabe($p, $in['handy'] ?? '', 'team') + ['notiz' => $notiz], JSON_UNESCAPED_UNICODE), 'termin');
        self::abgleichen($k);                                                                       // hat er inzwischen einen Termin bekommen, beginnt das Warten neu
        $e = Speicher::schreiben(static function () use ($k, $art, $p, $frist, $w, $h, $daten, $wer): array {
            $person = Termine::person($k, $p);
            $da = Speicher::zeile("SELECT id, stand FROM warteliste WHERE person = ? AND terminart = ? AND stand IN ('wartet', 'angeboten')", [$person, $art['kennung']]);
            $werte = [$daten, $frist['von'], $frist['bis'], WartelisteFrist::zeiten($w, $h, $frist['dauer']), mb_substr($wer, 0, 120)];                         // „Noch aktuell?“ zählt ab von: neu vorgemerkt ist auch eine Antwort
            if ($da) {
                Speicher::tun('UPDATE warteliste SET daten = ?, von = ?, bis = ?, zeiten = ?, wer = ? WHERE id = ?', [...$werte, $da['id']]);
                if ($da['stand'] === 'wartet') Speicher::tun("UPDATE warteliste SET abgelehnt = '[]' WHERE id = ?", [$da['id']]);
                return ['id' => (int)$da['id'], 'neu' => false];
            }
            Speicher::tun("INSERT INTO warteliste(person, terminart, stand, zeit, daten, von, bis, zeiten, wer) VALUES(?, ?, 'wartet', ?, ?, ?, ?, ?, ?)", [$person, $art['kennung'], Zeit::jetzt(), ...$werte]);
            return ['id' => (int)Speicher::pdo()->lastInsertId(), 'neu' => true];
        });
        self::markeSetzen();
        return $e;
    }

    /** Von der Liste nehmen; ein laufendes Angebot muss vorher zu- oder abgesagt sein. */
    public static function streichen(int $id): void {
        if (!self::beenden($id, 'weg') && Speicher::zahl("SELECT COUNT(*) FROM warteliste WHERE id = ? AND stand = 'angeboten'", [$id])) throw new \InvalidArgumentException('Hier läuft gerade ein Angebot. Bitte zuerst „Nimmt an“ oder „Passt nicht“ anklicken.');
        self::markeSetzen();
    }

    /** $angebot = nur dieses laufende Angebot, 0 = nur, wer noch wartet: Der Dienst kann in demselben Augenblick anbieten oder freigeben. @return bool false = steht nicht mehr so da */
    private static function beenden(int $id, string $stand, int $angebot = 0): bool {
        return Speicher::schreiben(static function () use ($id, $stand, $angebot): bool {
            $ja = Speicher::tun("UPDATE warteliste SET stand = ?, beendet = ? WHERE id = ? AND " . ($angebot ? "stand = 'angeboten' AND angebot = ?" : "stand = 'wartet'"), [$stand, Zeit::jetzt(), $id, ...($angebot ? [$angebot] : [])]) > 0;
            if ($ja && $angebot && $stand === 'fertig') { Termine::zugesagt($angebot); RecallTermin::warteliste($angebot); }
            return $ja;
        });
    }

    // ---- Lesen ------------------------------------------------------------------------------------------------------

    /** Zahl der Wartenden und der laufenden Angebote. @return array{wartet:int, angeboten:int} */
    public static function zahlen(): array {
        $z = Speicher::zeile("SELECT COALESCE(SUM(stand = 'wartet'), 0) AS w, COALESCE(SUM(stand = 'angeboten'), 0) AS a FROM warteliste WHERE stand IN ('wartet', 'angeboten')");
        return ['wartet' => (int)$z['w'], 'angeboten' => (int)$z['a']];
    }

    /** Bis wann gilt das Angebot, das dieser Termin ist? 0 = er ist keines */
    public static function bisFuer(int $termin): int { return (int)(Speicher::zeile("SELECT angebot_bis FROM warteliste WHERE angebot = ? AND stand = 'angeboten'", [$termin])['angebot_bis'] ?? 0); }

    /** @return array<string,mixed> Zeile mit Patient, Nummer und Notiz */
    private static function lesen(\PraxisherzModul $k, array $z): array {
        $d = (array)json_decode((string)$k->entschluesseln((string)$z['daten'], 'termin'), true) + ['handy' => '', 'handy_von' => '', 'notiz' => ''];
        $w = (array)json_decode((string)$z['zeiten'], true) + ['tage' => [], 'haelfte' => '', 'dauer' => Zeit::abstand((string)$z['von'], (string)$z['bis']), 'gefragt' => 0];
        $art = Terminarten::eine((string)$z['terminart']) ?? ['name' => (string)$z['terminart'], 'symbol' => 'kalender'];
        return ['id' => (int)$z['id'], 'person' => (int)$z['person'], 'terminart' => (string)$z['terminart'], 'art_name' => (string)$art['name'], 'symbol' => (string)$art['symbol'], 'patient' => Termine::patientVon($k, (int)$z['person']), 'handy' => (string)$d['handy'], 'handy_von' => (string)$d['handy_von'],
            'notiz' => (string)$d['notiz'], 'von' => (string)$z['von'], 'bis' => (string)$z['bis'], 'tage' => array_map('intval', (array)$w['tage']), 'haelfte' => (string)$w['haelfte'], 'dauer' => (int)$w['dauer'], 'gefragt' => (int)$w['gefragt'], 'stand' => (string)$z['stand'], 'zeit' => (int)$z['zeit'], 'angebot' => (int)$z['angebot'], 'angebot_bis' => (int)$z['angebot_bis'],
            'abgelehnt' => array_map('intval', (array)json_decode((string)$z['abgelehnt'], true)), 'wer' => (string)$z['wer']];
    }

    /** Alle, die warten oder gerade ein Angebot haben; wer am längsten wartet, zuerst. @return list<array<string,mixed>> */
    public static function liste(\PraxisherzModul $k): array {
        return array_map(static fn(array $z): array => self::lesen($k, $z), Speicher::zeilen("SELECT * FROM warteliste WHERE stand IN ('wartet', 'angeboten') ORDER BY stand = 'wartet', zeit, id"));
    }

    public static function eine(\PraxisherzModul $k, int $id): ?array { return ($z = Speicher::zeile('SELECT * FROM warteliste WHERE id = ?', [$id])) ? self::lesen($k, $z) : null; }

    /** Wohin geht die SMS an diesen Wartenden? Wie Kontakt::sms, mit der Nummer aus dem Verzeichnis, wenn beim Vormerken keine angegeben wurde. */
    public static function sms(array $w): array {
        $t = ['patient' => $w['patient'], 'handy' => $w['handy'], 'handy_von' => $w['handy_von']];
        if ($t['handy'] === '' && ($e = Kontakt::eintrag($w['patient']))) $t = ['handy' => (string)\Praxisherz\Core\Verzeichnis::eigenerKontakt($e)['handy'], 'handy_von' => 'verzeichnis'] + $t;
        return Kontakt::sms($t);
    }

    /** Warum bekommt er kein Angebot per SMS? '' = es geht */
    public static function ohneSms(array $w): string {
        $s = self::sms($w);
        return match (true) { $s['grund'] !== '' => $s['grund'], $s['keine'] => 'Der Patient möchte keine SMS.', !Kontakt::vonSelbst($s) => 'Die Handynummer ist nicht eindeutig.', default => '' };
    }

    // ---- Was passt? -------------------------------------------------------------------------------------------------

    /**
     * Freie Zeiten, die zu den Wünschen passen, früheste zuerst: noch nicht angeboten, nicht gerade von ihm selbst abgesagt oder verlegt und so weit weg, dass Frist und Weg hineinpassen. Von selbst
     * kommt nur, was vor dem Termin liegt, den er schon hat. $merk = schon gerechnete Tage je Terminart. $auchOnline = auch Zeiten, die gerade online angeboten sind: Das Team holt sie erst (wie beim
     * Vergeben). $jeTag = höchstens so viele an einem Tag, 0 = egal.
     * @return list<array{beginn:int, tag:string, uhr:string, online:bool}>
     */
    public static function passend(array $w, array $paket, int $anzahl, array &$merk, bool $auchOnline = false, int $jeTag = 0): array {
        $o = []; $ab = Zeit::jetzt() + self::frist() * 60 + self::WEG;
        $bis = min($w['bis'], Zeit::plus(Zeit::heute(), self::VORAUS));
        if ($bis < Zeit::heute()) return [];
        [$weg, $hat] = self::eigene($w);
        for ($tag = max($w['von'], Zeit::heute()); $tag <= $bis && count($o) < $anzahl; $tag = Zeit::plus($tag, 1)) {
            if ($w['tage'] && !in_array(Zeit::wochentag($tag), $w['tage'], true)) continue;
            $n = 0;
            foreach ($merk[$w['terminart']][$tag] ??= self::freie($w['terminart'], $tag, $paket) as $p) {
                if ($p['beginn'] < $ab || ($p['online'] && !$auchOnline) || in_array($p['beginn'], $weg, true) || $p['beginn'] >= $hat || ($w['haelfte'] !== '' && ($w['haelfte'] === 'vm') !== ($p['uhr'] < '12:00'))) continue;
                $o[] = $p;
                if (count($o) >= $anzahl || ++$n === $jeTag) break;
            }
        }
        return $o;
    }

    /** @return array{0:list<int>, 1:int} Zeiten, die nicht mehr infrage kommen, und (nur „von selbst“) der letzte Termin dieser Art, den er schon hat */
    private static function eigene(array $w): array {
        $weg = $w['abgelehnt']; $hat = 0;
        foreach (Speicher::zeilen('SELECT id, beginn, stand FROM termine WHERE person = ? AND terminart = ? AND beginn > ?', [$w['person'], $w['terminart'], Zeit::jetzt()]) as $t) {
            if ($t['stand'] === 'verlegt' || ($t['stand'] === 'abgesagt' && Termine::aufWunsch((int)$t['id']))) $weg[] = (int)$t['beginn'];
            elseif (in_array($t['stand'], Termine::OFFEN, true) && (int)$t['id'] !== $w['angebot']) $hat = max($hat, (int)$t['beginn']);
        }
        return [$weg, $hat && self::modus() === 'selbst' ? $hat : PHP_INT_MAX];
    }

    /** @return list<array{beginn:int, tag:string, uhr:string, online:bool}> online = gerade online angeboten, erst holen */
    private static function freie(string $art, string $tag, array $paket): array {
        if (Tagessperre::gilt($tag)) return [];
        return array_values(array_map(static fn(array $p): array => ['beginn' => (int)$p['beginn'], 'tag' => $tag, 'uhr' => (string)$p['uhr'], 'online' => !$p['frei']], array_filter(Frei::tag($art, $tag, $paket)['plaetze'], static fn(array $p): bool => $p['frei'] || VergebenAnsicht::holbar($p))));
    }

    /** Der Patient hat eben einen Termin dieser Terminart bekommen: Er braucht nicht mehr zu warten. @return string Satz für die Meldung, '' = er stand nicht darauf */
    public static function erledigt(\PraxisherzModul $k, int $termin): string {
        $n = Speicher::tun("UPDATE warteliste SET stand = 'fertig', beendet = ? WHERE stand = 'wartet' AND EXISTS (SELECT 1 FROM termine t WHERE t.id = ? AND t.person = warteliste.person AND t.terminart = warteliste.terminart)", [Zeit::jetzt(), $termin]);
        if ($n) self::markeSetzen();
        return $n ? 'Von der Warteliste genommen.' : '';
    }

    /** Eben wurde etwas frei: Wem passt diese Zeit? @return string Satz für die Meldung, '' = niemandem, oder die Warteliste ist aus */
    public static function frei(\PraxisherzModul $k, int $termin): string {
        if (!self::an() || !($t = Speicher::zeile('SELECT terminart, tag, beginn FROM termine WHERE id = ?', [$termin]))) return '';
        $merk = []; $n = 0; $paket = Oeffnung::paket($k);
        foreach (self::liste($k) as $w) {
            if ($w['stand'] !== 'wartet' || $w['terminart'] !== $t['terminart'] || $t['tag'] < $w['von'] || $t['tag'] > $w['bis']) continue;
            if (in_array((int)$t['beginn'], array_column(self::passend(['von' => $t['tag'], 'bis' => $t['tag']] + $w, $paket, 200, $merk), 'beginn'), true)) $n++;
        }
        return $n ? 'Die Zeit passt für ' . ($n === 1 ? 'einen Patienten' : $n . ' Patienten') . ' auf der Warteliste.' . (self::modus() === 'selbst' ? ' Sie wird gleich angeboten.' : '') : '';
    }

    // ---- Anbieten ---------------------------------------------------------------------------------------------------

    public static function text(\PraxisherzModul $k, int $beginn, int $bis): string {
        $wann = Zeit::satz(Zeit::tagVon($beginn), Zeit::uhrVon($beginn));
        $frist = (Zeit::tagVon($bis) === Zeit::heute() ? 'heute' : 'morgen') . ' ' . Zeit::uhrVon($bis) . ' Uhr';
        $tel = Woerter::praxis($k)[1]; $gruss = ' ' . Nachricht::gruss($k);
        return Nachricht::kuerzen(['Ein Termin ist frei: ' . $wann . '. Wir halten ihn bis ' . $frist . ' für Sie frei. Bitte rufen Sie bis dahin an' . ($tel !== '' ? ': ' . $tel : '.') . $gruss,
            'Ein Termin ist frei: ' . $wann . '. Bitte bis ' . $frist . ' anrufen' . ($tel !== '' ? ': ' . $tel : '.') . $gruss, 'Termin frei: ' . Zeit::kurz(Zeit::tagVon($beginn)) . ' ' . Zeit::uhrVon($beginn) . ' Uhr. Bitte bis ' . $frist . ' anrufen.' . $gruss], $wann);
    }

    /** Diese Zeit für ihn halten und die SMS schicken. Geht eines nicht, bleibt alles, wie es war. @return int Nummer des Termins */
    public static function anbieten(\PraxisherzModul $k, int $id, int $beginn, string $wer): int {
        $w = self::eine($k, $id);
        if (!self::an() || !$w || $w['stand'] !== 'wartet') throw new \InvalidArgumentException('Dieser Patient wartet nicht mehr oder hat schon ein Angebot.');
        if (WartelisteFrist::frage($w) === 'vorbei') throw new \InvalidArgumentException('Die Wartezeit ist vorbei. Bitte zuerst „Weiter bis …“ anklicken.');
        if (($g = self::ohneSms($w)) !== '') throw new \InvalidArgumentException($g . ' Bitte anrufen.');
        if ($beginn < Zeit::jetzt() + self::frist() * 60) throw new \InvalidArgumentException('Dafür ist es zu knapp. Bitte anrufen.');
        $bis = Zeit::jetzt() + self::frist() * 60;
        $s = self::sms($w);
        $termin = Speicher::schreiben(static function () use ($k, $w, $beginn, $wer, $bis, $s): int {
            if (Speicher::zahl("SELECT COUNT(*) FROM warteliste WHERE person = ? AND stand = 'angeboten'", [$w['person']])) throw new \InvalidArgumentException('Dieser Patient hat schon ein Angebot.');
            $t = Termine::vergeben($k, ['terminart' => $w['terminart'], 'beginn' => $beginn, 'patient' => $w['patient'], 'handy' => $s['handy'], 'schon' => true, 'angebot' => true, 'notiz' => $w['notiz']], $wer)['id'];
            if (!Speicher::tun("UPDATE warteliste SET stand = 'angeboten', angebot = ?, angebot_bis = CAST(? AS INTEGER) WHERE id = ? AND stand = 'wartet'", [$t, $bis, $w['id']])) throw new \InvalidArgumentException('Dieser Patient hat schon ein Angebot.');
            return $t;
        });
        try { Nachricht::senden($k, $termin, 'neu', $wer, '', false, true, '', self::text($k, $beginn, $bis)); }
        catch (\Throwable $e) {                                                                     // auch bei einer Störung: Ohne SMS weiß niemand von der gehaltenen Zeit
            self::freigeben($k, $w['id'], $termin, $wer, false);
            throw $e;
        }
        self::markeSetzen();
        return $termin;
    }

    /** Das Angebot endet ohne Zusage: Zeit wieder frei, der Patient wartet weiter. $gefragt = er hatte es bekommen, diese Zeit kommt nicht wieder. Er bekommt keine zweite SMS. @return bool false = eben zugesagt oder schon frei, dann bleibt der Termin, wie er ist */
    private static function freigeben(\PraxisherzModul $k, int $id, int $termin, string $wer, bool $gefragt): bool {
        return Speicher::schreiben(static function () use ($k, $id, $termin, $wer, $gefragt): bool {
            if (!Speicher::zahl("SELECT COUNT(*) FROM warteliste WHERE id = ? AND stand = 'angeboten' AND angebot = ?", [$id, $termin])) return false;
            $t = Speicher::zeile('SELECT stand, beginn FROM termine WHERE id = ?', [$termin]);
            if ($t && in_array($t['stand'], ['gebucht', 'vorgemerkt'], true)) Termine::absagen($k, $termin, $wer, null, 'Angebot beendet');
            $alt = (array)json_decode((string)(Speicher::zeile('SELECT abgelehnt FROM warteliste WHERE id = ?', [$id])['abgelehnt'] ?? '[]'), true);
            Speicher::tun("UPDATE warteliste SET stand = 'wartet', angebot = NULL, angebot_bis = NULL, abgelehnt = ? WHERE id = ? AND stand = 'angeboten'", [json_encode($gefragt && $t ? [...$alt, (int)$t['beginn']] : $alt), $id]);
            return true;
        });
    }

    /** „Nimmt an“: Der gehaltene Termin gilt. @return int Nummer des Termins */
    public static function annehmen(int $id): int {
        $t = Speicher::schreiben(static function () use ($id): int {
            $w = Speicher::zeile("SELECT w.angebot, w.stand AS liste, t.stand FROM warteliste w JOIN termine t ON t.id = w.angebot WHERE w.id = ? AND w.stand IN ('angeboten', 'fertig')", [$id]);
            if (!$w || !in_array($w['stand'], Termine::OFFEN, true)) throw new \InvalidArgumentException('Das Angebot gilt nicht mehr. Bitte einen neuen Termin vergeben.');
            if ($w['liste'] === 'angeboten') self::beenden($id, 'fertig', (int)$w['angebot']);        // sonst haben zwei dasselbe angeklickt
            return (int)$w['angebot'];
        });
        self::markeSetzen();
        return $t;
    }

    /** „Möchte nicht“: $weiter = er bleibt auf der Liste. */
    public static function ablehnen(\PraxisherzModul $k, int $id, bool $weiter, string $wer): void {
        Speicher::schreiben(static function () use ($k, $id, $weiter, $wer): void {
            $w = Speicher::zeile('SELECT stand, angebot FROM warteliste WHERE id = ?', [$id]);
            if ($w && $w['stand'] === 'fertig') throw new \InvalidArgumentException('Der Termin wurde gerade zugesagt. Bitte in der Tagesliste absagen.');
            if (!$w || $w['stand'] !== 'angeboten') return;                                          // zwei klicken dasselbe
            self::freigeben($k, $id, (int)$w['angebot'], $wer, true);
            if (!$weiter) self::beenden($id, 'weg');
        });
        self::markeSetzen();
    }

    /** „Rückgängig“ nach „Anbieten“: nur, solange die SMS noch wartet. */
    public static function rueckgaengig(\PraxisherzModul $k, int $id, string $wer): string {
        $w = Speicher::zeile("SELECT angebot FROM warteliste WHERE id = ? AND stand = 'angeboten'", [$id]);
        if (!$w) throw new \InvalidArgumentException('Das Angebot gilt nicht mehr.');
        foreach (Speicher::zeilen('SELECT id FROM nachrichten WHERE termin = ?', [$w['angebot']]) as $n) if (!Nachricht::zurueck($k, (int)$n['id'])) throw new \InvalidArgumentException('Zu spät: Die SMS ist schon verschickt.');
        if (!self::freigeben($k, $id, (int)$w['angebot'], $wer, false)) throw new \InvalidArgumentException('Das Angebot gilt nicht mehr.');
        self::markeSetzen();
        return 'Zurückgenommen. Die Zeit ist wieder frei.';
    }

    // ---- Dienst -----------------------------------------------------------------------------------------------------

    /** Angebote nachziehen: Frist um, Termin von Hand abgesagt, verlegt oder schon da; seit dem Vormerken auf anderem Weg einen Termin bekommen (Homepage, Link, Telefon) oder einen späteren wahrgenommen, den er schon hatte. Ist nur die Wartezeit vorbei, entscheidet das Team (WartelisteFrist). @return int Zahl der Änderungen */
    public static function abgleichen(\PraxisherzModul $k): int {
        $n = 0;
        foreach (Speicher::zeilen("SELECT w.id, w.angebot, w.angebot_bis, t.stand AS termin_stand FROM warteliste w LEFT JOIN termine t ON t.id = w.angebot WHERE w.stand = 'angeboten'") as $w) {
            if (in_array($w['termin_stand'], ['da', 'fertig', 'verlegt', 'nicht_erschienen'], true)) $n += (int)self::beenden((int)$w['id'], 'fertig', (int)$w['angebot']);
            elseif (!in_array($w['termin_stand'], ['gebucht', 'vorgemerkt'], true) || (int)$w['angebot_bis'] <= Zeit::jetzt()) $n += (int)self::freigeben($k, (int)$w['id'], (int)$w['angebot'], 'Praxisherz', true);
        }
        $hat = "stand = 'wartet' AND EXISTS (SELECT 1 FROM termine t WHERE t.person = warteliste.person AND t.terminart = warteliste.terminart AND ((t.ersetzt IS NULL AND t.vereinbart > warteliste.zeit AND t.stand IN ('vorgemerkt', 'gebucht', 'da', 'fertig')) OR (t.stand IN ('da', 'fertig') AND t.tag > warteliste.von)))";
        if (Speicher::zahl('SELECT COUNT(*) FROM warteliste WHERE ' . $hat)) $n += Speicher::tun("UPDATE warteliste SET stand = 'fertig', beendet = ? WHERE " . $hat, [Zeit::jetzt()]);
        if ($n) self::markeSetzen();
        return $n;
    }

    /** Ist die Praxis jetzt offen und noch, wenn die Frist endet? Nur dann kann der Patient anrufen. */
    public static function offen(array $paket): bool {
        $l = Oeffnung::tag($paket, Zeit::heute()); $m = Zeit::minuteVon(Zeit::jetzt());
        if ($l['sprech'] === null || Oeffnung::grund($l, $m, $m + 1) !== '') return false;
        foreach ($l['sprech'] as [$von, $bis]) if ($m >= $von && $m + self::frist() <= $bis) return Oeffnung::grund($l, $m, $m + self::frist()) === '';
        return false;
    }

    /** Alle fünf Minuten: Abgelaufenes freigeben, danach (nur „von selbst“) der Reihe nach anbieten; je Zeit einer. @return int Zahl der Angebote */
    public static function lauf(\PraxisherzModul $k): int {
        if (!self::abgleichen($k)) self::markeSetzen();                                              // die letzte Wartezeit kann eben vorbei sein
        if (self::modus() !== 'selbst' || Sicherungshalt::an() || !$k->nachrichtenBereit()['sms'] || Absage::wartet() || !self::offen($paket = Oeffnung::paket($k))) return 0;
        $n = 0; $merk = [];
        foreach (self::liste($k) as $w) {
            if ($n >= self::JE_LAUF) break;
            if ($w['stand'] !== 'wartet' || count($w['abgelehnt']) >= self::VERSUCHE || self::ohneSms($w) !== '' || WartelisteFrist::hatte($w) !== '' || !($p = self::passend($w, $paket, 1, $merk))) continue;
            try { self::anbieten($k, $w['id'], $p[0]['beginn'], 'Praxisherz'); $n++; $merk = []; }
            catch (\InvalidArgumentException | Belegt) { continue; }                                   // gerade vergeben, oder die SMS geht nicht: Er wartet weiter
        }
        return $n;
    }

    /** Stündliche Pflege: Beendetes nach der Löschfrist löschen, damit auch die Person verschwinden kann. */
    public static function loeschen(): void {
        if (($grenze = kal_modul()->fristen()->grenze('warteliste', null, Zeit::jetzt())) === null) return;
        Speicher::tun("DELETE FROM warteliste WHERE stand IN ('fertig', 'weg') AND beendet < CAST(? AS INTEGER)", [$grenze]);
    }

    /** Für die Anzeige an einem anderen PC (TagAnsicht::stand) */
    public static function pruefwert(): string { $z = self::zahlen(); return $z['wartet'] . '.' . $z['angeboten'] . '|'; }
}
