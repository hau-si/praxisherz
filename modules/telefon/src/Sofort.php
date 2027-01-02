<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Fertige Antworten mit einem Klick (Wünsche des Nutzers 24.12.2026): „SMS: Rezept ist fertig“, „SMS: Bitte Termin vereinbaren“, „Karte fehlt“, „Termin mitteilen“
 * und „Wir haben versucht, Sie zu erreichen“. Der Text steht immer lesbar daneben, bevor geklickt wird.
 *
 * Nie die falsche Nachricht: Der Hauptknopf schickt nur, was der Server unmittelbar vor dem Versand selbst noch einmal genauso vorschlägt (Marke über Text, Nummer
 * und Verlauf). Hat inzwischen eine Kollegin geschrieben, der Arzt anders geantwortet oder jemand den Patienten geändert, geht nichts hinaus. Nach einer Rückfrage
 * bestimmt die angetippte Antwort den Knopf (Rueckfragen::folge); selbst geschriebene Antworten öffnen nur das leere Textfeld.
 */
final class Sofort {
    /** Kennungen der mitgelieferten Texte (Praxis → Texte und Signatur, core/php/Texte.php). Gelöscht = der Knopf entfällt. */
    public const KARTE = 'm0000008';
    public const TERMIN = 'm0000009';
    public const NICHT = 'm0000010';
    public const ERST_TERMIN = 'm0000011';
    /** Diese Texte haben am Anliegen einen eigenen Knopf und stehen deshalb nicht noch einmal unter den Antworttexten. */
    public const EIGEN = [self::KARTE, self::TERMIN, self::NICHT];

    /** Sicher zugeordneter Patient: von Hand gewählt oder zwei Merkmale im Verzeichnis (Name, Geburtsdatum, Nummer); sonst null. */
    public static function patient(\PraxisherzModul $k, array $v): ?array {
        if (isset($v['fehler'])) return null;
        $p = Vorgaenge::gewaehlt($k, $v) ?? Verzeichnis::zuordnen(Verzeichnis::zumAnliegen((array)$v['daten']))['p'];
        if ($p === null || !array_key_exists('sicher', $p) || $p['sicher']) return $p;
        // Name stimmt und die Rückrufnummer ist seine eingetragene Handynummer: auch das sind zwei Merkmale (das Register der Nummern kennt sie nicht immer)
        $w = static fn(string $f): string => is_scalar($v['daten'][$f] ?? null) ? Vorgaenge::handynummer(trim((string)$v['daten'][$f])) : '';
        $handy = (string)($p['handy'] ?? '');
        return $handy !== '' && in_array('name', $p['gruende'], true) && in_array($handy, [$w('telefon'), $w('id')], true) ? $p : null;
    }

    /** Hat der Patient „nein“ zu SMS gesagt (Praxis → Patienten)? */
    public static function smsNein(?array $patient): bool {
        if ($patient === null) return false;
        $e = isset($patient['einw_sms']) ? $patient : ((int)($patient['rid'] ?? 0) > 0 ? Verzeichnis::eintrag((int)$patient['rid']) : Verzeichnis::nachPatientennummer((string)($patient['nummer'] ?? '')));
        return ($e['einw_sms'] ?? '') === 'nein';
    }

    /** Verzeichnis::fremdeNummer zu diesem Anliegen. Auch der nur vermutete Patient zählt: Sonst fiele die Nummer einer früheren Auskunftsperson nicht auf. */
    public static function fremd(array $v, ?array $patient, string $nr): ?array {
        return Verzeichnis::fremdeNummer($patient ?? Verzeichnis::zuordnen(Verzeichnis::zumAnliegen((array)$v['daten']))['p'], $nr);
    }

    /**
     * Wem gehört die Nummer oder Adresse, an die gleich etwas geht, außer dem Patienten (PraxisherzPatienten::fremd, die eine Regel der Basis)? satz steht vor dem Knopf,
     * frage = seine Rückfrage, fremd = Marken für das Formular. Alles '' = niemandem sonst. $schrieb: Antwort an den, der selbst geschrieben hat, geht nach dem Hinweis ohne Rückfrage.
     * @return array{satz:string, frage:string, fremd:string}
     */
    public static function hinweis(array $v, ?array $patient, string $an, bool $schrieb = false): array {
        $f = $an === '' ? [] : Verzeichnis::fremd($patient ?? Verzeichnis::zuordnen(Verzeichnis::zumAnliegen((array)$v['daten']))['p'], $an);
        return ['satz' => implode(' ', array_column($f, 'satz')), 'frage' => $f && !$schrieb ? \PraxisherzPatienten::fremdFrage($f) : '', 'fremd' => implode(',', array_column($f, 'marke'))];
    }

