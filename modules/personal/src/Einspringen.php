<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * „Können Sie einspringen?“: Aus einer Lücke im Dienstplan eine Kollegin per SMS oder E-Mail fragen (Wunsch des Nutzers 21.12.2026; Vorgabe aus).
 * Antworten kann sie mit einem Tipp über den Link in der Nachricht (Antwortseite im Briefkasten, das Modul Fragebogen verschickt sie dann) oder in Praxisherz selbst.
 * Eine Zusage trägt nie von selbst ein: Die Leitung tippt den Namen an wie sonst auch. Ist die Lücke zu, erfährt jede Gefragte, ob sie eingetragen ist oder es sich erledigt hat.
 * Nie steht in einer Nachricht oder auf der Antwortseite, wer fehlt oder warum. Gemerkt in „einspringen_anfragen“ bis zum Abend des Tages.
 */
final class Einspringen {
    public const ARTEN = ['' => 'Aus', 'sms' => 'Per SMS, ohne Handynummer per E-Mail', 'mail' => 'Nur per E-Mail'];
    /** Beantwortbar, solange eine Anfrage einen dieser Stände hat. */
    public const OFFEN = ['wartet', 'geschickt', 'ja', 'nein'];
    /** Erst so lange nach dem Besetzen Bescheid geben (Sekunden): „Rückgängig“ soll niemanden erreichen. */
    public const BESCHEID_NACH = 120;
    /** Der Abgleich des Moduls Fragebogen läuft jede Minute; meldet er sich so lange nicht, geht die Nachricht ohne Link hinaus. */
    private const BEREIT_FRIST = 600;
    /** Weiter voraus gibt es keine Antwortseite (Grenze im Modul Fragebogen: 100 Tage); dann antwortet die Person in Praxisherz. */
    private const ONLINE_TAGE = 95;

    public static function art(): string {
        $a = Speicher::einstellung('einspringen', '');
        return isset(self::ARTEN[$a]) ? $a : '';
    }

    public static function einstellen(mixed $art): void {
        if (!is_string($art) || !isset(self::ARTEN[$art])) throw new InvalidArgumentException('Bitte einen Weg wählen.');
        Speicher::einstellen('einspringen', $art);
    }

    /** @return list<array> alle gemerkten Anfragen ab heute */
    public static function liste(): array {
        $d = json_decode(Speicher::einstellung('einspringen_anfragen', '[]'), true);
        $heute = Zeiten::heute();
        return array_values(array_filter(is_array($d) ? $d : [], static fn($a) => is_array($a) && ($a['tag'] ?? '') >= $heute));
    }

    private static function sichern(array $liste): void { Speicher::einstellen('einspringen_anfragen', (string)json_encode(array_slice(array_values($liste), -100), JSON_UNESCAPED_UNICODE)); }

    /** @return array<int,array> Akte → ihre Anfrage zu dieser offenen Lücke; Zurückgezogenes und Abgeschlossenes zählt nicht (die Lücke ist wieder offen: noch einmal fragbar) */
    public static function zurLuecke(string $key): array {
        $out = [];
        foreach (self::liste() as $a) if ($a['luecke'] === $key && !in_array($a['stand'], ['zurueck', 'eingetragen', 'erledigt'], true)) $out[(int)$a['ma']] = $a;
        return $out;
    }

    /** @return list<array> Anfragen, die diese Person noch beantworten (oder ändern) kann */
    public static function fuer(int $ma): array { return array_values(array_filter(self::liste(), static fn($a) => (int)$a['ma'] === $ma && in_array($a['stand'], self::OFFEN, true) && (int)$a['zu'] === 0)); }

    /** Wie ist die Person erreichbar? @param array{sms:bool,mail:bool} $bereit @param ?string $art null = Einstellung; Bescheid geht auf dem Weg der Frage @return array{0:string,1:string}|null [sms|mail, Nummer oder Adresse] */
    public static function weg(array $m, array $bereit, ?string $art = null): ?array {
        $art ??= self::art();
        $nr = \PraxisherzModul::handy((string)$m['telefon']);
        if ($art === 'sms' && $bereit['sms'] && $nr !== '') return ['sms', $nr];
        return $art !== '' && $bereit['mail'] && filter_var((string)$m['email'], FILTER_VALIDATE_EMAIL) ? ['mail', (string)$m['email']] : null;
    }

