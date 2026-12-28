<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Texte zum Anklicken an einem Anliegen und auf der Seite „SMS an Patienten“. Sie stehen zentral in der Basis (Praxis → Texte und Signatur) und kommen über
 * die Verbindung „texte“; hier werden nur die passenden ausgesucht und die Platzhalter eingesetzt. Dazu das Kürzel für Akteneinträge in T2med.
 * Bis die Basis die früheren Texte dieses Moduls übernommen hat (Auskunft, Schlüssel „texte“), gilt die alte Ablage; danach legt aufraeumen() sie
 * beiseite (AUFHEBEN Tage): Springt die Basis auf einen Stand vor der Übernahme zurück, werden die Texte von selbst noch einmal angeboten.
 */
final class Antworttexte {
    public const MAX_TEXT = 320;
    private const AUFHEBEN = 90;

    private static function datei(): string { return Anlage::$data . '/antworttexte.json'; }
    private static function dateiSignatur(): string { return Anlage::$data . '/mail-signatur.json'; }

    private static function dateiAlt(): string { return Anlage::$data . '/texte-uebernommen.json'; }

    /** Alte Ablage: texte (null = nie geändert) und signatur; nach der Übernahme aus der beiseitegelegten Datei. */
    private static function ablage(): array {
        $texte = self::lesen(self::datei())['texte'] ?? null;
        $s = self::lesen(self::dateiSignatur())['text'] ?? null;
        $b = self::lesen(self::dateiAlt());
        return ['texte' => is_array($texte) ? $texte : ($b['texte'] ?? null), 'signatur' => is_string($s) ? $s : (is_string($b['signatur'] ?? null) ? $b['signatur'] : '')];
    }

    private static function lesen(string $datei): array {
        $d = is_file($datei) ? json_decode((string)@file_get_contents($datei), true) : null;
        return is_array($d) ? $d : [];
    }

    public static function kuerzel(): string {
        $w = self::lesen(self::datei())['kuerzel'] ?? null;
        return is_string($w) && preg_match('/^[A-Za-z0-9]{1,8}$/D', $w) ? $w : 'TEL';
    }

    public static function kuerzelSpeichern(string $kuerzel): void {
        $kuerzel = trim($kuerzel);
        if (!preg_match('/^[A-Za-z0-9]{1,8}$/D', $kuerzel)) throw new \InvalidArgumentException('Kürzel für Akteneinträge: 1 bis 8 Buchstaben oder Ziffern, z. B. TEL.');
        self::schreiben(['kuerzel' => $kuerzel] + self::lesen(self::datei()));
    }