    /** Unmittelbar vor dem Senden: Stand am Knopf, wem die Nummer oder Adresse gehört ($gezeigt = Feld „fremd“)? Sonst geht nichts hinaus; der Hinweis steht danach da. */
    public static function hinweisPruefen(\PraxisherzModul $k, string $id, string $an, mixed $gezeigt): void {
        $v = Vorgaenge::eins($k, $id);
        if ($v === null || isset($v['fehler']) || $an === '') return;
        $f = Verzeichnis::fremd(self::patient($k, $v) ?? Verzeichnis::zuordnen(Verzeichnis::zumAnliegen((array)$v['daten']))['p'], $an);
        if ($f && ($grund = \PraxisherzPatienten::fremdPruefen($f, $gezeigt)) !== '') throw new \InvalidArgumentException($grund);
    }

    /**
     * Steht die Nummer oder Adresse, an die gleich etwas geht, beim Patienten (Verzeichnis::seine) oder bei einer seiner Auskunftspersonen? hinterlegt = false: Fertige
     * Antworten, Anrede und Namen gibt es dorthin nicht, nur den neutralen Text der Basis – gleich ob jemand gefunden wurde oder nicht. stimmt (Marke) = der Patient hat
     * noch keine andere, ein Klick bestätigt sie und sendet; bisher = dort steht eine andere, erst nachfragen und ersetzen.
     * @return array{hinterlegt:bool, stimmt:string, bisher:string}
     */
    public static function kontakt(array $v, ?array $patient, string $an): array {
        $o = ['hinterlegt' => false, 'stimmt' => '', 'bisher' => ''];
        if ($an === '' || $patient === null) return $o;
        if (Verzeichnis::seine($patient, $an)) return ['hinterlegt' => true] + $o;
        $mail = str_contains($an, '@');
        $ausk = $mail ? null : self::fremd($v, $patient, $an);
        if ($ausk !== null) return ['hinterlegt' => $ausk['gilt'] && Verzeichnis::festName($an) === ''] + $o;
        if (($mail && ($v['daten']['echt'] ?? '') === 'nein') || (!$mail && self::smsNein($patient))) return $o;       // gefälschter Absender, keine SMS gewünscht: nichts zum Bestätigen
        // Schreibt jemand mit anderem oder ohne Namen (Tochter, Pflegekraft), wird seine Adresse nicht nebenbei die des Patienten; dafür gibt es „beim Patienten speichern“
        if ($mail && !\PraxisherzModul::selbst(trim((string)($v['daten']['vorname'] ?? '') . ' ' . (string)($v['daten']['nachname'] ?? '')), $patient)) return $o;
        $bisher = Verzeichnis::bisher($patient, $an);
        if ($bisher === null) return $o;
        return $bisher !== '' ? ['bisher' => $bisher] + $o : ['stimmt' => substr(hash('sha256', 'stimmt|' . ltrim((string)$patient['nummer'], '0') . '|' . mb_strtolower($an)), 0, 16)] + $o;
    }

    private const NICHT_HINTERLEGT = 'Diese Nummer oder Adresse ist beim Patienten nicht hinterlegt. Es wurde nichts verschickt. Bitte prüfen und noch einmal senden.';

    /** Unmittelbar vor einer fertigen Antwort: nur an Hinterlegtes; mit der Marke vom Knopf „Nummer stimmt – eintragen und senden“ kommt sie jetzt beim Patienten dazu. */
    public static function bestaetigen(\PraxisherzModul $k, array $v, ?array $patient, string $an, mixed $stimmt): void {
        $x = self::kontakt($v, $patient, $an);
        if ($x['hinterlegt']) return;
        if ($x['stimmt'] === '' || !is_string($stimmt) || !hash_equals($x['stimmt'], $stimmt)) throw new \InvalidArgumentException(self::NICHT_HINTERLEGT);
        Verzeichnis::bestaetigen((array)$patient, $an, $k->name() ?: $k->benutzer());
    }