    /** Steht eine Antwortseite bereit (Briefkasten eingerichtet, Abgleich läuft)? */
    private static function online(string $weg): bool {
        $d = json_decode((string)@file_get_contents(Lehrpraxis::$austausch . '/einspringen-bereit.json'), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 && is_int($d['zeit'] ?? null) && $d['zeit'] > time() - self::BEREIT_FRIST && ($d[$weg] ?? false) === true;
    }

    /** „Mi 23.12., 8:00–12:00 Uhr, Empfang“ */
    public static function wann(array $a): string {
        return Zeiten::wochentag($a['tag']) . ' ' . substr($a['tag'], 8, 2) . '.' . substr($a['tag'], 5, 2) . '., ' . Dienst::spanne($a) . ' Uhr' . ($a['platz'] !== '' ? ', ' . $a['platz'] : '');
    }

    private static function schicken(\PraxisherzModul $k, array $weg, string $betreff, string $text): string {
        return $weg[0] === 'sms' ? $k->smsSenden($weg[1], mb_substr($text, 0, 320), 0, 7200) : $k->mailSenden($weg[1], $betreff, "Guten Tag,\n\n" . $text . "\n\n" . $k->signatur());
    }

    private static function praxis(\PraxisherzModul $k): string {
        $n = $k->praxis()['name'] ?: Speicher::einstellung('praxis_name', '');
        return mb_substr($n !== '' ? $n : 'Ihre Praxis', 0, 50);
    }

    /** Eine Person fragen; der Vorschlag wird neu gerechnet und muss noch gelten. @return array die Anfrage */
    public static function fragen(\PraxisherzModul $k, string $key, int $schicht, string $weg, int $ma, int $dienst, array $wer): array {
        if (self::art() === '') throw new InvalidArgumentException('Das Fragen per SMS oder E-Mail ist ausgeschaltet (Einstellungen → Dienstplan).');
        return Speicher::gesperrt(static function () use ($k, $key, $schicht, $weg, $ma, $dienst, $wer): array {
            $l = Luecken::eine($key);
            if (!$l) throw new InvalidArgumentException('Diese Lücke ist schon besetzt oder gibt es nicht mehr.');
            $l = Luecken::mitZeit($l, $schicht);
            $v = Luecken::vorschlaege($l);
            $x = array_values(array_filter(array_merge($v['frei'], $v['andere']), static fn($x) => $x['weg'] === $weg && $weg !== 'platz' && $x['ma'] === $ma && $x['dienst'] === $dienst))[0] ?? null;
            if (!$x) throw new InvalidArgumentException('Das passt inzwischen nicht mehr. Bitte neu wählen.');
            if ((self::zurLuecke($key)[$ma]['stand'] ?? 'fehler') !== 'fehler') throw new InvalidArgumentException($x['name'] . ' ist schon gefragt.');
            $m = Personal::mitarbeiter($ma, Zeiten::heute());
            $an = $m ? self::weg($m, $k->nachrichtenBereit()) : null;
            if (!$an) throw new InvalidArgumentException('Für ' . $x['name'] . ' fehlt eine Handynummer oder E-Mail-Adresse (Mein Konto), oder der Versand ist nicht eingerichtet (Einrichtung → Verbindungen).');
            $plaetze = array_filter(array_map(static fn($p) => Dienst::plaetze()[$p] ?? '', array_filter(Dienst::platzFolge($x['werte']))));
            $a = ['id' => bin2hex(random_bytes(8)), 'luecke' => $key, 'ma' => $ma, 'name' => $x['name'], 'tag' => $l['tag'], 'von' => (int)$x['werte']['von'], 'bis' => (int)$x['werte']['bis'],
                'platz' => mb_substr(implode(' → ', array_unique($plaetze)), 0, 40), 'per' => $an[0], 'online' => $l['tag'] <= Zeiten::plus(Zeiten::heute(), self::ONLINE_TAGE) && self::online($an[0]), 'stand' => 'wartet', 'zeit' => Zeiten::jetzt(), 'wer' => (string)$wer['name'], 'antwort' => 0, 'zu' => 0, 'job' => '', 'meldung' => ''];
            $frage = self::praxis($k) . ': Können Sie einspringen? ' . self::wann($a) . '. Das ist freiwillig. ';
            $betreff = 'Können Sie einspringen? ' . self::wann($a);
            if ($a['online']) {
                $ende = (int)strtotime($a['tag'] . ' 00:00:00') + $a['bis'] * 60;
                self::ablegen($a['id'], ['format' => 1, 'kennung' => $a['id'], 'per' => $an[0], 'an' => $an[1], 'wann' => self::wann($a), 'praxis' => self::praxis($k), 'bis' => max($ende, Zeiten::jetzt() + 3600), 'betreff' => $betreff,
                    'text' => $frage . 'Bitte hier antworten: {{link}}']);
            } else {
                $a['job'] = self::schicken($k, $an, $betreff, $frage . 'Bitte antworten Sie in Praxisherz unter Personal → Dienstplan oder rufen Sie kurz an.');
                $a['stand'] = 'geschickt';
            }
            self::sichern([...array_filter(self::liste(), static fn($x) => $x['luecke'] !== $key || (int)$x['ma'] !== $ma || $x['stand'] !== 'fehler'), $a]);   // der frühere Fehlschlag ist damit erledigt
            return $a;
        });
    }

    private static function ablegen(string $id, array $d): void {
        $ordner = Lehrpraxis::$austausch . '/einspringen';
        if (!is_dir($ordner) && !@mkdir($ordner, 0770) && !is_dir($ordner)) throw new InvalidArgumentException('Die Anfrage ließ sich nicht verschicken.');
        @chmod($ordner, 0770);
        $tmp = $ordner . '/.' . $id . '.tmp';
        if (@file_put_contents($tmp, (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) throw new InvalidArgumentException('Die Anfrage ließ sich nicht verschicken.');
        @chmod($tmp, 0660);
        rename($tmp, $ordner . '/' . $id . '.json');
    }

    /** Antwort in Praxisherz: nur die gefragte Person selbst. */
    public static function antworten(string $id, int $ma, bool $ja): void {
        Speicher::gesperrt(static function () use ($id, $ma, $ja): void {
            $da = false;
            $liste = self::liste();
            foreach ($liste as &$a) {
                if ($a['id'] !== $id || (int)$a['ma'] !== $ma || !in_array($a['stand'], self::OFFEN, true) || (int)$a['zu'] > 0) continue;
                $a['stand'] = $ja ? 'ja' : 'nein'; $a['antwort'] = Zeiten::jetzt(); $da = true;
            }
            unset($a);
            if (!$da) throw new InvalidArgumentException('Danke – das hat sich schon erledigt.');
            self::sichern($liste);
        });
    }

    /** Liegt der Auftrag noch beim Modul Fragebogen? Dann wegnehmen: Die Nachricht geht nicht mehr hinaus. */
    private static function nochNichtVerschickt(array $a): bool { return $a['stand'] === 'wartet' && @unlink(Lehrpraxis::$austausch . '/einspringen/' . $a['id'] . '.json'); }

    /** Anfrage zurückziehen: Die Person bekommt Bescheid, dass es sich erledigt hat (siehe abgleichen). */
    public static function zurueckziehen(string $id): void {
        Speicher::gesperrt(static function () use ($id): void {
            $liste = self::liste();
            foreach ($liste as &$a) if ($a['id'] === $id && in_array($a['stand'], self::OFFEN, true)) {
                $a['stand'] = $a['stand'] === 'nein' || self::nochNichtVerschickt($a) ? 'zurueck' : 'zurueckziehen';   // „nein“ und nie Verschicktes: kein Bescheid nötig
                $a['zu'] = Zeiten::jetzt();
            }
            unset($a);
            self::sichern($liste);
        });
    }

    /** Wird noch jemand gesucht? Fällt am selben Tag noch jemand aus, verdeckt dieser Ausfall die gefragte Lücke im Plan – erledigt ist sie dann nicht. */
    private static function nochOffen(array $a): bool {
        if (Luecken::eine($a['luecke'])) return true;
        if ($a['luecke'][0] === 'a') return false;
        foreach (Luecken::woche(Zeiten::montag($a['tag'])) as $l) if ($l['tag'] === $a['tag'] && ($l['art'] === 'ausfall' || ($l['art'] === 'mindest' && $a['luecke'][0] === 'm'))) return true;
        return false;
    }

    /** Steht die Person in der gefragten Zeit im Plan? */
    private static function eingetragen(array $a): bool {
        $st = Speicher::pdo()->prepare('SELECT 1 FROM dienste WHERE mitarbeiter = CAST(? AS INTEGER) AND datum = ? AND von <= CAST(? AS INTEGER) AND bis >= CAST(? AS INTEGER)');
        $st->execute([$a['ma'], $a['tag'], $a['von'], $a['bis']]);
        return $st->fetchColumn() !== false;
    }

    /** Stände und Antworten vom Modul Fragebogen übernehmen; nach dem Besetzen der Lücke Bescheid geben. Läuft bei Seitenaufrufen und beim Hinweis-Abruf; wirft nie. */
    public static function abgleichen(\PraxisherzModul $k): void {
        try {
            $dateien = [];
            foreach (@glob(Lehrpraxis::$austausch . '/einspringen-antwort/*.json') ?: [] as $f) if (preg_match('#/([0-9a-f]{16})\.(stand|antwort)\.json$#D', $f, $t)) $dateien[$t[1]][$t[2]] = $f;
            if (!self::liste()) {   // nichts mehr offen: auch die Namen vergangener Tage nicht behalten
                if (Speicher::einstellung('einspringen_anfragen', '[]') !== '[]') Speicher::gesperrt(static fn() => self::sichern(self::liste()));
                foreach ($dateien as $d) foreach ($d as $f) @unlink($f);
                return;
            }
            $bescheid = Speicher::gesperrt(static function () use ($k, $dateien): array {
                $jetzt = Zeiten::jetzt();
                $vorher = $liste = self::liste();
                $bescheid = $offen = [];
                foreach ($liste as &$a) {
                    foreach (['stand', 'antwort'] as $art) {
                        $d = isset($dateien[$a['id']][$art]) ? json_decode((string)@file_get_contents($dateien[$a['id']][$art], false, null, 0, 4000), true) : null;
                        if (!is_array($d) || ($d['format'] ?? 0) !== 1) continue;
                        if ($art === 'stand' && $a['stand'] === 'wartet') [$a['stand'], $a['meldung']] = ($d['ok'] ?? false) === true ? ['geschickt', ''] : ['fehler', is_string($d['meldung'] ?? null) ? mb_substr($d['meldung'], 0, 200) : ''];
                        if ($art === 'antwort' && is_bool($d['ja'] ?? null) && in_array($a['stand'], [...self::OFFEN, 'fehler'], true)) { $a['stand'] = $d['ja'] ? 'ja' : 'nein'; $a['antwort'] = $jetzt; }
                    }
                    if ($a['stand'] === 'geschickt' && $a['job'] !== '' && ($n = $k->nachricht($a['job']))['stand'] === 'fehler') [$a['stand'], $a['meldung']] = ['fehler', mb_substr($n['meldung'], 0, 200)];
                    // Fragebogen meldet sich nicht (ausgeschaltet, entfernt, gestört): nicht endlos „wird verschickt“
                    if ($a['stand'] === 'wartet' && $jetzt - (int)$a['zeit'] > self::BEREIT_FRIST) [$a['meldung'], $a['stand']] = [self::nochNichtVerschickt($a) ? 'Das Modul Fragebogen hat die Nachricht nicht abgeholt.' : 'unklar, ob die Nachricht hinausging', 'fehler'];
                    $weg = $a['stand'] === 'zurueckziehen';
                    if (!$weg && !in_array($a['stand'], self::OFFEN, true)) continue;
                    $drin = !$weg && self::eingetragen($a);   // fehlen mehrere, bleibt die Lücke offen: Für die Eingetragene ist sie trotzdem erledigt
                    if (!$weg && !$drin && ($offen[$a['luecke']] ??= self::nochOffen($a))) { $a['zu'] = 0; continue; }
                    if ((int)$a['zu'] === 0) $a['zu'] = $jetzt;
                    if ($jetzt - (int)$a['zu'] < self::BESCHEID_NACH) continue;
                    if (!self::nochNichtVerschickt($a) && ($a['stand'] !== 'nein' || $drin)) $bescheid[] = $a + ['drin' => $drin];
                    $a['stand'] = $weg ? 'zurueck' : ($drin ? 'eingetragen' : 'erledigt');
                }
                unset($a);
                if ($liste !== $vorher) self::sichern($liste);
                return $bescheid;
            });
            foreach ($dateien as $d) foreach ($d as $f) @unlink($f);
            foreach ($bescheid as $a) try {   // scheitert einer, bekommen die anderen trotzdem Bescheid
                $m = Personal::mitarbeiter((int)$a['ma'], Zeiten::heute());
                $an = $m ? self::weg($m, $k->nachrichtenBereit(), (string)$a['per']) : null;   // auch wenn das Fragen inzwischen ausgeschaltet ist
                if ($an) self::schicken($k, $an, ($a['drin'] ? 'Sie sind eingetragen: ' : 'Hat sich erledigt: ') . self::wann($a), self::praxis($k) . ': ' . ($a['drin'] ? 'Danke, Sie sind eingetragen: ' . self::wann($a) . '.'
                    : 'Die Anfrage zum Einspringen (' . self::wann($a) . ') hat sich erledigt. Vielen Dank.'));
            } catch (\Throwable $e) { error_log('personal: Einspringen, Bescheid: ' . get_class($e)); }
        } catch (\Throwable $e) { error_log('personal: Einspringen: ' . get_class($e)); }
    }

    /** Text zum Stand für die Leitung. */
    public static function standText(array $a): string {
        $um = date('H:i', (int)($a['antwort'] ?: $a['zeit']));
        return match ($a['stand']) {
            'ja' => 'springt ein (' . $um . ')', 'nein' => 'kann nicht (' . $um . ')', 'fehler' => 'nicht verschickt' . ($a['meldung'] !== '' ? ': ' . $a['meldung'] : ''),
            'wartet' => 'wird verschickt …', 'eingetragen' => 'eingetragen', 'erledigt', 'zurueckziehen' => 'erledigt', default => 'gefragt ' . $um . ', noch keine Antwort',
        };
    }
}
