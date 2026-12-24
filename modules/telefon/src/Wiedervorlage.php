<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Wiedervorlage eines Anliegens (Entwurf B, Wahl des Nutzers 17.12.2026): ein Klick „Morgen wieder vorlegen“ (bzw. am nächsten Praxistag – geschlossene
 * Tage, Feiertage und Wochenende ohne Sprechzeiten werden übersprungen), der Pfeil daneben öffnet die Auswahl (wann, für wen, auch als Aufgabe).
 * Bis zum Tag liegt das Anliegen unter „Später“, am Tag kommt es mit der Marke „Wiedervorlage“ zurück in seinen Reiter.
 * Ziel: alle, ein Arbeitsplatz aus dem Modul Aufgaben oder eine Person. Die Wiedervorlage lebt nur hier (Wunsch des Nutzers 17.12.2026: nichts doppelt);
 * Aufgaben zeigt in „Mein Tag“ nur die Zahl je Arbeitsplatz bzw. Person mit Link hierher (Austauschordner telefon_tasks, fuer-aufgaben.json,
 * docs/MODUL-SCHNITTSTELLE.md – ohne Patientendaten). Im Stand (Klartext) steht nur Tag, Ziel und wer; die Notiz geht verschlüsselt in den Verlauf.
 */
final class Wiedervorlage {
    public static string $austausch = '/var/spool/praxisherz/austausch/telefon_tasks';
    /** Paket „zeiten“ der Basis für Tests (sonst aus der Verbindung); Tag „heute“ für Tests. */
    public static ?array $paket = null;
    public static ?string $heute = null;
    public const MAX_TAGE = 180;
    public const NOTIZ_MAX = 300;
    private const WOCHE = [1 => 'mo', 2 => 'di', 3 => 'mi', 4 => 'do', 5 => 'fr', 6 => 'sa', 7 => 'so'];
    private const KURZ = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];

    public static function heute(): string { return self::$heute ?? date('Y-m-d'); }

    /** Uhrzeit HH:MM (Tests setzen sie fest). */
    public static ?string $uhr = null;
    public static function uhrJetzt(): string { return self::$uhr ?? date('H:i'); }

    /** Warum das Anliegen später wiederkommt: die Marke in der Liste. '' = von Hand gewählt. */
    public const GRUND = ['' => 'Wiedervorlage', 'karte' => 'wartet auf Karte', 'nicht' => 'nicht erreicht', 'kurz' => 'wartet auf Fragebogen', 'link' => 'wartet auf Terminwahl'];
    /** So viele Tage wartet ein Anliegen auf die Versichertenkarte. */
    public const KARTE_TAGE = 7;

    /** Uhrzeit einer Wiedervorlage ('' = der ganze Tag). */
    public static function uhrVon(array $wv): string { return is_string($wv['uhr'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $wv['uhr']) ? $wv['uhr'] : ''; }

    /** Ist diese Wiedervorlage dran? Mit Uhrzeit erst ab dann, sonst ab dem Morgen des Tages. */
    private static function dran(array $wv, ?string $heute = null): bool {
        $h = $heute ?? self::heute();
        return (string)$wv['tag'] < $h || ((string)$wv['tag'] === $h && self::uhrVon($wv) <= self::uhrJetzt());
    }

    /** „heute um 15:10“, „morgen“, „Di, 05.01.“ */
    public static function wannText(array $wv): string { return self::tagText((string)$wv['tag']) . (($u = self::uhrVon($wv)) !== '' ? ' um ' . $u : ''); }

    /** Kurz für die Marke in der Liste: „um 15:10“, „morgen“. */
    public static function markeText(array $wv): string { return ($u = self::uhrVon($wv)) !== '' && (string)$wv['tag'] === self::heute() ? 'um ' . $u : self::tagText((string)$wv['tag']); }

    /** In einer Stunde: [Tag, Uhrzeit]. */
    public static function inEinerStunde(): array {
        $t = (new \DateTimeImmutable(self::heute() . ' ' . self::uhrJetzt()))->modify('+1 hour');
        return [$t->format('Y-m-d'), $t->format('H:i')];
    }

    public static function plus(string $d, int $n): string { return (new \DateTimeImmutable($d))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d'); }

    public static function paket(?\PraxisherzModul $k): ?array {
        if (self::$paket !== null) return self::$paket;
        $p = $k?->verbindung('zeiten');
        return is_array($p) && ($p['format'] ?? 0) === 1 ? $p : null;
    }

    /**
     * Hat die Praxis an diesem Tag Sprechzeiten? Sonderöffnung = offen; Schließung (Urlaub, Feiertag …) ganztags = zu; sonst die Wochenzeiten.
     * Ohne Paket der Basis gelten Montag bis Freitag.
     */
    public static function offen(string $d, ?array $p): bool {
        if ($p === null) return (int)date('N', (int)strtotime($d)) <= 5;
        foreach ((array)($p['ereignisse'] ?? []) as $e) {
            if (!is_array($e) || (string)($e['von'] ?? '') > $d || (string)($e['bis'] ?? '') < $d) continue;
            if (($e['art'] ?? '') === 'sonder') return true;
            if ((array)($e['stunden'] ?? []) === []) return false;      // stundenweise Schließung: der Tag bleibt ein Praxistag
        }
        $tag = self::WOCHE[(int)date('N', (int)strtotime($d))];
        return (array)($p['woche']['sprech'][$tag] ?? []) !== [];
    }

    /** Ist jetzt Praxiszeit (vom ersten Beginn bis zum letzten Ende der Sprechzeiten, Mittagspause eingeschlossen)? Ohne Paket Mo–Fr 8 bis 18 Uhr. */
    public static function praxiszeit(?array $p, int $jetzt): bool {
        $d = date('Y-m-d', $jetzt);
        if (!self::offen($d, $p)) return false;
        $zeiten = $p === null ? ['08:00-18:00'] : (array)($p['woche']['sprech'][self::WOCHE[(int)date('N', $jetzt)]] ?? []);
        foreach ((array)($p['ereignisse'] ?? []) as $e) if (is_array($e) && ($e['art'] ?? '') === 'sonder' && (string)($e['von'] ?? '') <= $d && (string)($e['bis'] ?? '') >= $d) $zeiten = (array)($e['zeiten'] ?? []);
        $zeiten = array_values(preg_grep('/^\d\d:\d\d-\d\d:\d\d$/D', array_filter($zeiten, 'is_string')) ?: []);
        return $zeiten !== [] && min(array_map(fn($z) => substr($z, 0, 5), $zeiten)) <= date('H:i', $jetzt) && date('H:i', $jetzt) < max(array_map(fn($z) => substr($z, 6), $zeiten));
    }

    /** Warum an diesem Tag zu dieser Uhrzeit kein Termin passt („… ist geschlossen: Praxisurlaub“); '' = Sprechzeit oder keine Zeiten bekannt. */
    public static function keineSprechzeit(string $d, string $uhr, ?array $p): string {
        if ($p === null || array_filter((array)($p['woche']['sprech'] ?? [])) === []) return '';
        $wann = self::tagText($d);
        $wann = in_array($wann, ['heute', 'morgen', 'übermorgen'], true) ? mb_strtoupper(mb_substr($wann, 0, 1)) . mb_substr($wann, 1) : 'Am ' . $wann;
        if (!self::offen($d, $p)) {
            $grund = '';
            foreach ((array)($p['ereignisse'] ?? []) as $e) if (is_array($e) && (string)($e['von'] ?? '') <= $d && (string)($e['bis'] ?? '') >= $d && ($e['art'] ?? '') !== 'sonder' && is_string($e['titel'] ?? null)) $grund = trim($e['titel']);
            return $wann . ' ist die Praxis geschlossen' . ($grund !== '' ? ' (' . $grund . ')' : '') . '.';
        }
        $zeiten = array_values(preg_grep('/^\d\d:\d\d-\d\d:\d\d$/D', array_filter(Rueckfragen::fenster($d, $p), 'is_string')) ?: []);
        foreach ($zeiten as $z) if ($uhr >= substr($z, 0, 5) && $uhr < substr($z, 6)) return '';
        return $wann . ' ist um ' . $uhr . ' Uhr keine Sprechzeit' . ($zeiten ? ' (' . implode(' und ', array_map(static fn($z) => str_replace('-', ' bis ', $z), $zeiten)) . ' Uhr)' : '') . '.';
    }

    /** n-ter Praxistag nach $ab (höchstens MAX_TAGE weit; findet sich keiner, der Tag danach). */
    public static function naechster(?array $p, string $ab, int $n = 1): string {
        $d = $ab;
        for ($i = 0; $i < self::MAX_TAGE; $i++) {
            $d = self::plus($d, 1);
            if (self::offen($d, $p) && --$n <= 0) return $d;
        }
        return self::plus($ab, 1);
    }

    /** Erster Praxistag ab dem nächsten Montag. */
    public static function naechsteWoche(?array $p, string $ab): string {
        $montag = self::plus($ab, 8 - (int)date('N', (int)strtotime($ab)));
        return self::offen($montag, $p) ? $montag : self::naechster($p, $montag);
    }

    /** „morgen“, „übermorgen“ oder „Mi, 23.12.“ */
    public static function tagText(string $d, ?string $heute = null): string {
        $heute ??= self::heute();
        if ($d === self::plus($heute, 1)) return 'morgen';
        if ($d === self::plus($heute, 2)) return 'übermorgen';
        if ($d === $heute) return 'heute';
        return self::KURZ[(int)date('N', (int)strtotime($d))] . ', ' . date('d.m.', (int)strtotime($d));
    }

    public static function datumKurz(string $d): string { return self::KURZ[(int)date('N', (int)strtotime($d))] . ' ' . date('d.m.', (int)strtotime($d)); }

    /** Text des großen Knopfs: „Morgen wieder vorlegen“ oder „Am Mi, 23.12. wieder vorlegen“. */
    public static function knopfText(string $tag): string {
        $t = self::tagText($tag);
        return in_array($t, ['morgen', 'übermorgen'], true) ? mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1) . ' wieder vorlegen' : 'Am ' . $t . ' wieder vorlegen';
    }

    /** Vorschläge für „Wann“: nächster, übernächster Praxistag, nächste Woche. @return list<array{tag:string, text:string}> */
    public static function vorschlaege(?\PraxisherzModul $k): array {
        $p = self::paket($k);
        $h = self::heute();
        $eins = self::naechster($p, $h);
        $zwei = self::naechster($p, $h, 2);
        $woche = self::naechsteWoche($p, $h);
        $out = [['tag' => $eins, 'text' => ($eins === self::plus($h, 1) ? 'Morgen' : 'Nächster Praxistag') . ' (' . self::datumKurz($eins) . ')'],
            ['tag' => $zwei, 'text' => 'Übernächster Praxistag (' . self::datumKurz($zwei) . ')']];
        if ($woche > $zwei) $out[] = ['tag' => $woche, 'text' => 'Nächste Woche (' . self::datumKurz($woche) . ')'];
        return $out;
    }

    // ---- Arbeitsplätze aus dem Modul Aufgaben ---------------------------------------------------------------------
    /** Gibt es das Modul Aufgaben (Austauschordner)? */
    public static function aufgabenDa(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    /** @return list<array{id:int, name:string}> */
    public static function plaetze(): array {
        if (!self::aufgabenDa()) return [];
        $d = json_decode((string)@file_get_contents(self::$austausch . '/plaetze.json'), true);
        $out = [];
        foreach ((array)($d['plaetze'] ?? []) as $p) {
            if (is_array($p) && is_int($p['id'] ?? null) && $p['id'] > 0 && is_string($p['name'] ?? null) && $p['name'] !== '') $out[] = ['id' => $p['id'], 'name' => mb_substr($p['name'], 0, 60)];
        }
        return array_slice($out, 0, 40);
    }

    // ---- Zuletzt gewählt (je Person) ------------------------------------------------------------------------------
    private static function wahlDatei(): string { return Anlage::$data . '/wiedervorlage-wahl.json'; }

    /** Zuletzt gewähltes Ziel dieser Person ('' = alle); der Ein-Klick-Knopf nimmt es wieder. */
    public static function wahl(string $login): string {
        $d = json_decode((string)@file_get_contents(self::wahlDatei()), true);
        return is_string($d[$login]['fuer'] ?? null) ? $d[$login]['fuer'] : '';
    }

    private static function wahlMerken(string $login, string $fuer): void {
        $d = json_decode((string)@file_get_contents(self::wahlDatei()), true);
        $d = is_array($d) ? array_slice($d, -200, null, true) : [];
        $d[$login] = ['fuer' => $fuer];
        @file_put_contents(self::wahlDatei(), (string)json_encode($d, JSON_UNESCAPED_UNICODE));
        @chmod(self::wahlDatei(), 0600);
    }

    /** Ziel als Text: „Anmeldung“, „Anna Beispiel“ oder '' (alle). Unbekannte Ziele werfen. */
    public static function zielName(\PraxisherzModul $k, string $fuer): string {
        if ($fuer === '') return '';
        if (preg_match('/^p:([0-9]{1,9})$/D', $fuer, $m)) {
            foreach (self::plaetze() as $p) if ($p['id'] === (int)$m[1]) return $p['name'];
            throw new \InvalidArgumentException('Diesen Arbeitsplatz gibt es im Modul Aufgaben nicht (mehr).');
        }
        if (preg_match('/^u:([A-Za-z0-9._-]{1,64})$/D', $fuer, $m)) {
            if ($m[1] === $k->benutzer()) return $k->name() ?: $k->benutzer();
            foreach ($k->personen() as $p) if (($p['login'] ?? '') === $m[1]) return (string)($p['name'] ?? $m[1]);
            throw new \InvalidArgumentException('Diese Person gibt es nicht.');
        }
        throw new \InvalidArgumentException('Bitte wählen, für wen die Wiedervorlage ist.');
    }

    /** Ist die Wiedervorlage noch nicht dran (Reiter „Später“)? Hat die Person seitdem vergeblich angerufen, steht das Anliegen schon vorher wieder in seinem Reiter. */
    public static function spaeter(array $st, ?string $heute = null): bool {
        return Kontaktliste::wartet($st) || (is_array($st['wv'] ?? null) && !self::dran($st['wv'], $heute) && !self::angerufen($st));
    }

    /** Vergeblicher Anruf, seit die Wiedervorlage gesetzt wurde (und danach kein Gespräch)? Eine neue Wiedervorlage legt das Anliegen wieder zurück. */
    public static function angerufen(array $st): bool {
        $a = $st['anrufe'] ?? null;
        if (!is_array($a) || !($a['k'] ?? [])) return false;
        $t = max($a['k']);
        return $t > (int)($st['wv']['seit'] ?? 0) && $t > (int)($a['gespraech'] ?? 0);
    }

    /** Ist sie heute dran (oder überfällig)? */
    public static function faellig(array $st, ?string $heute = null): bool { return is_array($st['wv'] ?? null) && self::dran($st['wv'], $heute); }

    /** Tag einer Wiedervorlage (JJJJ-MM-TT): nach heute, höchstens MAX_TAGE voraus; $heute = heute geht auch. */
    public static function tagPruefen(string $wann, bool $heute = false): void {
        $h = self::heute();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $wann) || !checkdate((int)substr($wann, 5, 2), (int)substr($wann, 8, 2), (int)substr($wann, 0, 4))) throw new \InvalidArgumentException($heute ? 'Bitte einen Tag wählen.' : 'Bitte einen Tag für die Wiedervorlage wählen.');
        if ($wann < $h || ($wann === $h && !$heute)) throw new \InvalidArgumentException($heute ? 'Bitte heute oder einen späteren Tag wählen.' : 'Die Wiedervorlage muss nach heute liegen.');
        if ($wann > self::plus($h, self::MAX_TAGE)) throw new \InvalidArgumentException('Höchstens ' . self::MAX_TAGE . ' Tage im Voraus.');
    }

    /**
     * Wiedervorlage setzen. $p: tag (JJJJ-MM-TT) oder wann (= tag) bzw. wann=datum + datum, fuer ('' | p:<platz> | u:<login> | person + person),
     * notiz. $heute = auch heute erlaubt (Aufgabe zum Patienten). Liefert die Meldung für die Seite.
     */
    public static function setzen(\PraxisherzModul $k, string $id, array $p, bool $heute = false): string {
        $wann = (string)($p['wann'] ?? $p['tag'] ?? '');
        if ($wann === 'datum') $wann = (string)($p['datum'] ?? '');
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', trim($wann), $m)) $wann = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        self::tagPruefen($wann, $heute);
        $fuer = (string)($p['fuer'] ?? '');
        if ($fuer === 'person') $fuer = 'u:' . (string)($p['person'] ?? '');
        $fuerName = self::zielName($k, $fuer);
        $notiz = trim((string)preg_replace('/[\x00-\x09\x0b-\x1f\x7f]+/u', ' ', str_replace("\r", '', (string)($p['notiz'] ?? ''))));
        if (mb_strlen($notiz) > self::NOTIZ_MAX) throw new \InvalidArgumentException('Notiz: höchstens ' . self::NOTIZ_MAX . ' Zeichen.');
        $v = Vorgaenge::eins($k, $id);
        if ($v === null || ($v['ort'] ?? '') !== 'offen') throw new \InvalidArgumentException('Nur offene Anliegen lassen sich wieder vorlegen.');
        $wv = ['tag' => $wann, 'fuer' => $fuer, 'fuer_name' => $fuerName, 'von' => $k->benutzer(), 'von_name' => $k->name() ?: $k->benutzer(), 'seit' => time()];
        Vorgaenge::wiedervorlageSetzen($id, $wv);
        if (!$heute) self::wahlMerken($k->benutzer(), $fuer);     // die Aufgabe hat ihre eigene Auswahl
        $text = 'Wiedervorlage ' . self::tagText($wann) . ($fuerName !== '' ? ' für ' . $fuerName : '');
        Vorgaenge::kommentieren($k, $id, $text . ($notiz !== '' ? ': ' . $notiz : '.'));
        return $text . '. Bis dahin steht das Anliegen unter „Später“.';
    }

    /** Wiedervorlage aufheben (Anliegen kommt gleich zurück); die Aufgabe in Aufgaben verschwindet. */
    public static function aufheben(\PraxisherzModul $k, string $id): void {
        if (Vorgaenge::wiedervorlageSetzen($id, null) === null) return;
        Vorgaenge::kommentieren($k, $id, 'Wiedervorlage aufgehoben.');
    }

    // ---- Austausch mit Aufgaben: nur Zahlen ------------------------------------------------------------------------
    /**
     * Zahlen für „Mein Tag“ im Modul Aufgaben ablegen (fuer-aufgaben.json): je Tag und Ziel die Zahl offener Wiedervorlagen, nie Patientendaten.
     * Schreibt nur, wenn sich etwas geändert hat; ohne Modul Aufgaben geschieht nichts.
     */
    public static function melden(): void {
        if (!self::aufgabenDa()) return;
        $zahl = [];
        foreach (Vorgaenge::wiedervorlagen() as $wv) {
            $key = (string)$wv['tag'] . '|' . (string)($wv['fuer'] ?? '');
            $zahl[$key] = ($zahl[$key] ?? 0) + 1;
        }
        ksort($zahl);
        $eintraege = [];
        foreach ($zahl as $key => $n) { [$tag, $fuer] = explode('|', $key, 2); $eintraege[] = ['ab' => $tag, 'fuer' => $fuer, 'art' => 'wiedervorlage', 'n' => $n]; }
        $neu = (string)json_encode(['format' => 1, 'eintraege' => $eintraege], JSON_UNESCAPED_UNICODE);
        $datei = self::$austausch . '/fuer-aufgaben.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.neu';
        if (@file_put_contents($tmp, $neu) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }
}