    /**
     * Selbst geschriebener Text am Anliegen (SMS oder E-Mail): an Hinterlegtes und mit dem neutralen Text ohne Weiteres; sonst nur, wenn die Nummer eben bestätigt wurde
     * (Feld stimmt) oder das Formular nachgefragt hat (Feld ungeprueft).
     */
    public static function freiPruefen(\PraxisherzModul $k, string $id, string $an, string $text, array $ein): void {
        $v = Vorgaenge::eins($k, $id);
        if ($v === null || isset($v['fehler']) || $an === '' || trim($text) === self::neutralerText($k)) return;
        $p = self::patient($k, $v);
        $x = self::kontakt($v, $p, $an);
        if ($x['hinterlegt']) return;
        $stimmt = is_string($ein['stimmt'] ?? null) ? $ein['stimmt'] : '';
        // Bestätigt wird nur, was am Knopf stand; eine von Hand getippte andere Nummer gilt als ungeprüft
        if ($stimmt !== '' && strcasecmp($an, self::eigene($v)) === 0) { self::bestaetigen($k, $v, $p, $an, $stimmt); return; }
        if (($ein['ungeprueft'] ?? '') !== '1') throw new \InvalidArgumentException(self::NICHT_HINTERLEGT);
    }

    /** Nummer (SMS) bzw. Absenderadresse des Anliegens. */
    private static function eigene(array $v): string {
        $w = static fn(string $f): string => is_scalar($v['daten'][$f] ?? null) ? trim((string)$v['daten'][$f]) : '';
        return ($v['daten']['quelle'] ?? '') === 'email' ? $w('email') : (Vorgaenge::handynummer($w('telefon')) ?: Vorgaenge::handynummer($w('id')));
    }

    /** „Bitte rufen Sie uns an“, für alle gleich (Basis: Texte::NEUTRAL). */
    public static function neutralerText(\PraxisherzModul $k): string {
        if (method_exists($k, 'neutralerText')) return $k->neutralerText();
        $praxis = $k->praxis();
        $tel = Antworttexte::praxisTelefon((string)($praxis['contact'] ?? ''));
        return 'Guten Tag, bitte rufen Sie uns an' . ($tel !== '' ? ' (' . $tel . ')' : '') . '. Ihre ' . (trim((string)($praxis['name'] ?? '')) ?: 'Praxis');
    }

    /**
     * Auf welchem Weg eine fertige Antwort hinausgeht: E-Mail-Anliegen per E-Mail an den Absender, sonst SMS an die Handynummer des Anliegens; null = geht nicht.
     * Gehört die Nummer einer Auskunftsperson des Patienten, steht in „wem“, wer das ist (die Ansicht zeigt es neben der Nummer); an eine frühere geht nichts.
     * Ist die Nummer nicht hinterlegt (kontakt), bleibt der Weg offen, egal was beim Patienten steht: Sonst ließe sich daran ablesen, dass es ihn gibt.
     * $sms: bereit, mail_bereit. @return ?array{weg:string, an:string, wem:string, hinterlegt:bool, stimmt:string, bisher:string}
     */
    public static function weg(array $v, ?array $patient, array $sms): ?array {
        if (isset($v['fehler']) || ($v['ort'] ?? 'offen') !== 'offen' || Vorgaenge::systemfehler($v) || ($v['daten']['quelle'] ?? '') === 'kim') return null;
        $w = static fn(string $f): string => is_scalar($v['daten'][$f] ?? null) ? trim((string)$v['daten'][$f]) : '';
        if (($v['daten']['quelle'] ?? '') === 'email') {
            return ($sms['mail_bereit'] ?? false) && $w('email') !== '' && !Vorgaenge::istSpam((string)$v['id'], $v['stand']) ? ['weg' => 'mail', 'an' => $w('email'), 'wem' => ''] + self::kontakt($v, $patient, $w('email')) : null;
        }
        $nr = self::eigene($v);
        if (!($sms['bereit'] ?? false) || $nr === '') return null;
        $kontakt = self::kontakt($v, $patient, $nr);
        if ($kontakt['hinterlegt'] && self::smsNein($patient)) return null;
        return ['weg' => 'sms', 'an' => $nr, 'wem' => self::fremd($v, $patient, $nr)['wer'] ?? ''] + $kontakt;
    }

