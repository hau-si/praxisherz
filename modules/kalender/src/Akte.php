<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Was bei der Buchung gewählt wurde (Anlass, eigene Worte, Rezept, Krankschreibung), als Eintrag in die Patientenakte: nur auf Klick und nur über die Kette der Basis
 * (PraxisherzRueckweg). Üblich ist eine GDT-Datei an den PC, an dem geklickt wurde; ohne Aufruf über FHIR geht es erst, wenn die Praxis das freigeschaltet hat.
 * Der Text nennt Wünsche, keine Diagnose und keine Entscheidung. Die interne Notiz und Telefonnummern gehen nie mit.
 */
final class Akte {
    /** Termine, zu denen es den Knopf gibt */
    public const STAENDE = ['gebucht', 'vorgemerkt', 'da', 'fertig'];
    public const AKTION = 'kalender';

    /** Eine Zeile je Angabe, [] = nichts gewählt. @param array<string,mixed> $t Termine::eins() @return list<string> */
    public static function zeilen(array $t): array {
        $anlass = implode(', ', array_column($t['anliegen'], 'name'));
        $au = $t['au'];
        $o = array_values(array_filter([
            $anlass !== '' ? 'Anlass: ' . $anlass : '',
            $t['anlass'] !== '' ? 'Angabe dazu: ' . $t['anlass'] : '',
            $t['beratung'] ? 'Beratung gewünscht' : '',
            $t['rezept'] ? 'Rezept gewünscht' : '',
            $au ? 'Krankschreibung gewünscht: ' . ((int)$au['tage'] === 1 ? 'nur ' . self::datum((string)$au['ab']) : self::datum((string)$au['ab']) . ' bis ' . self::datum(Angaben::auBis($au)) . ' (' . $au['tage'] . ' Tage)')
                : ($t['au_fragen'] ? 'Krankschreibung gewünscht, Zeitraum noch zu klären' : ''),
        ], static fn(string $x): bool => $x !== ''));
        return $o && in_array($t['fuer'], ['kind', 'andere'], true) ? [...$o, $t['fuer'] === 'kind' ? 'Gebucht für das eigene Kind' : 'Von jemand anderem gebucht'] : $o;
    }

    private static function datum(string $tag): string { return substr($tag, 8, 2) . '.' . substr($tag, 5, 2) . '.' . substr($tag, 0, 4); }

    /** Der ganze Eintrag; '' = nichts gewählt */
    public static function text(array $t): string {
        if (!($z = self::zeilen($t))) return '';
        $woher = $t['menue'] ? 'am Telefon gebucht' : ($t['quelle'] === 'homepage' ? 'online gebucht' : 'in der Praxis vergeben');
        return 'Angaben zum Termin am ' . self::datum($t['tag']) . ', ' . $t['uhr'] . ' Uhr (' . $t['art_name'] . ', ' . $woher . ")\n" . implode("\n", $z);
    }

    /** Patient für die Akte; fehlt die Nummer am Termin, aus dem Verzeichnis (nur bei genau einem Treffer). nummer '' = geht nicht. @return array<string,string> */
    public static function patient(array $t): array {
        $p = $t['patient'];
        $e = Kontakt::eintrag($p);
        if ($p['nummer'] === '' && $e && $p['geburtsdatum'] !== '') $p['nummer'] = ltrim((string)($e['nummer'] ?? ''), '0');
        return ['nummer' => (string)$p['nummer'], 'nachname' => (string)$p['nachname'], 'vorname' => (string)$p['vorname'], 'geburtsdatum' => (string)$p['geburtsdatum'], 'geschlecht' => (string)($e['geschlecht'] ?? '')];
    }

    /** Prüfwert über Patient und Angaben. Tag und Uhrzeit zählen nicht: Verlegen allein macht den Eintrag nicht überholt. */
    public static function inhalt(\PraxisherzModul $k, array $t, array $p): string { return substr(Speicher::pruefwert($k, 'akte|' . $p['nummer'] . '|' . implode("\n", self::zeilen($t))), 0, 32); }

    /** @return array{termin:int, marke:string, inhalt:string, zeit:int, wer:string, gdt:string, gdt_stand:string, gdt_text:string}|null */
    public static function am(int $termin): ?array { return Speicher::zeile('SELECT * FROM akte WHERE termin = ?', [$termin]); }

