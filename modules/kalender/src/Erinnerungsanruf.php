<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Automatischer Anruf vor dem Termin (docs/MODUL-SCHNITTSTELLE.md, „Erinnerungsanruf“): für Patienten, die weder SMS noch E-Mail bekommen können. Vorgabe aus. Angerufen wird nur, wer dem
 * ausdrücklich zugestimmt hat (Tabelle anruf_ja), nur an einem offenen Praxistag davor, in den eingestellten Stunden und wenige Male. Hier steht, wen und wann; den Anruf selbst führt
 * das Modul Telefon, Schritt für Schritt nach den Antworten von ErinnerungsanrufDienst. Jeder Versuch ist eine Zeile in anrufe, beansprucht vor dem Wählen: Bricht etwas ab, fehlt ein Anruf, aber nie
 * geht einer zweimal hinaus. Gespeichert wird nur, wie er ausging, nie Nummer, Uhrzeit des Termins oder Name.
 */
final class Erinnerungsanruf {
    public const UHR = [8, 19];
    public const VERSUCHE_MAX = 3;
    public const JE_TAG_MAX = 100;
    /** Weiter vor dem Termin wird nie angerufen: „Am Montag“ wäre zweideutig. */
    private const TAGE = 6;
    /** War keine Leitung frei, ruht das Anrufen so lange (Sekunden). */
    private const BELEGT = 600;
    /** Wie beim Vergeben: Wer den Termin eben erst bekommen hat, braucht keinen Anruf. */
    private const KURZ = 86400;
    /** Eine Zustimmung gilt so lange (Tage), dann fragt das Team wieder. */
    public const JA_TAGE = 1095;
    /** Ausgang → so steht er am Termin. Diese beenden das Anrufen */
    public const FERTIG = ['bestaetigt' => 'hat am Telefon bestätigt', 'verlegen' => 'möchte einen anderen Termin', 'abgesagt' => 'hat am Telefon abgesagt', 'keine' => 'angerufen, möchte keine Anrufe mehr', 'offen' => 'angerufen, nichts gewählt'];
    /** … nach diesen folgt der nächste Versuch */
    public const NOCHMAL = ['nicht_da' => 'nicht erreicht', 'still' => 'nicht erreicht', 'falsch' => 'Geburtsdatum passte nicht', 'fehler' => 'Anruf ging nicht'];
    /** … diese zählen nicht: Es hat bei niemandem geklingelt */
    public const OHNE = ['belegt', 'weg'];
    /** Angaben des Probeanrufs, frei erfunden */
    public const PROBE = ['geburt' => '01041950', 'minute' => 630];
    private const PROBE_GILT = 1800;

    // ---- Einstellungen ----------------------------------------------------------------------------------------------

    public static function eingeschaltet(): bool { return Speicher::wert('anrufen_an') === '1'; }
    /** Dritter Weg der Terminerinnerung: ohne sie gibt es keine Anrufe. */
    public static function an(): bool { return self::eingeschaltet() && Erinnerung::an(); }
    public static function von(): int { return max(self::UHR[0], min(self::UHR[1] - 1, (int)Speicher::wert('anrufen_von', '10'))); }
    public static function bis(): int { return max(self::von() + 1, min(self::UHR[1], (int)Speicher::wert('anrufen_bis', '17'))); }
    public static function versuche(): int { return max(1, min(self::VERSUCHE_MAX, (int)Speicher::wert('anrufen_versuche', '2'))); }
    public static function jeTag(): int { return max(1, min(self::JE_TAG_MAX, (int)Speicher::wert('anrufen_je_tag', '20'))); }
    /** Abstand zweier Versuche: über die erlaubten Stunden verteilt, mindestens eine Stunde */
    private static function pause(): int { return max(3600, intdiv((self::bis() - self::von()) * 3600, self::versuche())); }