    /** Fertiger Text nach Kennung mit eingesetzten Platzhaltern; '' = von der Praxis gelöscht oder für diesen Weg nicht vorgesehen. */
    public static function text(string $kennung, array $v, array $praxis, string $weg, ?array $patient, array $werte = []): string {
        foreach (Antworttexte::alle($weg) as $t) if ($t['id'] === $kennung) return Antworttexte::einsetzen($t['text'], $v, $praxis, null, $patient, $weg === 'mail' ? Vorgaenge::MAIL_MAX : Antworttexte::MAX_TEXT, $werte, $weg);
        return '';
    }

    /**
     * Der Hauptknopf „SMS: … ist fertig“ bzw. nach einer Rückfrage „SMS: Bitte Termin vereinbaren“; null = kein Versand mit einem Klick (dann öffnet sich das Feld).
     * $sms: bereit, praxis_daten. @return ?array{art:string, titel:string, text:string, an:string, marke:string}
     */
    public static function vorschlag(array $v, ?array $patient, array $sms, ?string $folge = null): ?array {
        $id = (string)($v['id'] ?? '');
        $weg = self::weg($v, $patient, $sms);
        if ($weg === null || $weg['weg'] !== 'sms' || $weg['wem'] !== '' || $patient === null || (!$weg['hinterlegt'] && $weg['stimmt'] === '') || ($v['stand']['status'] ?? '') === 'ruecksprache') return null;
        if ((Vorgaenge::smsListe()[$id] ?? []) !== []) return null;       // zu diesem Anliegen ist schon eine Nachricht hinausgegangen
        $folge ??= Rueckfragen::folge($v);
        $praxis = (array)($sms['praxis_daten'] ?? []);
        if ($folge === 'termin') {
            $text = self::text(self::ERST_TERMIN, $v, $praxis, 'sms', $patient);
            return $text === '' ? null : self::fertig($v, $folge, 'SMS: Bitte Termin vereinbaren', $text, $weg, $patient);
        }
        if (!in_array($folge, ['', 'ja'], true) || !empty($v['daten']['pruefen']) || Antworttexte::gemischt($v)) return null;
        $arten = Ansicht::erkannteArten($v);
        $art = $arten === ['rezeptbestellung'] ? 'rezept' : ($arten === ['ueb_req'] ? 'ueberweisung' : '');
        if ($art === '') return null;
        $t = Antworttexte::fuer($v, $praxis, 'sms', $patient)[0] ?? null;
        if ($t === null || $t['art'] !== $art || Antworttexte::laesstOffen($t['text']) || ($art === 'rezept' && Antworttexte::bittetUmKarte($t['titel'] . ' ' . $t['text']))) return null;
        return self::fertig($v, $art, $art === 'rezept' ? 'SMS: Rezept ist fertig' : 'SMS: Überweisung ist fertig', $t['text'], $weg, $patient);
    }

    private static function fertig(array $v, string $art, string $titel, string $text, array $weg, array $patient): array {
        $zuletzt = 0;
        $an = $weg['an'];
        $wem = self::hinweis($v, $patient, $an);
        foreach ((array)($v['kommentare'] ?? []) as $x) if (in_array($x['art'] ?? '', ['frage', 'antwort'], true)) $zuletzt = max($zuletzt, (int)($x['zeit'] ?? 0));
        return ['art' => $art, 'titel' => $titel, 'text' => $text, 'an' => $an, 'satz' => $wem['satz'], 'stimmt' => $weg['stimmt'], 'marke' => substr(hash('sha256', json_encode([(string)$v['id'], $art, $text, $an, $zuletzt, $wem['fremd'], $weg['stimmt']], JSON_THROW_ON_ERROR)), 0, 32)];
    }