    private static function marke(int $termin, string $roh): \PraxisherzMarke {
        return new \PraxisherzMarke($roh, static fn(string $neu, string $alt): bool => Speicher::tun('UPDATE akte SET marke = ? WHERE termin = ? AND marke = ?', [$neu, $termin, $alt]) === 1);
    }

    /**
     * Für die Anzeige, schreibt nichts. stand: '' = noch nicht, laeuft, frage = steht der Eintrag in T2med?, da, wartet = Datei liegt noch für den PC, fehler = am PC nicht geschrieben, neu = Angaben seitdem geändert.
     * null = hier gibt es nichts zu zeigen. @return array{stand:string, geht:bool, inhalt:string, kennung:string, zeit:int, wer:string, text:string}|null
     */
    public static function lage(\PraxisherzModul $k, array $t): ?array {
        if (!in_array($t['stand'], self::STAENDE, true) || !self::zeilen($t)) return null;
        $z = self::am($t['id']);
        if (!$z && !\PraxisherzGdt::aktiv($k) && !$k->ohneAufruf()) return null;                      // kein Weg in die Akte eingeschaltet: Der Kalender sieht aus wie immer
        $p = self::patient($t);
        $o = ['stand' => '', 'geht' => \PraxisherzRueckweg::moeglich($k, ['patient' => $p]) !== [], 'inhalt' => self::inhalt($k, $t, $p), 'kennung' => '', 'zeit' => (int)($z['zeit'] ?? 0), 'wer' => (string)($z['wer'] ?? ''), 'text' => ''];
        if (!$z) return $o;
        $m = self::marke($t['id'], (string)$z['marke']);
        $o['kennung'] = $m->kennung();
        if ($m->laeuft(Zeit::jetzt())) return ['stand' => 'laeuft'] + $o;
        if ($m->unklar()) return ['stand' => 'frage'] + $o;
        if (!$o['zeit']) return $o;
        if ($z['inhalt'] !== $o['inhalt']) return ['stand' => 'neu'] + $o;
        $q = $z['gdt'] === '' || $z['gdt_stand'] !== '' ? ['stand' => $z['gdt_stand'], 'text' => $z['gdt_text']] : \PraxisherzGdt::quittung($k, (string)$z['gdt']);
        return ['stand' => match ($q['stand']) { 'fehler' => 'fehler', 'liegt', 'unterwegs', 'wartet' => 'wartet', default => 'da' }, 'text' => (string)$q['text']] + $o;
    }