    /** @return bool wurde gerade eingeschaltet */
    public static function speichern(\PraxisherzModul $k, array $in): bool {
        $an = !empty($in['an']); $war = self::eingeschaltet();
        $zahl = static function (string $f, int $von, int $bis, string $name) use ($in): int {
            $w = is_scalar($in[$f] ?? null) ? trim((string)$in[$f]) : '';
            if (!ctype_digit($w) || strlen($w) > 3 || (int)$w < $von || (int)$w > $bis) throw new \InvalidArgumentException("$name: bitte $von bis $bis.");
            return (int)$w;
        };
        $w = ['anrufen_von' => $zahl('von', self::UHR[0], self::UHR[1] - 1, 'Uhrzeit von'), 'anrufen_bis' => $zahl('bis', self::UHR[0] + 1, self::UHR[1], 'Uhrzeit bis'),
            'anrufen_versuche' => $zahl('versuche', 1, self::VERSUCHE_MAX, 'Versuche'), 'anrufen_je_tag' => $zahl('je_tag', 1, self::JE_TAG_MAX, 'Anrufe am Tag')];
        if ($w['anrufen_bis'] <= $w['anrufen_von']) throw new \InvalidArgumentException('Die Uhrzeit „bis“ muss nach „von“ liegen.');
        if ($an && !$war && !Anliegen::ordnerDa()) throw new \InvalidArgumentException('Dafür braucht es das Modul Telefon (Einrichtung → Module).');
        if ($an && !Erinnerung::an()) throw new \InvalidArgumentException('Bitte zuerst die Terminerinnerung einschalten.');
        Speicher::schreiben(static function () use ($w, $an): void {
            foreach ($w as $n => $x) Speicher::setzen($n, (string)$x);
            Speicher::setzen('anrufen_an', $an ? '1' : '0');
        });
        self::markeSetzen();
        ErinnerungsanrufDienst::bereitstellen($k);
        return $an && !$war;
    }

    /** Marken für den Dienst: anrufe.an = alle fünf Minuten nachsehen, anrufe.jetzt = gleich (Probeanruf) */
    public static function marke(string $art = 'an'): string { return Speicher::$data . '/anrufe.' . $art; }
    public static function markeSetzen(): void { if (self::an() || self::probe()) { if (!is_file(self::marke())) @file_put_contents(self::marke(), "1\n"); } else @unlink(self::marke()); }

    // ---- Probeanruf -------------------------------------------------------------------------------------------------

    /** Offener Probeanruf an ein eigenes Telefon; '' = keiner */
    public static function probe(): string {
        $d = json_decode(Speicher::wert('anrufen_probe'), true);
        return is_array($d) && preg_match('/^\d{2,6}$/D', (string)($d['nummer'] ?? '')) && abs(Zeit::jetzt() - (int)($d['zeit'] ?? 0)) < self::PROBE_GILT ? (string)$d['nummer'] : '';
    }
    public static function probeEnde(): void { Speicher::setzen('anrufen_probe', ''); }

    /** @return string Meldung */
    public static function probieren(\PraxisherzModul $k, mixed $nummer): string {
        if (!is_string($nummer) || !in_array($nummer, array_column(ErinnerungsanrufDienst::telefone(), 'nummer'), true)) throw new \InvalidArgumentException('Bitte eines der eigenen Telefone wählen.');
        Speicher::setzen('anrufen_probe', (string)json_encode(['nummer' => $nummer, 'zeit' => Zeit::jetzt()]));
        self::markeSetzen();
        ErinnerungsanrufDienst::bereitstellen($k);
        @file_put_contents(self::marke('jetzt'), "1\n");
        return ErinnerungsanrufDienst::telefon() === 'ok' ? 'Ihr Telefon ' . $nummer . ' klingelt gleich. Das dauert höchstens zwei Minuten.' : 'Ihr Telefon ' . $nummer . ' klingelt, sobald die Ansagen fertig sind. Das kann beim ersten Mal ein paar Minuten dauern.';
    }

    /** Wie ging der letzte Probeanruf aus? null = noch keiner @return array{ausgang:string, zeit:int}|null */
    public static function letzteProbe(): ?array {
        $z = Speicher::zeile("SELECT ausgang, zeit FROM anrufe WHERE termin IS NULL AND stand = 'fertig' ORDER BY id DESC LIMIT 1");
        return $z ? ['ausgang' => (string)$z['ausgang'], 'zeit' => (int)$z['zeit']] : null;
    }