    /** Was am Anliegen angeboten wird, fertig zum Anzeigen: sofort (Hauptknopf), weg und an, die Texte karte, termin, nicht ('' = gibt es hier nicht), kurz (Kurzfragebögen), folge, nein. */
    public static function angebote(\PraxisherzModul $k, array $v): array {
        $leer = ['folge' => Rueckfragen::folge($v), 'sofort' => null, 'nein' => false, 'weg' => '', 'an' => '', 'wem' => '', 'karte' => '', 'termin' => '', 'nicht' => '', 'satz' => '', 'frage' => '', 'fremd' => '', 'kurz' => ['boegen' => [], 'text' => ''],
            'hinterlegt' => false, 'stimmt' => '', 'bisher' => '', 'neutral' => ''];
        if (isset($v['fehler']) || ($v['ort'] ?? '') !== 'offen') return $leer;
        $p = self::patient($k, $v);
        $lage = self::lage($k);
        $weg = self::weg($v, $p, $lage);
        $leer['nein'] = self::smsNein($p);
        if ($weg === null) return $leer;
        // Nicht hinterlegt: für alle dasselbe. Fertige Antworten gibt es erst, wenn das Team die Nummer mit dem Senden bestätigen kann
        $dazu = $weg + self::hinweis($v, $p, $weg['an'], $weg['weg'] === 'mail') + ['neutral' => $weg['hinterlegt'] ? '' : self::neutralerText($k)];
        if (!$weg['hinterlegt'] && $weg['stimmt'] === '') return $dazu + $leer;
        $text = static fn(string $kennung, array $werte = []): string => self::text($kennung, $v, $lage['praxis_daten'], $weg['weg'], $p, $werte);
        return ['sofort' => self::vorschlag($v, $p, $lage, $leer['folge']), 'karte' => ($v['typ'] ?? '') === 'aufgelegt' || (($v['stand']['wv']['grund'] ?? '') === 'karte' && Wiedervorlage::spaeter($v['stand'])) ? '' : $text(self::KARTE), 'termin' => $text(self::TERMIN, ['termin' => FertigAnsicht::TERMIN_OFFEN]),
            'nicht' => $weg['weg'] === 'sms' ? $text(self::NICHT) : '', 'kurz' => Kurzbogen::angebot($k, $v, $p, $weg)] + $dazu + $leer;
    }

    private const GEAENDERT = 'Am Anliegen hat sich gerade etwas geändert, es wurde nichts verschickt. Bitte den Text noch einmal ansehen.';

    public static function lage(\PraxisherzModul $k): array {
        $b = $k->nachrichtenBereit();
        return ['bereit' => $b['sms'], 'mail_bereit' => $b['mail'], 'praxis_daten' => $k->praxis()];
    }

    public static function offenes(\PraxisherzModul $k, string $id): array {
        $v = Vorgaenge::eins($k, $id);
        if ($v === null || isset($v['fehler'])) throw new \InvalidArgumentException('Das Anliegen gibt es nicht mehr.');
        if (($v['ort'] ?? '') !== 'offen') throw new \InvalidArgumentException('Dieses Anliegen ist schon erledigt. Es ging keine weitere Nachricht hinaus.');
        return $v;
    }

    /** Ein Klick: genau den gezeigten Text schicken und das Anliegen erledigen. @return array{job:string, an:string, text:string, titel:string} */
    public static function senden(\PraxisherzModul $k, string $id, string $marke, int $warten): array {
        return Anlage::gesperrt('sofort', static function () use ($k, $id, $marke, $warten): array {
            $v = self::offenes($k, $id);
            $p = self::patient($k, $v);
            $s = self::vorschlag($v, $p, self::lage($k));
            if ($s === null || !hash_equals($s['marke'], $marke)) throw new \InvalidArgumentException(self::GEAENDERT);
            self::bestaetigen($k, $v, $p, $s['an'], $s['stimmt']);       // die Marke gilt nur für genau diesen Stand, also auch für „Nummer stimmt“
            $job = Vorgaenge::smsSenden($k, $id, $s['an'], $s['text'], $warten);
            Vorgaenge::erledigen($k, $id, $job);
            return ['job' => $job] + $s;
        });
    }

    /** Fertige Antwort nach Kennung verschicken (SMS, bei E-Mail-Anliegen E-Mail). @return array{job:string, weg:string, an:string, text:string} */
    private static function schicken(\PraxisherzModul $k, string $id, string $kennung, int $warten, array $werte = [], bool $nurSms = false, mixed $gezeigt = '', mixed $stimmt = ''): array {
        $v = self::offenes($k, $id);
        $p = self::patient($k, $v);
        $lage = self::lage($k);
        $weg = self::weg($v, $p, $lage);
        if ($weg === null || ($nurSms && $weg['weg'] !== 'sms')) throw new \InvalidArgumentException('Hier geht keine Nachricht: Es fehlt eine Handynummer, der Patient möchte keine SMS, oder die Nummer gehört einer früheren Auskunftsperson.');
        $text = self::text($kennung, $v, $lage['praxis_daten'], $weg['weg'], $p, $werte);
        if ($text === '') throw new \InvalidArgumentException('Diesen Text gibt es nicht mehr.');
        if ($weg['weg'] === 'sms') self::hinweisPruefen($k, $id, $weg['an'], $gezeigt);
        self::bestaetigen($k, $v, $p, $weg['an'], $stimmt);
        $job = $weg['weg'] === 'mail' ? Vorgaenge::mailSenden($k, $id, $text, trim((string)($lage['praxis_daten']['name'] ?? '')), null, null, $warten) : Vorgaenge::smsSenden($k, $id, $weg['an'], $text, $warten);
        return ['job' => $job, 'text' => $text] + $weg;
    }