    private static function schreiben(array $d, string $datei = ''): void {
        $datei = $datei !== '' ? $datei : self::datei();
        $inhalt = (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $tmp = $datei . '.neu';
        if (file_put_contents($tmp, $inhalt) !== strlen($inhalt)) throw new \RuntimeException('Die Einstellung ließ sich nicht speichern.');
        chmod($tmp, 0600);
        rename($tmp, $datei);
    }

    /** Frühere Texte dieses Moduls in der Form der Basis; null = nie geändert (die mitgelieferten gelten) oder schon übernommen. */
    private static function alt(): ?array {
        $texte = tf_modul()->texteUebernommen() ? null : self::ablage()['texte'];
        if (!is_array($texte)) return null;
        $out = [];
        foreach ($texte as $t) {
            if (!is_array($t)) continue;
            // Rezept, Überweisung, Termin und Rückruf erschienen nur an der SMS, „E-Mail“ nur an der Antwort auf eine E-Mail, die übrigen an beiden
            $wege = match ($t['art'] ?? '') { 'email' => ['mail'], 'alle', 'sonstiges' => ['sms', 'mail'], default => ['sms'] };
            $out[] = $t + ['wege' => $wege, 'orte' => in_array('sms', $wege, true) ? ['telefon', 'karte'] : ['telefon']];
        }
        return $out;
    }

    /** Für die einmalige Übernahme in die Basis (Auskunft); null = schon übernommen. @return ?array{liste:?array,signatur:string} */
    public static function uebergabe(): ?array {
        if (tf_modul()->texteUebernommen()) return null;
        return ['liste' => self::alt(), 'signatur' => trim(self::ablage()['signatur'])];
    }

    /** Alte Ablage beiseitelegen, sobald die Basis sie übernommen hat, und nach AUFHEBEN Tagen löschen (Haken anrufliste, jede Minute). */
    public static function aufraeumen(): void {
        $d = self::lesen(self::datei());
        if (!isset($d['texte']) && !is_file(self::dateiSignatur())) {
            if (is_file(self::dateiAlt()) && filemtime(self::dateiAlt()) < time() - self::AUFHEBEN * 86400) unlink(self::dateiAlt());
            return;
        }
        if (!tf_modul()->texteUebernommen()) return;
        self::schreiben(self::ablage(), self::dateiAlt());
        if (isset($d['texte'])) { unset($d['texte']); self::schreiben($d); }
        if (is_file(self::dateiSignatur())) unlink(self::dateiSignatur());
    }

    /** Alle Texte für einen Weg (sms|mail) in der Reihenfolge der Praxis. @return list<array{id:string,titel:string,text:string,art:string}> */
    public static function alle(string $weg): array {
        $alt = self::alt();
        return $alt === null ? tf_modul()->texte($weg) : array_values(array_filter($alt, static fn($t) => in_array($weg, $t['wege'], true)));
    }

    /** Wie alle(), aber ohne Texte mit {{termin}}: die füllt nur „Termin mitteilen“ am Anliegen (Sofort). */
    public static function liste(string $weg): array { return array_values(array_filter(self::alle($weg), static fn($t) => !preg_match('/\{\{\s*termin\s*\}\}/', (string)$t['text']))); }

    /** Bittet der Text um einen Rückruf (oder darum, die Karte zu bringen), ist das Anliegen damit noch nicht erledigt. */
    public static function laesstOffen(string $text): bool {
        return preg_match('/\b(rufen Sie|zurückrufen|zurückzurufen|Rückruf|melden Sie sich|anzurufen)\b/iu', $text) === 1 || (self::bittetUmKarte($text) && !preg_match('/\bbereit\b|\bfertig\b|abhol|abzuholen/iu', $text));
    }

    /** „Bitte bringen Sie zuerst Ihre Karte vorbei“, „Ihre Karte muss eingelesen werden“. */
    public static function bittetUmKarte(string $text): bool {
        $karte = preg_match('/e-rezept|\bauf (ihrer|der|die|ihre) \S*karte/iu', $text);
        $abhol = !$karte && preg_match('/abhol|abzuholen/iu', $text) && !preg_match('/apotheke/iu', $text);
        return !$abhol && preg_match('/\bbringen Sie|\beinles|\beinzulesen|\bvorlegen\b|\bbrauchen wir (zuerst |noch )?ihre \S*karte/iu', $text) === 1;
    }

    /** Signatur unter jeder E-Mail an Patienten (Praxis → Texte und Signatur). */
    public static function signatur(): string {
        $alt = self::uebergabe()['signatur'] ?? '';
        return $alt !== '' ? $alt : tf_modul()->signatur();
    }

    /** Art eines Anliegens (Typ von Kienzlefon bzw. der Homepage). */
    public static function art(string $typ): string {
        return match (true) {
            $typ === 'rezeptbestellung' => 'rezept',
            $typ === 'ueb_req' => 'ueberweisung',
            $typ === 'termin' => 'termin',
            str_starts_with($typ, 'rueckruf') => 'rueckruf',
            $typ === 'email' => 'email',
            default => 'sonstiges',
        };
    }

    /**
     * Alle Arten eines Anliegens, die wichtigste zuerst: die feste Art, sonst was erkannt ist (Ansicht::erkannteArten – danach heißt auch der Knopf „SMS: Rezept ist
     * fertig“), Rezept vor Überweisung vor dem Rest. Taste 1 des Sprachmenüs legt Rezept und Überweisung als „Sonstiges“ mit einer Kategorie an, die Homepage mehrere
     * Wünsche als Liste. @return non-empty-list<string>
     */
    public static function arten(array $v): array {
        $eigen = self::art((string)($v['typ'] ?? ''));
        $erkannt = array_map(self::art(...), Ansicht::erkannteArten($v));
        $taste1 = ($v['daten']['_kienzlefon']['ivr_kategorie'] ?? '') === 'rezept_ueberweisung' ? ['rezept', 'ueberweisung'] : [];      // die Texte zu beidem bleiben wählbar
        return array_values(array_unique([...($eigen !== 'sonstiges' ? [$eigen] : []), ...array_values(array_intersect(['rezept', 'ueberweisung', 'termin', 'rueckruf'], $erkannt)), ...$taste1, $eigen]));
    }

    /**
     * Mehr als ein Wunsch (z. B. Rezept und Rückruf): Mit der SMS zu einem davon ist das Anliegen noch nicht erledigt. Im Zweifel bleibt es offen – sonst ginge der
     * zweite Wunsch unbemerkt verloren.
     */
    public static function gemischt(array $v): bool {
        $arten = array_diff(array_map(self::art(...), Ansicht::erkannteArten($v)), ['sonstiges']);
        foreach ((array)($v['daten']['anliegen_liste'] ?? []) as $a) if (is_array($a)) $arten[] = self::art((string)($a['typ'] ?? ''));
        if (count(array_unique($arten)) > 1) return true;
        if (self::art((string)($v['typ'] ?? '')) !== 'sonstiges' || !array_intersect(['rezept', 'ueberweisung'], $arten)) return false;
        // Gesprochen (Taste 1): bittet er dazu um Rückruf, oder nennt er neben der Überweisung noch etwas?
        $text = Vorgaenge::freierText($v);
        foreach (preg_split('/[.!?;\n]+/u', $text . '. ' . (string)(Akte::kiKommentar($v, 'ki')['text'] ?? '')) ?: [] as $satz) {
            if (preg_match('/rückruf|zurückruf|zurückzuruf|\bruf(en|t|e)?\b.*\b(an|zurück)\b/iu', $satz) && !preg_match('/\bkein|\bnicht\b/iu', $satz)) return true;
        }
        return self::nurUeberweisung($text) && preg_match('/\bund\b(?!\s+(auf wieder|tsch|vielen|dank|einen sch|liebe|zwar\b|zum\b|zur\b))|\b(außerdem|sowie|zusätzlich|dazu noch)\b|\b(?!19|20)\d{2,3}\b(?![.:]|\s*uhr)/iu', $text) === 1;
    }

    /** Nennt der gesprochene oder geschriebene Text nur eine Überweisung? Kommt ein Rezept oder ein Mittel vor oder fehlt der Text noch, gilt das Rezept. */
    public static function nurUeberweisung(string $text): bool {
        return self::nenntUeberweisung($text) && !preg_match('/rezept|medika|arznei|tablette|tropfen|spray|salbe|insulin|pille|packung|verordn|\d\s*(mg|µg|ml|stück)\b/iu', $text);
    }

    public static function nenntUeberweisung(string $text): bool { return preg_match('/überweis/iu', $text) === 1; }

    /** Will der Patient sein Rezept in der Praxis abholen? Auswahl im Formular der Homepage, sonst was gesagt wurde („in der Apotheke abholen“ zählt nicht). */
    public static function abholen(array $v): bool {
        $d = (array)($v['daten'] ?? []);
        foreach ([$d + ['typ' => $v['typ'] ?? ''], ...array_filter((array)($d['anliegen_liste'] ?? []), 'is_array')] as $a) {
            if (self::art((string)($a['typ'] ?? '')) === 'rezept' && is_scalar($a['abgabe'] ?? null) && trim((string)$a['abgabe']) !== '') return (bool)preg_match('/abhol/iu', (string)$a['abgabe']);
        }
        foreach (preg_split('/[.!?;\n]+/u', Vorgaenge::freierText($v)) ?: [] as $satz) {
            if (preg_match('/\babhol|\babzuholen|\bhol(e|en|t)?\b.*\bab\b|\bkomm(e|en|t)?\b.*\bholen\b|\bvorbeikomm|\bkomm(e|en|t)\b.*\bvorbei\b/iu', $satz) && !preg_match('/apotheke|\bnicht\b|\bkein/iu', $satz)) return true;
        }
        return false;
    }

    /** Rezepttexte nach dem Wunsch: Abholen ⇒ Texte zum Abholen zuerst, sonst das E-Rezept auf der Karte und die zum Abholen zuletzt. */
    private static function rezeptRang(array $t, bool $abholen): int {
        $text = $t['titel'] . ' ' . $t['text'];
        $karte = (bool)preg_match('/e-rezept|\bauf (ihrer|der|die|ihre) \S*karte/iu', $text);
        $abhol = !$karte && preg_match('/abhol|abzuholen/iu', $text) && !preg_match('/apotheke/iu', $text);
        // „Bitte bringen Sie zuerst Ihre Karte vorbei“ ist nie der Vorschlag
        if (self::bittetUmKarte($text)) return 3;
        if ($abholen) return $abhol ? 0 : 1;
        return $abhol ? 2 : ($karte ? 0 : 1);
    }

    /**
     * Texte für ein Anliegen: erst die der eigenen Art (bei mehreren: arten()), dann „Alle“; Platzhalter eingesetzt. E-Mail-Anliegen ($weg = mail): zuerst die für E-Mails,
     * dann „Sonstiges“ und „Alle“, danach alle übrigen, die als E-Mail gedacht sind. @return list<array{id:string,titel:string,art:string,text:string}>
     */
    public static function fuer(array $v, array $praxis, string $weg = 'sms', ?array $patient = null, ?array $texte = null): array {
        $texte ??= self::liste($weg);
        if (isset($v['id'])) $texte = array_values(array_filter($texte, static fn($t) => !in_array($t['id'], Sofort::EIGEN, true)));      // haben am Anliegen einen eigenen Knopf
        $rang = $weg === 'mail' ? ['email' => 0, 'sonstiges' => 1, 'alle' => 2] : array_flip(self::arten($v)) + ['alle' => 9];
        if ($weg !== 'mail') $texte = array_values(array_filter($texte, static fn($t) => isset($rang[$t['art']])));
        $abholen = $weg !== 'mail' && isset($rang['rezept']) && self::abholen($v);
        usort($texte, static fn($a, $b) => ($rang[$a['art']] ?? 3) <=> ($rang[$b['art']] ?? 3)
            ?: ($weg !== 'mail' && $a['art'] === 'rezept' && $b['art'] === 'rezept' ? self::rezeptRang($a, $abholen) <=> self::rezeptRang($b, $abholen) : 0));
        return array_map(static fn($t) => ['id' => $t['id'], 'titel' => $t['titel'], 'art' => $t['art'], 'text' => self::einsetzen($t['text'], $v, $praxis, null, $patient, $weg === 'mail' ? Vorgaenge::MAIL_MAX : self::MAX_TEXT, [], $weg)], $texte);
    }

    /** Vorschlag, wenn die Praxis keinen passenden Text hat (Vorgaenge::smsVorlage). */
    public static function ersatz(array $v, string $praxis): string {
        $art = self::arten($v)[0];
        return Vorgaenge::smsVorlage($art === 'rezept' ? (self::abholen($v) ? 'rezeptbestellung' : 'erezept') : ($art === 'ueberweisung' ? 'ueb_req' : (string)($v['typ'] ?? '')), $praxis);
    }

    /**
     * Anrede zu einem Anliegen: „Guten Tag Frau/Herr Nachname“ nur beim gewählten oder sicher zugeordneten Patienten, sonst neutral mit Vor- und Nachname. Eine E-Mail
     * redet immer den Absender an – schreibt ein Angehöriger, mit dessen Namen. Ebenso eine Homepage-Anfrage, wenn der Treffer von selbst zugeordnet ist und anders heißt.
     * Nennt ein Anrufer einen anderen Namen, bleibt es beim Namen des Patienten nur, wenn auch das Geburtsdatum passt (Sprache oft falsch verstanden), sonst „Guten Tag“. $d = Angaben des Anliegens (Einsender), $patient = Eintrag aus Verzeichnis oder T2med.
     */
    public static function anrede(array $d, ?array $patient = null): string {
        $lesbar = static fn(array $q, string $f): string => is_scalar($q[$f] ?? null) && !in_array(trim((string)$q[$f]), ['', 'unbekannt', Vorgaenge::OHNE_TEXT], true) ? trim((string)$q[$f]) : '';
        $ein = ['vorname' => $lesbar($d, 'vorname'), 'nachname' => $lesbar($d, 'nachname')];
        $name = trim(implode(' ', $ein));
        $neu = method_exists(\PraxisherzModul::class, 'anrede');      // ältere Basis: neutral
        $quelle = $d['quelle'] ?? '';
        $mail = $quelle === 'email';
        $gruende = is_array($patient['gruende'] ?? null) ? $patient['gruende'] : null;      // null = von Hand gewählt
        // Passt der genannte Name in allen Teilen (Christian ≠ Christiane)? Was fehlt, zählt nicht.
        $passt = $name === '' || ($neu && $patient !== null && \PraxisherzModul::selbst($mail ? $name : ($ein['vorname'] ?: $lesbar($patient, 'vorname')) . ' ' . ($ein['nachname'] ?: $lesbar($patient, 'nachname')), $patient));
        if ($patient === null || (!$passt && ($mail || ($quelle === 'homepage' && $gruende !== null)))) return trim('Guten Tag ' . $name);
        $p = array_merge($patient, array_filter(['vorname' => $lesbar($patient, 'vorname') ?: $ein['vorname'], 'nachname' => $lesbar($patient, 'nachname') ?: $ein['nachname']]));
        // Nur über Nummer und Nachname gefunden: Es kann auch ein anderes Familienmitglied sein. Ebenso eine E-Mail ohne Namen des Absenders.
        if ($neu && !$passt && $gruende !== null && !in_array('geburt', $gruende, true)) return 'Guten Tag';
        $sicher = !($mail && $name === '') && ($passt || $gruende === null) && ($gruende === null || in_array('geburt', $gruende, true) || $ein['vorname'] !== '');
        return $neu ? \PraxisherzModul::anrede($p, $sicher) : trim('Guten Tag ' . trim(($p['vorname'] ?? '') . ' ' . ($p['nachname'] ?? '')));
    }

    /** Platzhalter einsetzen; leere Werte fallen weg (doppelte Leerzeichen und Satzzeichen werden bereinigt). Anrede und Namen in einer SMS ($weg) regelt die Basis (Texte::werte). */
    public static function einsetzen(string $text, array $v, array $praxis, ?int $jetzt = null, ?array $patient = null, int $max = self::MAX_TEXT, array $mehr = [], string $weg = 'sms'): string {
        $d = is_array($v['daten'] ?? null) ? $v['daten'] : [];
        $anrede = self::anrede($d, $patient);
        // Zugeordneter Patient (gewählt oder sicher erkannt) gilt für den Namen: ohne Whisper steht im Anliegen sonst „(Aufnahme anhören)“ (Hinweis des Nutzers 20.12.2026)
        foreach (['vorname', 'nachname'] as $f) if (is_scalar($patient[$f] ?? null) && trim((string)$patient[$f]) !== '') $d[$f] = trim((string)$patient[$f]);
        $w = static fn(string $k): string => is_scalar($d[$k] ?? null) && !in_array(trim((string)$d[$k]), ['', 'unbekannt', Vorgaenge::OHNE_TEXT], true) ? trim((string)$d[$k]) : '';
        $telefon = self::praxisTelefon((string)($praxis['contact'] ?? ''));
        // Bei mehreren Anliegen (anliegen_liste) Medikamente und Fachrichtungen aus allen Anliegen zusammennehmen.
        $meds = [$w('medikamente')];
        $fach = [$w('fachrichtung')];
        foreach ((array)($d['anliegen_liste'] ?? []) as $a) {
            if (!is_array($a)) continue;
            $meds[] = is_scalar($a['medikamente'] ?? null) ? trim((string)$a['medikamente']) : '';
            $fach[] = is_scalar($a['fachrichtung'] ?? null) ? trim((string)$a['fachrichtung']) : '';
        }
        $med = implode(', ', array_filter(array_map('trim', preg_split('/\n+/', implode("\n", $meds)) ?: [])));
        $fachText = implode(', ', array_unique(array_filter($fach, fn($f) => $f !== '' && $f !== 'unbekannt')));
        $werte = ['anrede' => $anrede, 'vorname' => $w('vorname'), 'nachname' => $w('nachname'), 'medikamente' => $med,
            'fachrichtung' => $fachText, 'praxis' => trim((string)($praxis['name'] ?? '')) ?: 'Praxis', 'praxis_telefon' => $telefon,
            'praxis_telefon_satz' => $telefon !== '' ? ' (' . $telefon . ')' : '', 'datum' => date('d.m.Y', $jetzt ?? time())];
        return mb_substr(tf_modul()->textEinsetzen($text, $mehr + $werte, $weg), 0, $max);
    }

    /** Erste Telefonnummer aus „Kontakt“ der Praxisdaten (z. B. „Tel. 01234 56789 · info@…“). */
    public static function praxisTelefon(string $kontakt): string {
        return preg_match('/\+?\d[\d \/()-]{4,}\d/', $kontakt, $m) ? trim($m[0]) : '';
    }
}