    // ---- Zustimmung -------------------------------------------------------------------------------------------------

    private static function schluessel(\PraxisherzModul $k, array $patient): string { $n = ltrim((string)($patient['nummer'] ?? ''), '0'); return $n === '' ? '' : Speicher::pruefwert($k, 'anruf|' . $n); }

    /** true = darf angerufen werden, false = möchte keine Anrufe, null = noch nicht gefragt */
    public static function zugestimmt(\PraxisherzModul $k, array $patient): ?bool {
        $z = ($s = self::schluessel($k, $patient)) !== '' ? Speicher::zeile('SELECT ja, zeit FROM anruf_ja WHERE patient = ?', [$s]) : null;
        return $z && (!(int)$z['ja'] || (int)$z['zeit'] > Zeit::jetzt() - self::JA_TAGE * 86400) ? (bool)(int)$z['ja'] : null;
    }

    /** Vermerken, mit Name und Zeit; gilt für alle Termine dieses Patienten. @return bool false = ohne Patientennummer geht es nicht */
    public static function merken(\PraxisherzModul $k, array $patient, bool $ja, string $wer): bool {
        if (($s = self::schluessel($k, $patient)) === '') return false;
        Speicher::tun('INSERT OR REPLACE INTO anruf_ja(patient, ja, zeit, wer) VALUES(?, ?, ?, ?)', [$s, (int)$ja, Zeit::jetzt(), mb_substr($wer, 0, 120)]);
        return true;
    }

    // ---- Wen, wann, wohin -------------------------------------------------------------------------------------------