    /**
     * Der eine Text für Nummern und Adressen, die nicht beim Patienten hinterlegt sind (neutralerText). Das Anliegen bleibt offen. @return array{job:string, weg:string, an:string, text:string}
     */
    public static function neutral(\PraxisherzModul $k, string $id, int $warten, mixed $gezeigt = ''): array {
        return Anlage::gesperrt('sofort', static function () use ($k, $id, $warten, $gezeigt): array {
            $v = self::offenes($k, $id);
            $lage = self::lage($k);
            $weg = self::weg($v, self::patient($k, $v), $lage) ?? throw new \InvalidArgumentException('Hier geht keine Nachricht: Es fehlt eine Handynummer oder E-Mail-Adresse.');
            self::hinweisPruefen($k, $id, $weg['an'], $weg['weg'] === 'mail' ? implode(',', array_column(Verzeichnis::fremd(self::patient($k, $v), $weg['an']), 'marke')) : $gezeigt);
            $text = self::neutralerText($k);
            $sms = (Vorgaenge::smsListe()[$id] ?? []) ?: [[]];
            $zuletzt = $weg['weg'] === 'sms' ? (int)(end($sms)['zeit'] ?? 0) : 0;
            if ($weg['weg'] === 'mail') foreach ((array)($v['kommentare'] ?? []) as $x) if (($x['art'] ?? '') === 'mail' && str_contains((string)($x['text'] ?? ''), $text)) $zuletzt = max($zuletzt, (int)($x['zeit'] ?? 0));
            if (time() - $zuletzt < self::NOCHMAL) throw new \InvalidArgumentException('Diese Nachricht ist schon hinausgegangen.');
            $job = $weg['weg'] === 'mail' ? Vorgaenge::mailSenden($k, $id, $text, trim((string)($lage['praxis_daten']['name'] ?? '')), null, null, $warten) : Vorgaenge::smsSenden($k, $id, $weg['an'], $text, $warten);
            return ['job' => $job, 'text' => $text] + $weg;
        });
    }

    /** Doppelklick oder zweiter PC: dieselbe Bitte geht innerhalb dieser Zeit nicht noch einmal hinaus. */
    private const NOCHMAL = 120;

    /** Gehört die letzte SMS zu dieser Wiedervorlage und ist sie eben erst hinausgegangen? (Auch ohne „Rückgängig“, dann steht nichts am Stand.) */
    private static function eben(string $id, array $st, string $grund): bool {
        $seit = (int)($st['wv']['seit'] ?? 0);
        if (($st['wv']['grund'] ?? '') !== $grund || time() - $seit >= self::NOCHMAL) return false;
        $sms = (Vorgaenge::smsListe()[$id] ?? []) ?: [[]];
        return abs($seit - (int)(end($sms)['zeit'] ?? 0)) <= 5;
    }

    /** „Karte fehlt“: Bitte schicken; das Anliegen wartet KARTE_TAGE unter „Später“ und kommt dann von selbst wieder nach oben. */
    public static function karte(\PraxisherzModul $k, string $id, int $warten, mixed $gezeigt = '', mixed $stimmt = ''): array {
        return Anlage::gesperrt('sofort', static function () use ($k, $id, $warten, $gezeigt, $stimmt): array {
            $st = self::offenes($k, $id)['stand'];
            // Wartet es schon auf die Karte, geht dieselbe Bitte nicht noch einmal hinaus (Doppelklick, zweiter PC, Seite neu geladen)
            if (($st['wv']['grund'] ?? '') === 'karte' && Wiedervorlage::spaeter($st)) throw new \InvalidArgumentException('Die Bitte um die Karte ist schon hinausgegangen.');
            $r = self::schicken($k, $id, self::KARTE, $warten, gezeigt: $gezeigt, stimmt: $stimmt);
            $wv = Vorgaenge::wvStand($k, Wiedervorlage::plus(Wiedervorlage::heute(), Wiedervorlage::KARTE_TAGE), '', 'karte');
            Vorgaenge::wiedervorlageSetzen($id, $wv);
            Vorgaenge::kommentieren($k, $id, 'Wiedervorlage ' . Wiedervorlage::wannText($wv) . ': wartet auf Karte.');
            Vorgaenge::rueckDazu($id, $r['job'], ['wv' => $st['wv'], 'versuch' => $st['versuch'], 'seit' => $wv['seit']]);
            return $r + ['wann' => Wiedervorlage::wannText($wv)];
        });
    }