    /** In die Akte. $gezeigt = Prüfwert von der Seite: Es geht nur hinaus, was die Person gesehen hat. @return string Meldung */
    public static function eintragen(\PraxisherzModul $k, int $id, string $gezeigt, string $wer): string {
        $t = Termine::eins($k, $id) ?? throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
        if (!in_array($t['stand'], self::STAENDE, true)) throw new \InvalidArgumentException('Dieser Termin ist abgesagt oder verlegt.');
        if (($text = self::text($t)) === '') throw new \InvalidArgumentException('An diesem Termin steht nichts für die Akte.');
        $p = self::patient($t);
        if ($p['nummer'] === '') throw new \InvalidArgumentException('Für die Akte fehlt die Patientennummer. Bitte unter „Angaben ändern“ den Patienten wählen.');
        $inhalt = self::inhalt($k, $t, $p);
        if (!hash_equals($inhalt, $gezeigt)) throw new \InvalidArgumentException('Nicht übertragen: Die Angaben wurden inzwischen geändert. Hier steht der neue Stand, bitte ansehen.');
        self::quittungen($k, $id);
        Speicher::tun('INSERT OR IGNORE INTO akte(termin) VALUES(CAST(? AS INTEGER))', [$id]);
        $z = self::am($id);
        $m = self::marke($id, (string)$z['marke']);
        $jetzt = Zeit::jetzt();
        if (!$m->unklar() && $m->steht($inhalt)) {
            if ($z['inhalt'] !== $inhalt || !(int)$z['zeit']) { self::vermerken($id, $inhalt, $wer, ''); return 'Der Eintrag von vorhin steht schon in der Akte und ist jetzt hier vermerkt.'; }
            if ($z['gdt_stand'] !== 'fehler') return 'Diese Angaben sind schon in der Akte.';
            $m->setzen([$inhalt], '', $jetzt);                                                        // Der PC hat die Datei sicher nicht geschrieben
        }
        try {
            $r = \PraxisherzRueckweg::ablegen($k, ['patient' => $p, 'aktion' => self::AKTION, 'titel' => 'Angaben zum Termin', 'marke' => $m, 'quittung' => true, 'jetzt' => $jetzt, 'platz' => static fn(): string => \PraxisherzGdt::platzHier($k),
                'teile' => [['name' => 'Akteneintrag', 'key' => $inhalt, 'gdt' => ['text' => $text],
                    'fhir' => static fn($f, string $kontext, string $token) => $f->transaktionSenden($token, \PraxisherzRueckweg::transaktion([\PraxisherzRueckweg::eintrag($kontext, 'anamnese', $text, $jetzt)]))]]]);
        } catch (\Throwable $e) {
            if ($e->getMessage() === \PraxisherzMarke::LAEUFT) throw new \InvalidArgumentException(\PraxisherzMarke::LAEUFT);
            if ($m->abgebrochen($jetzt)) throw new \InvalidArgumentException(\PraxisherzMarke::HINWEIS);
            if (($e instanceof \RuntimeException && !$e instanceof \PDOException) || $e instanceof \InvalidArgumentException) throw new \InvalidArgumentException($e->getMessage());
            error_log('kalender akte: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine());
            throw new \InvalidArgumentException('Das Übertragen hat nicht geklappt. Bitte noch einmal versuchen.');
        }
        self::vermerken($id, $inhalt, $wer, (string)$r['kennung']);
        return $r['kennung'] !== '' ? 'An den PC für T2med übergeben.' : trim('In die Akte eingetragen. ' . $r['text']);
    }

    /** „Steht der Eintrag in T2med?“ Ja = vermerkt, Nein = noch einmal schreiben. $kennung = Stand, den die Person gesehen hat. @return string Meldung */
    public static function nachgesehen(\PraxisherzModul $k, int $id, bool $steht, string $kennung, string $gezeigt, string $wer): string {
        $z = self::am($id) ?? throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        $teile = self::marke($id, (string)$z['marke'])->beantworten($steht, $kennung, Zeit::jetzt());
        if (!$steht) return self::eintragen($k, $id, $gezeigt, $wer);
        self::vermerken($id, $teile[0], $wer, '');
        return 'Vermerkt: Der Eintrag steht in der Akte.';
    }

    private static function vermerken(int $id, string $inhalt, string $wer, string $gdt): void {
        Speicher::tun("UPDATE akte SET inhalt = ?, zeit = CAST(? AS INTEGER), wer = ?, gdt = ?, gdt_stand = '', gdt_text = '' WHERE termin = ?", [$inhalt, Zeit::jetzt(), mb_substr($wer, 0, 80), $gdt, $id]);
    }

    /** Quittungen der PCs übernehmen (stündlich, und vor jedem neuen Eintrag). $nur = ein Termin */
    public static function quittungen(\PraxisherzModul $k, ?int $nur = null): void {
        foreach (Speicher::zeilen("SELECT termin, gdt FROM akte WHERE gdt <> '' AND gdt_stand = ''" . ($nur !== null ? ' AND termin = ?' : ''), $nur !== null ? [$nur] : []) as $z) {
            $q = \PraxisherzGdt::quittung($k, (string)$z['gdt']);
            if (!in_array($q['stand'], ['ok', 'fehler'], true)) continue;
            Speicher::tun('UPDATE akte SET gdt_stand = ?, gdt_text = ? WHERE termin = ? AND gdt = ?', [$q['stand'], $q['text'], $z['termin'], $z['gdt']]);
            \PraxisherzGdt::quittungWeg($k, (string)$z['gdt']);
        }
    }

    /** Verlegt oder Verlegung zurückgenommen: Der Vermerk folgt dem Termin, der gerade gilt. */
    public static function umziehen(int $von, int $nach): void {
        if ($von === $nach || !self::am($von)) return;
        Speicher::tun('DELETE FROM akte WHERE termin = ?', [$nach]);
        Speicher::tun('UPDATE akte SET termin = CAST(? AS INTEGER) WHERE termin = ?', [$nach, $von]);
    }
}