    /**
     * Nummer, unter der dieser Patient angerufen werden darf, und sein Geburtsdatum (TTMMJJJJ); null = nicht auf diesem Weg: Er kann SMS oder E-Mail bekommen, möchte keine Erinnerungen, ist
     * nicht sicher bekannt, oder der Termin ist noch zu klären. @param array<string,mixed> $t Termine::eins(), dazu sicher @return array{nummer:string, geburt:string}|null
     */
    public static function ziel(\PraxisherzModul $k, array $t): ?array {
        $w = Erinnerung::wohin($k, $t, true);
        if ($w === null || $w['weg'] !== '' || !in_array($w['grund'], [Erinnerung::OHNE, Erinnerung::FREMD, Erinnerung::ANDERE, Erinnerung::KEINE_SMS], true)) return null;
        $e = Kontakt::eintrag($t['patient']);
        $g = (string)($e['geburt'] ?? '');
        if (!$e || ltrim((string)($e['nummer'] ?? ''), '0') === '' || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $g, $m)) return null;
        // Nur seine eigene, geprüfte Nummer: nie die eines Heims oder einer Person, der er die Auskunft entzogen hat
        foreach ([(string)($e['handy'] ?? ''), ...array_map('strval', (array)($e['telefone'] ?? []))] as $n) {
            $z = (string)preg_replace('/[^0-9+]/', '', $n);
            if (preg_match('/^\+?\d{5,20}$/D', $z) && \PraxisherzPatienten::seine($e, $n) && \PraxisherzPatienten::fremd($e, $n) === []) return ['nummer' => $z, 'geburt' => $m[3] . $m[2] . $m[1]];
        }
        return null;
    }

    /** Terminart, an die erinnert wird; nie ein Telefontermin, denn da ruft die Praxis selbst an */
    public static function passt(?array $a): bool { return $a !== null && Erinnerung::stufen($a) !== [] && !Anruf::istAnruf($a); }

    /** Letzter offener Praxistag vor dem Termin, Montag bis Freitag; '' = keiner in den Tagen davor */
    public static function ruftag(array $paket, string $tag): string {
        for ($i = 1; $i <= self::TAGE; $i++) {
            $d = Zeit::plus($tag, -$i);
            $o = Oeffnung::tag($paket, $d);
            if (Zeit::wochentag($d) <= 5 && $o['zu'] === '' && $o['sprech'] !== []) return $d;
        }
        return '';
    }

    /** Alle Anrufe zu diesem Termin, die zählen, ältester zuerst. @return list<array<string,mixed>> */
    private static function bisher(int $termin): array { return Speicher::zeilen("SELECT * FROM anrufe WHERE termin = ? AND ausgang NOT IN ('belegt', 'weg') ORDER BY id", [$termin]); }

    /**
     * Wie steht es um den Anruf zu diesem Termin? art: geplant (am) | laeuft | fertig (ausgang, am) | erfolglos (ausgang, am, zahl; kommt = noch ein Versuch) | frage = Zustimmung fehlt | nein = möchte keine | '' = nichts zu sagen
     * @param array<string,mixed> $t Termine::eins() @return array{art:string, am:int, ausgang:string, zahl:int, kommt:bool}
     */
    public static function lage(\PraxisherzModul $k, array $t, ?array $paket = null): array {
        $o = static fn(string $art, array $mehr = []): array => $mehr + ['art' => $art, 'am' => 0, 'ausgang' => '', 'zahl' => 0, 'kommt' => false];
        $da = self::bisher((int)$t['id']);
        $z = $da ? end($da) : null;
        if ($z && $z['stand'] !== 'fertig') return $o('laeuft');
        if ($z && isset(self::FERTIG[$z['ausgang']])) return $o('fertig', ['ausgang' => (string)$z['ausgang'], 'am' => (int)$z['zeit']]);
        $offen = self::an() && in_array($t['stand'], ['vorgemerkt', 'gebucht'], true) && $t['beginn'] > Zeit::jetzt();
        $ruftag = $offen ? self::ruftag($paket ?? Oeffnung::paket($k), (string)$t['tag']) : '';
        $heute = Zeit::heute();
        $kommt = $ruftag >= $heute && $ruftag !== '' && count($da) < self::versuche() && (!$z || (int)$z['zeit'] + self::pause() < (int)Zeit::punkt($ruftag, self::bis() * 60)) && ($ruftag > $heute || Zeit::minuteVon(Zeit::jetzt()) < self::bis() * 60);
        if ($z) return $o('erfolglos', ['ausgang' => (string)$z['ausgang'], 'am' => (int)$z['zeit'], 'zahl' => count($da), 'kommt' => $kommt]);
        if (!$kommt || !self::passt(Terminarten::eine((string)$t['terminart']))) return $o('');
        $mehr = (array)Speicher::zeile('SELECT vereinbart, sicher FROM termine WHERE id = ?', [$t['id']]);
        $am = (int)Zeit::punkt($ruftag, self::von() * 60);
        if ((int)$mehr['vereinbart'] + self::KURZ > max($am, Zeit::jetzt())) return $o('');
        if (self::ziel($k, $t + ['sicher' => (int)$mehr['sicher']]) === null) return $o('');
        return match (self::zugestimmt($k, $t['patient'])) { true => $o('geplant', ['am' => $am]), false => $o('nein'), default => $o('frage') };
    }

    /** Beim Vergeben, ohne Termin: Lässt sich nach der Zustimmung zu Anrufen fragen? frage | ja | '' */
    public static function patient(\PraxisherzModul $k, array $patient): string {
        if (!self::an() || self::ziel($k, ['patient' => $patient, 'handy' => '', 'handy_von' => '', 'quelle' => 'team', 'sicher' => 1]) === null) return '';
        return match (self::zugestimmt($k, $patient)) { true => 'ja', false => '', default => 'frage' };
    }

    /** Termine der nächsten Tage, die für einen Anruf in Frage kommen (noch nicht geprüft). @return list<array<string,mixed>> */
    private static function kandidaten(array $paket, string $ruftag): array {
        $arten = array_column(array_filter(Terminarten::liste(), self::passt(...)), 'kennung');
        $z = Speicher::zeilen("SELECT id, tag, beginn, terminart, person FROM termine WHERE stand IN ('vorgemerkt', 'gebucht') AND tag > ? AND tag <= ? AND id NOT IN (SELECT angebot FROM warteliste WHERE stand = 'angeboten' AND angebot IS NOT NULL) ORDER BY beginn, id LIMIT 500",
            [$ruftag, Zeit::plus($ruftag, self::TAGE)]);
        $tage = $da = [];
        // Je Patient ein Anruf: zu seinem ersten Termin
        return array_values(array_filter($z, static function (array $x) use ($arten, $paket, $ruftag, &$tage, &$da): bool {
            if (!in_array($x['terminart'], $arten, true) || ($tage[$x['tag']] ??= self::ruftag($paket, (string)$x['tag'])) !== $ruftag) return false;
            $wer = $x['person'] === null ? 't' . $x['id'] : 'p' . $x['person'];
            if (isset($da[$wer])) return false;
            return $da[$wer] = true;
        }));
    }

    /** Uhrzeiten, die das Telefon sprechen können muss: die der Termine, zu denen heute oder am nächsten Tag jemand angerufen wird. „morgen-0620“ oder „1-0620“ (Montag, Minute 620). @return list<string> */
    public static function ansagen(array $paket): array {
        $o = ['morgen-' . sprintf('%04d', self::PROBE['minute'])];
        if (self::an()) for ($i = 0, $tag = Zeit::heute(); $i <= 4; $i++, $tag = Zeit::plus($tag, 1)) foreach (self::kandidaten($paket, $tag) as $z) $o[] = self::ansage((int)$z['beginn'], $tag);
        $o = array_values(array_unique($o)); sort($o);
        return array_slice($o, 0, ErinnerungsanrufDienst::ANSAGEN_MAX);
    }

    /** So heißt die Ansage zu diesem Beginn, wenn am Tag $am angerufen wird. */
    public static function ansage(int $beginn, string $am): string { $tag = Zeit::tagVon($beginn); return (Zeit::abstand($am, $tag) === 1 ? 'morgen' : (string)Zeit::wochentag($tag)) . sprintf('-%04d', Zeit::minuteVon($beginn)); }

    // ---- Der nächste Anruf ------------------------------------------------------------------------------------------

    /** Darf gerade angerufen werden? */
    private static function stunde(): bool { $m = Zeit::minuteVon(Zeit::jetzt()); return $m >= self::von() * 60 && $m < self::bis() * 60; }

    /**
     * Den nächsten fälligen Anruf beanspruchen. Immer nur einer: Läuft oder wartet noch einer, kommt derselbe zurück. @param list<string> $fehlt Ansagen, die das Telefon noch nicht hat
     * @return array{id:int, ruf:string}|null null = zurzeit nichts zu tun
     */
    public static function naechster(\PraxisherzModul $k, array $fehlt = []): ?array {
        self::haengt();
        if ($z = Speicher::zeile("SELECT id, ruf FROM anrufe WHERE stand <> 'fertig' ORDER BY id LIMIT 1")) return ['id' => (int)$z['id'], 'ruf' => (string)$z['ruf']];
        $neu = static fn(?int $termin): ?array => Speicher::schreiben(static function () use ($termin): ?array {
            $ruf = bin2hex(random_bytes(16));
            return Speicher::tun("INSERT INTO anrufe(termin, ruf, stand, zeit) SELECT CAST(? AS INTEGER), ?, 'wartet', CAST(? AS INTEGER) WHERE NOT EXISTS (SELECT 1 FROM anrufe WHERE stand <> 'fertig')", [$termin, $ruf, Zeit::jetzt()]) ? ['id' => (int)Speicher::pdo()->lastInsertId(), 'ruf' => $ruf] : null;
        });
        $jetzt = Zeit::jetzt();
        if (self::probe() !== '') return $neu(null);
        if (!self::an() || Sicherungshalt::an() || !self::stunde() || Absage::wartet()) return null;
        if (Speicher::zahl("SELECT COUNT(*) FROM anrufe WHERE ausgang = 'belegt' AND ende > CAST(? AS INTEGER)", [$jetzt - self::BELEGT])) return null;
        if (Speicher::zahl("SELECT COUNT(*) FROM anrufe WHERE termin IS NOT NULL AND ausgang NOT IN ('belegt', 'weg') AND zeit >= CAST(? AS INTEGER)", [(int)Zeit::punkt(Zeit::heute(), 0)]) >= self::jeTag()) return null;
        $paket = Oeffnung::paket($k);
        if (Oeffnung::grund(Oeffnung::tag($paket, Zeit::heute()), $m = Zeit::minuteVon($jetzt), $m + 1) !== '') return null;      // heute oder gerade geschlossen: Niemand ist da, falls der Patient zurückruft
        // Wer heute schon vergeblich an der Reihe war (Telefon belegt, Nummer nicht wählbar), kommt nach den anderen: Sonst hielte einer alle auf
        $ohne = array_column(Speicher::zeilen("SELECT termin, COUNT(*) AS n FROM anrufe WHERE termin IS NOT NULL AND ausgang IN ('belegt', 'weg') AND zeit >= CAST(? AS INTEGER) GROUP BY termin", [(int)Zeit::punkt(Zeit::heute(), 0)]), 'n', 'termin');
        $reihe = self::kandidaten($paket, Zeit::heute());
        usort($reihe, static fn(array $a, array $b): int => (int)($ohne[$a['id']] ?? 0) <=> (int)($ohne[$b['id']] ?? 0));
        foreach ($reihe as $z) {
            $da = self::bisher((int)$z['id']);
            if (count($da) >= self::versuche() || ($da && (isset(self::FERTIG[end($da)['ausgang']]) || (int)end($da)['zeit'] > $jetzt - self::pause()))) continue;
            // Sagt er den ersten Termin ab, klingelt es nicht gleich noch einmal wegen des zweiten
            if ($z['person'] !== null && Speicher::zahl('SELECT COUNT(*) FROM anrufe a JOIN termine t ON t.id = a.termin WHERE t.person = ? AND a.termin <> ? AND a.zeit > CAST(? AS INTEGER)', [$z['person'], $z['id'], $jetzt - 86400])) continue;
            if (in_array(self::ansage((int)$z['beginn'], Zeit::heute()), $fehlt, true) || !self::gilt($k, (int)$z['id'])) continue;
            return $neu((int)$z['id']);
        }
        return null;
    }

    /**
     * Darf zu diesem Termin jetzt angerufen werden? Fragt der Dienst vor dem Beanspruchen und noch einmal, bevor gewählt wird: abgesagt, verlegt, Zustimmung weg oder inzwischen per SMS zu erreichen ⇒ nein.
     * @return array{nummer:string, geburt:string, t:array<string,mixed>}|null
     */
    public static function gilt(\PraxisherzModul $k, int $termin): ?array {
        $t = self::steht($k, $termin);
        if (!$t || !self::an() || !self::stunde() || self::ruftag(Oeffnung::paket($k), (string)$t['tag']) !== Zeit::heute()) return null;
        $z = (array)Speicher::zeile('SELECT vereinbart, sicher FROM termine WHERE id = ?', [$termin]);
        if ((int)$z['vereinbart'] + self::KURZ > Zeit::jetzt() || self::zugestimmt($k, $t['patient']) !== true) return null;
        $ziel = self::ziel($k, $t + ['sicher' => (int)$z['sicher']]);
        return $ziel ? $ziel + ['t' => $t] : null;
    }

    /** Steht der Termin noch? Fragt der Dienst auch während des Anrufs. @return array<string,mixed>|null */
    public static function steht(\PraxisherzModul $k, int $termin): ?array {
        $t = Termine::eins($k, $termin);
        return $t && in_array($t['stand'], ['vorgemerkt', 'gebucht'], true) && $t['beginn'] > Zeit::jetzt() ? $t : null;
    }

    /** Nie abgeholt: hat bei niemandem geklingelt. Begonnen und nie beendet (Telefon neu gestartet): zählt als Versuch. */
    public static function haengt(): void {
        $jetzt = Zeit::jetzt();
        Speicher::tun("UPDATE anrufe SET stand = 'fertig', ausgang = 'belegt', ende = ? WHERE stand = 'wartet' AND ABS(CAST(? AS INTEGER) - zeit) > CAST(? AS INTEGER)", [$jetzt, $jetzt, ErinnerungsanrufDienst::ABHOLEN]);
        foreach (Speicher::zeilen("SELECT * FROM anrufe WHERE stand = 'laeuft' AND ABS(CAST(? AS INTEGER) - zeit) > CAST(? AS INTEGER)", [$jetzt, ErinnerungsanrufDienst::LAENGE]) as $z) self::beenden($z, (int)$z['gehoert'] ? 'offen' : 'fehler');
    }

    /** Ausgang festhalten, einmal; was das Team tun muss, steht danach unter „Bitte klären“. @param array<string,mixed> $z Zeile aus anrufe */
    public static function beenden(array $z, string $ausgang): bool {
        return Speicher::schreiben(static function () use ($z, $ausgang): bool {
            if (!Speicher::tun("UPDATE anrufe SET stand = 'fertig', ausgang = ?, ende = ? WHERE id = ? AND stand <> 'fertig'", [$ausgang, Zeit::jetzt(), $z['id']])) return false;
            if ($z['termin'] === null) self::probeEnde();
            elseif (in_array($ausgang, ['verlegen', 'offen'], true)) Klaeren::melden('anruf_' . $ausgang, (int)$z['termin']);
            return true;
        });
    }

    /** Wer heute nicht zu erreichen war oder gar nicht angerufen werden konnte, gehört auf die Liste des Teams (jeder Lauf). @return int Zahl der neuen */
    public static function nachsehen(\PraxisherzModul $k): int {
        if (!self::an()) return 0;
        $spaet = Zeit::minuteVon(Zeit::jetzt()) >= self::bis() * 60;
        $n = 0;
        foreach (self::kandidaten($paket = Oeffnung::paket($k), Zeit::heute()) as $z) {
            $da = self::bisher((int)$z['id']);
            if ($da ? isset(self::FERTIG[end($da)['ausgang']]) || end($da)['stand'] !== 'fertig' : !$spaet) continue;
            if (Speicher::zahl("SELECT COUNT(*) FROM klaeren WHERE termin = ? AND grund IN ('anruf_nicht', 'anruf_aus')", [$z['id']])) continue;
            $t = self::steht($k, (int)$z['id']);
            if (!$t || ($da ? self::lage($k, $t, $paket)['kommt'] : !self::waere($k, $t))) continue;
            Klaeren::melden($da ? 'anruf_nicht' : 'anruf_aus', (int)$z['id']);
            $n++;
        }
        return $n;
    }

    /** Hätte dieser Termin heute einen Anruf bekommen sollen? @param array<string,mixed> $t */
    private static function waere(\PraxisherzModul $k, array $t): bool {
        $z = (array)Speicher::zeile('SELECT vereinbart, sicher FROM termine WHERE id = ?', [$t['id']]);
        return (int)$z['vereinbart'] + self::KURZ <= (int)Zeit::punkt(Zeit::heute(), self::bis() * 60) && self::zugestimmt($k, $t['patient']) === true && self::ziel($k, $t + ['sicher' => (int)$z['sicher']]) !== null;
    }

    /** Ändert sich, wenn die Tagesliste neu geladen werden soll; '' = nichts */
    public static function pruefwert(): string { return self::an() ? implode('.', array_map('strval', (array)Speicher::zeile("SELECT COUNT(*), COALESCE(MAX(ende), 0), SUM(stand = 'fertig') FROM anrufe"))) . '.' . Speicher::zahl('SELECT COALESCE(MAX(zeit), 0) FROM anruf_ja') : ''; }

    /** Pflege: Probeanrufe nach einer Woche, abgelaufene Zustimmungen. Anrufe zu Terminen gehen mit dem Termin. */
    public static function loeschen(): void {
        Speicher::tun('DELETE FROM anrufe WHERE termin IS NULL AND zeit < CAST(? AS INTEGER)', [Zeit::jetzt() - 7 * 86400]);
        Speicher::tun('DELETE FROM anruf_ja WHERE zeit < CAST(? AS INTEGER)', [Zeit::jetzt() - self::JA_TAGE * 86400]);
    }
}