    /** „SMS: Wir haben versucht, Sie zu erreichen“: Text schicken, Versuch zählen, am nächsten Praxistag wieder oben. */
    public static function nichtErreicht(\PraxisherzModul $k, string $id, int $warten, mixed $gezeigt = '', mixed $stimmt = ''): array {
        return Anlage::gesperrt('sofort', static function () use ($k, $id, $warten, $gezeigt, $stimmt): array {
            if (self::eben($id, self::offenes($k, $id)['stand'], 'nicht')) throw new \InvalidArgumentException('Diese Nachricht ist schon hinausgegangen.');
            $r = self::schicken($k, $id, self::NICHT, $warten, [], true, $gezeigt, $stimmt);
            $meldung = Vorgaenge::nichtErreicht($k, $id, 'morgen', 0, $davor);
            Vorgaenge::rueckDazu($id, $r['job'], (array)$davor);
            return $r + ['meldung' => $meldung];
        });
    }

    /** Tag und Uhrzeit als Text für die Nachricht: „Dienstag, 12. Januar 2027, 10:30 Uhr“ (gleich in app.js). */
    public static function terminText(string $tag, string $uhr): string {
        $t = new \DateTimeImmutable($tag);
        return ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'][(int)$t->format('w')] . ', ' . $t->format('j') . '. '
            . ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][(int)$t->format('n') - 1] . ' ' . $t->format('Y') . ', ' . $uhr . ' Uhr';
    }

    /** Tag und Uhrzeit prüfen; wirft bei Unsinn. @return array{0:string,1:string} */
    public static function terminLesen(string $tag, string $uhr): array {
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', trim($tag), $m)) $tag = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $tag, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) throw new \InvalidArgumentException('Bitte den Tag des Termins wählen.');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $uhr)) throw new \InvalidArgumentException('Bitte die Uhrzeit des Termins eintragen, z. B. 10:30.');
        if ($tag . ' ' . $uhr <= Wiedervorlage::heute() . ' ' . Wiedervorlage::uhrJetzt()) throw new \InvalidArgumentException('Dieser Termin liegt in der Vergangenheit.');
        if ($tag > Wiedervorlage::plus(Wiedervorlage::heute(), 400)) throw new \InvalidArgumentException('Der Termin liegt mehr als ein Jahr voraus. Bitte den Tag prüfen.');
        return [$tag, $uhr];
    }

    /** „Termin mitteilen“: Nachricht mit Tag und Uhrzeit (nie mit Grund), Anliegen erledigt. Ohne Sprechzeit nur mit $trotzdem. */
    public static function termin(\PraxisherzModul $k, string $id, string $tag, string $uhr, bool $trotzdem, int $warten, mixed $gezeigt = '', mixed $stimmt = ''): array {
        [$tag, $uhr] = self::terminLesen($tag, $uhr);
        $w = Wiedervorlage::keineSprechzeit($tag, $uhr, Wiedervorlage::paket($k));
        if ($w !== '' && !$trotzdem) throw new \InvalidArgumentException($w . ' Es wurde nichts verschickt. Stimmt der Termin, bitte „Trotzdem mitteilen“ anhaken.');
        return Anlage::gesperrt('sofort', static function () use ($k, $id, $tag, $uhr, $warten, $gezeigt, $stimmt): array {
            $r = self::schicken($k, $id, self::TERMIN, $warten, ['termin' => self::terminText($tag, $uhr)], gezeigt: $gezeigt, stimmt: $stimmt);
            Vorgaenge::erledigen($k, $id, $r['job']);
            return $r;
        });
    }
}
