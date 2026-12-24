<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Verzeichnis der Basis (Praxis → Verzeichnis, Verbindung „patienten“): Was der Patient im Fragebogen zu Rechnungen, Dokumenten,
 * Passwort, E-Mail-Adresse, Handynummer und Einwilligung in den Versand per E-Mail angibt, geht als Meldung an die Basis
 * (PraxisherzPatienten::melden). Eine Einwilligung aus dem Fragebogen gilt dort als schriftlich (ohne Rückfrage), deshalb nur mit
 * beantworteter Unterschrift und passendem Geburtsdatum (bzw. nach der Freigabe durch die Praxis).
 *
 * Dazu schickt der Abgleich jede Minute die Fragebögen „Versand und Einwilligung“, die jemand angefordert hat (Knopf in Praxis → Verzeichnis
 * oder in Dokumente): zuerst per E-Mail, sonst per SMS (Wahl des Nutzers 17.12.2026), und meldet das Ergebnis zurück.
 */
final class Zentral {
    /** Schlüssel des mitgelieferten Musters „Versand und Einwilligung“ (muster/einwilligung.json). */
    public const MUSTER = 'einwilligung';
    /** So viele Anforderungen schickt ein Abgleich höchstens. */
    public const JE_LAUF = 10;

    /**
     * Angaben des Patienten für das Verzeichnis, leer ohne passende Fragen. Schlüssel wie in der Meldung: rechnung (post|postdup|mail),
     * passwort (sms|geb), dokumente (mail|nein), einwilligung, einwilligung_sms, einwilligung_erinnerung (ja|nein), einwilligung_abrechnung (ja nur mit der Unterschrift dazu | nein; Abrechnung), email, handy, versicherung (privat|gesetzlich,
     * Feld des Bogens), geprueft (true bei jedem Aufnahmebogen und wenn der Patient nach Telefonnummer und E-Mail-Adresse gefragt wurde – wegen einer Bedingung ausgeblendete Fragen zählen nicht).
     */
    public static function wahl(array $e, array $inhalt): array {
        $antworten = is_array($inhalt['antworten'] ?? null) ? $inhalt['antworten'] : [];
        $bausteine = is_array($e['bogen']['bausteine'] ?? null) ? $e['bogen']['bausteine'] : [];
        $m = [];
        $rv = Rechnungsversand::wahl($e, $inhalt);
        if ($rv !== null) {
            $m['rechnung'] = $rv['weg'] === 'mail' ? 'mail' : ($rv['duplikat'] ? 'postdup' : 'post');
            if (($rv['passwort'] ?? '') !== '') $m['passwort'] = $rv['passwort'] === 'sms' ? 'sms' : 'geb';
        }
        $unterschrieben = false;
        foreach (Bekannt::reihenfolge($bausteine, $inhalt) as $b) {
            $w = $antworten[$b['id'] ?? ''] ?? null;
            if (($b['typ'] ?? '') === 'unterschrift' && is_string($w) && $w !== '' && !Abrechnung::nurDafuer($bausteine, $b)) $unterschrieben = true;      // die Unterschrift nur zur Verrechnungsstelle belegt nichts anderes
            if (($b['typ'] ?? '') !== 'auswahl' || !is_int($w) || Bekannt::zaehltNicht($inhalt, (string)$b['id'])) continue;       // nur bestätigt und inzwischen anders: das Verzeichnis geht vor
            $d = (string)($b['dokversand'][$w] ?? '');
            if (isset(Boegen::DOKVERSAND[$d]) && !isset($m['dokumente'])) $m['dokumente'] = $d;
            foreach (array_keys(Boegen::EINW_FELDER) as $feld) {
                $x = (string)($b[$feld][$w] ?? '');
                if (isset(Boegen::EINWILLIGUNG[$x]) && !isset($m[$feld])) $m[$feld] = $x;
            }
        }
        // Ohne Unterschrift ist ein „Ja“ keine schriftliche Einwilligung: dann nur die Wünsche melden.
        foreach (array_keys(Boegen::EINW_FELDER) as $feld) if (($m[$feld] ?? '') === 'ja' && !$unterschrieben) unset($m[$feld]);
        if (($x = Abrechnung::ausBogen(['bausteine' => $bausteine], $inhalt)) !== '') $m[Abrechnung::FELD] = $x;
        // Kontakt: zuerst die Angaben zur Versandfrage (Rechnungsversand::wahl), sonst die erste E-Mail-Adresse bzw. Handynummer des Bogens;
        // die Nummer des Notfallkontakts zählt nie.
        $fragt = [];
        $mail = $rv['email'] ?? ''; $handy = $rv['handy'] ?? '';
        foreach ($bausteine as $b) {
            if (Boegen::fremderKontakt($b)) continue;
            if (Boegen::sichtbar($b, $antworten)) $fragt[$b['typ'] ?? ''] = true;
            $w = $antworten[$b['id'] ?? ''] ?? null;
            if (!is_string($w) || $w === '') continue;
            if (($b['typ'] ?? '') === 'email' && $mail === '') $mail = $w;
            if (($b['typ'] ?? '') === 'telefon' && $handy === '' && Rechnungsversand::mobil($w)) $handy = $w;
        }
        // Neue Patienten am festen Link geben Handynummer und E-Mail bei den Angaben zur Person an
        if (($inhalt['stamm']['neu'] ?? false) === true) {
            $fragt += ['email' => true, 'telefon' => true];
            if ($mail === '') $mail = (string)($inhalt['stamm']['email'] ?? '');
            if ($handy === '' && Rechnungsversand::mobil((string)($inhalt['stamm']['handy'] ?? ''))) $handy = (string)$inhalt['stamm']['handy'];
        }
        if (isset($fragt['email'], $fragt['telefon']) || self::istAufnahme($e)) $m['geprueft'] = true;
        if (($v = Wege::versicherung($e['bogen'] ?? [], $antworten)) !== '') $m['versicherung'] = $v;      // Wahl beim Schicken oder Antwort des Patienten
        if ($mail !== '') $m['email'] = $mail;
        if ($handy !== '') $m['handy'] = $handy;
        return FesteLinks::filtern($e, $m);      // fester Link: nichts Unbestätigtes
    }

    /**
     * Aufnahmebogen? Er gilt immer als „Daten geprüft“ am Tag des Ausfüllens (Wunsch des Nutzers 23.12.2026), auch wenn eine ältere oder eigene
     * Fassung nicht nach Handynummer und E-Mail fragt. Erkannt am Titel; damit zählen auch umbenannte Kopien wie „Erstaufnahme“.
     */
    public static function istAufnahme(array $e): bool {
        return ($e['vertretung'] ?? '') === '' && preg_match('/aufnahme|anamnesebogen/iu', (string)($e['titel'] ?? '')) === 1;
    }

    /** Einmal nach dem Update: schon ausgefüllte Aufnahmebögen als „Daten geprüft“ melden – nur das, mit dem Tag des Ausfüllens. @return int Meldungen */
    public static function geprueftNachtragen(): int {
        if (Speicher::wert('geprueft_nachtrag', '') === '1' || !class_exists('PraxisherzPatienten') || \PraxisherzPatienten::verzeichnis() === null) return 0;
        $n = 0;
        foreach (Speicher::pdo()->query("SELECT * FROM einladungen WHERE status IN ('ausgefuellt', 'abgelegt') AND geb_ok = 1 AND vertretung = '' AND ausgefuellt > 0")->fetchAll() as $e) {
            if (!self::istAufnahme($e) || !($p = self::patient($e)) || !($m = FesteLinks::filtern($e, ['geprueft' => true]))) continue;
            try { $ok = \PraxisherzPatienten::melden(['patient' => $p, 'zeit' => (int)$e['ausgefuellt'], 'wer' => 'Patient (Fragebogen)'] + $m); } catch (\Throwable) { $ok = false; }
            if (!$ok) return $n;       // Meldeordner nicht erreichbar: beim nächsten Abgleich von vorn, doppelte Meldungen ändern nichts
            $n++;
        }
        Speicher::setzen('geprueft_nachtrag', '1');
        return $n;
    }

    /** Patient der Einladung für die Meldung (Name „Vorname Nachname“: das letzte Wort gilt als Nachname). */
    public static function patient(array $e, array $inhalt = []): ?array {
        $teile = preg_split('/\s+/u', trim((string)($e['name'] ?? ''))) ?: [];
        $nach = (string)array_pop($teile);
        $geb = (string)($e['geburtsdatum'] ?? '') !== '' ? (string)$e['geburtsdatum'] : (string)($inhalt['geburtsdatum'] ?? '');
        if ($nach === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb)) return null;
        $s = $inhalt['stamm'] ?? null;      // am festen Link stehen Vor- und Nachname getrennt
        if (is_array($s) && $s['vorname'] . ' ' . $s['nachname'] === (string)$e['name']) { $nach = $s['nachname']; $teile = [$s['vorname']]; }
        return ['nummer' => (string)($e['nummer'] ?? ''), 'vorname' => implode(' ', $teile), 'nachname' => $nach, 'geburtsdatum' => $geb];
    }

    /**
     * Handynummer, E-Mail und Geschlecht aus dem Verzeichnis der Basis, zum Vorbelegen beim Schicken (Wunsch des Nutzers 19.12.2026).
     * Gesucht wird über die Patientennummer, sonst über Name und Geburtsdatum (nur ein eindeutiger Treffer). Ohne eigenes Handyfeld
     * gilt die erste Handynummer unter den Telefonnummern. Leer, wenn es nichts gibt oder das Verzeichnis fehlt.
     * versicherung = privat | gesetzlich | '' (die passenden Aufnahmebögen werden hervorgehoben), geschlecht = w | m | d | ''.
     * @return array{telefon: string, email: string, versicherung: string, geschlecht: string}
     */
    public static function kontakt(string $nummer, string $name, string $geburtsdatum): array {
        $leer = ['telefon' => '', 'email' => '', 'versicherung' => '', 'geschlecht' => ''];
        $nummer = ltrim(trim($nummer), '0');
        if (!class_exists('PraxisherzPatienten') || ($nummer !== '' && !preg_match('/^[0-9]{1,12}$/D', $nummer))) return $leer;
        try { $z = \PraxisherzPatienten::finden($nummer, '', trim(mb_substr($name, 0, 160)), $geburtsdatum); } catch (\Throwable) { return $leer; }
        if ($z === null) return $leer;
        $handy = Einladungen::handy((string)($z['handy'] ?? ''));
        if ($handy === '') foreach ((array)($z['telefone'] ?? []) as $t) { if (($handy = Einladungen::handy((string)$t)) !== '') break; }
        $mail = trim((string)($z['email'] ?? ''));
        return ['telefon' => $handy, 'email' => filter_var($mail, FILTER_VALIDATE_EMAIL) !== false ? $mail : '',
            'versicherung' => ['privat' => 'privat', 'gesetzlich' => 'gesetzlich', 'hzv' => 'gesetzlich'][$z['versicherung'] ?? ''] ?? '', 'geschlecht' => self::geschlecht($nummer, $name, $geburtsdatum)];
    }

    /**
     * Welche dieser Angaben gehört nicht (nur) dem Patienten, sondern einem Heim oder einer Auskunftsperson (PraxisherzPatienten::fremd der Basis)? $p = nummer, name,
     * geburtsdatum. Je Feld telefon | email eine Zeile, leer = wie immer. @return array{eintrag:?array, fremd:array<string,array>}
     */
    public static function fremde(array $p, string $telefon, string $email): array {
        $leer = ['eintrag' => null, 'fremd' => []];
        if (!class_exists('PraxisherzPatienten') || !method_exists('PraxisherzPatienten', 'fremd')) return $leer;
        $nummer = ltrim(trim((string)($p['nummer'] ?? '')), '0');
        try { $z = \PraxisherzPatienten::finden(preg_match('/^[0-9]{1,12}$/D', $nummer) ? $nummer : '', '', trim(mb_substr((string)($p['name'] ?? ''), 0, 160)), (string)($p['geburtsdatum'] ?? '')); } catch (\Throwable) { $z = null; }
        foreach (['telefon' => trim($telefon), 'email' => trim($email)] as $feld => $wert) if ($wert !== '' && ($f = \PraxisherzPatienten::fremd($z, $wert))) $leer['fremd'][$feld] = $f[0];
        return ['eintrag' => $z] + $leer;
    }

    /**
     * Steht jede angegebene Nummer und Adresse beim Patienten? Nur dann darf ein Bogen zeigen, was die Praxis schon weiß. Ohne Angabe gilt er als persönlich übergeben.
     * $eigene = Kontakt aus dem Aufruf in T2med (dort hinterlegt). Eine Nummer eines Heims oder von jemandem mit widerrufener Auskunft zählt nie als die des Patienten.
     * true = ja, false = nein oder das Verzeichnis ist gerade nicht lesbar, null = der Patient steht nicht im Verzeichnis (nichts zu verraten und nichts zu vergleichen).
     */
    public static function hinterlegt(string $nummer, string $name, string $geburtsdatum, string $telefon, string $email, array $eigene = []): ?bool {
        [$telefon, $email] = [trim($telefon), trim($email)];
        if ($telefon === '' && $email === '') return true;
        $p = self::patient(['name' => $name, 'geburtsdatum' => $geburtsdatum, 'nummer' => ltrim(trim($nummer), '0')]);
        $v = $p !== null && class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::verzeichnis() : null;
        if (!$v) return null;
        try {
            if (method_exists($v, 'bereit') && !$v::bereit()) return false;
            $e = $v::finden($p['nummer'], $p['vorname'], $p['nachname'], $p['geburtsdatum']);
            if (!$e) return null;
            $vw = (string)($v::einstellungen()['ortsvorwahl'] ?? '');
            foreach ([[$telefon, [$e['handy'] ?? '', ...array_values((array)($e['telefone'] ?? [])), $eigene['telefon'] ?? ''], static fn(string $n): string => (string)$v::schluessel($n, $vw)],
                [$email, [$e['email'] ?? '', $eigene['email'] ?? ''], static fn(string $n): string => mb_strtolower(trim($n))]] as [$wert, $da, $form]) {
                if ($wert === '') continue;
                $soll = $form($wert);
                if ($soll === '' || !in_array($soll, array_map(static fn($n): string => $form((string)$n), $da), true)) return false;
                foreach (\PraxisherzPatienten::fremd($e, $wert) as $f) if ($f['fest'] || $f['widerrufen']) return false;
            }
        } catch (\Throwable) { return false; }
        return true;
    }

    /** Vor dem Schicken: Steht vor dem Klick da, wem Nummer und Adresse gehören ($gezeigt = Feld „fremd“)? Sonst eine Ausnahme, es geht nichts hinaus. $wege: sms | email. */
    public static function fremdPruefen(array $p, array $wege, string $telefon, string $email, mixed $gezeigt): void {
        $f = self::fremde($p, in_array('sms', $wege, true) ? $telefon : '', in_array('email', $wege, true) ? $email : '')['fremd'];
        if ($f && ($grund = \PraxisherzPatienten::fremdPruefen(array_values($f), $gezeigt)) !== '') throw new \InvalidArgumentException($grund);
    }

    /** Geschlecht laut Verzeichnis (w | m | d), nur wenn der Patient sicher derselbe ist; '' = nicht bekannt oder ältere Basis. */
    public static function geschlecht(string $nummer, string $name, string $geburtsdatum): string {
        if (!class_exists('PraxisherzPatienten') || !method_exists('PraxisherzPatienten', 'geschlecht')) return '';
        return Boegen::geschlecht(\PraxisherzPatienten::geschlecht(['nummer' => $nummer, 'nachname' => $name, 'geburtsdatum' => $geburtsdatum]));
    }

    /**
     * Angaben ins Verzeichnis melden (nach dem Ausfüllen mit richtigem Geburtsdatum bzw. nach der Freigabe; gleiche Stellen wie
     * Rechnungsversand::melden). false: nichts zu melden oder das Modul hat die Verbindung „patienten“ (noch) nicht.
     */
    public static function melden(array $e, array $inhalt): bool {
        if (!class_exists('PraxisherzPatienten')) return false;
        $m = self::wahl($e, $inhalt);
        $p = self::patient($e, $inhalt);
        if (!$m || !$p) return false;
        $nur = is_array($inhalt['bestaetigt'] ?? null) ? array_flip($inhalt['bestaetigt']) : [];
        if ($nur) {
            // Nur Bestätigtes ändert nie etwas: Wünsche stehen schon so im Verzeichnis, eine Einwilligung (mit Unterschrift wird sie schriftlich) gilt nur, solange dort noch „ja“ steht.
            $bewusst = self::wahl($e, ['antworten' => array_diff_key($inhalt['antworten'], $nur)] + $inhalt);
            $m = array_diff_key($m, array_diff_key(['rechnung' => 1, 'passwort' => 1, 'dokumente' => 1], $bewusst));
            if ($einw = array_keys(array_diff_key(array_intersect_key($m, Boegen::EINW_FELDER), $bewusst))) $m['bestaetigt'] = $einw;
            if (!$m) return true;
        }
        if ((int)($e['ausgefuellt'] ?? 0) > 0) $m['zeit'] = (int)$e['ausgefuellt'];      // ein späterer Widerruf geht vor, auch wenn die Meldung erst danach ankommt
        try { return \PraxisherzPatienten::melden(['patient' => $p, 'anlegen' => true, 'wer' => 'Patient (Fragebogen)'] + $m); }
        catch (\Throwable) { return false; }
    }

    /**
     * Melden und bei einem Fehlschlag (Meldeordner nicht beschreibbar, Basis nicht erreichbar) an der Einladung merken; der Abgleich holt es
     * nach (nachholen). Früher ging eine solche Meldung still verloren: Der Hintergrunddienst durfte nicht in den Meldeordner schreiben.
     */
    public static function meldenMerken(array $e, array $inhalt): bool {
        // Gleiche Stellen, gleiche Voraussetzung (Patient geprüft): Datenschutz-Unterschrift merken; ein Fehlschlag wird im Abgleich nachgeholt.
        try { Datenschutz::merken(['geb_ok' => 1] + $e, $inhalt); } catch (\Throwable) { /* Datenschutz::nachtragen */ }
        if (!empty($inhalt['ungeprueft'])) { self::offen((string)$e['id'], true); return false; }      // erst vergleichen, dann alles zusammen melden (nachholen)
        if (self::melden($e, $inhalt)) { self::offen((string)$e['id'], false); return true; }
        if (class_exists('PraxisherzPatienten') && self::wahl($e, $inhalt) && self::patient($e, $inhalt)) self::offen((string)$e['id'], true);
        return false;
    }

    private static function offen(string $id, bool $an): void {
        Speicher::pdo()->prepare('UPDATE einladungen SET zentral_offen = ? WHERE id = ?')->execute([$an ? 1 : 0, $id]);
    }

    /** Liegengebliebene Meldungen nachholen (im Abgleich). @return int nachgemeldete Fragebögen */
    public static function nachholen(\PraxisherzModul $k, int $max = 20): int {
        if (!class_exists('PraxisherzPatienten')) return 0;
        $s = Speicher::pdo()->prepare('SELECT id FROM einladungen WHERE zentral_offen = 1 ORDER BY ausgefuellt LIMIT ?');
        $s->execute([$max]);
        $n = 0;
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $e = Einladungen::eins((string)$id);
            if ($e === null || (int)$e['geb_ok'] !== 1) { self::offen((string)$id, false); continue; }
            try { $in = Einladungen::antworten($k, $e); } catch (\Throwable) { self::offen((string)$id, false); continue; }
            $vorher = $in;
            $in = Bekannt::auffrischen($k, $e, $in);
            if (!empty($in['ungeprueft'])) continue;      // Verzeichnis weiter nicht lesbar
            if (!empty($vorher['ungeprueft']) && Rechnungsversand::wahl($e, $vorher) === null) Rechnungsversand::melden($e, $in);
            if (!self::wahl($e, $in) || !self::patient($e, $in)) { self::offen((string)$id, false); continue; }
            if (!self::melden($e, $in)) break;          // Meldeordner weiter nicht erreichbar: beim nächsten Abgleich erneut
            self::offen((string)$id, false);
            $n++;
        }
        return $n;
    }

    /** Bogen für „Versand und Einwilligung“: Einstellung, sonst das eingeschaltete Muster, sonst der erste eingeschaltete Bogen dieser Art (z. B. selbst importiert). */
    public static function bogenId(): int {
        $id = (int)Speicher::wert('einw_bogen', '0');
        if ($id > 0 && Boegen::eins($id)) return $id;
        $muster = $anderer = $aus = 0;
        foreach (Boegen::alle() as $b) {
            if ($b['muster'] === self::MUSTER) { if ($b['aktiv']) $muster = $muster ?: $b['id']; else $aus = $aus ?: $b['id']; }
            elseif ($b['aktiv'] && self::istEinwilligung($b['daten'])) $anderer = $anderer ?: $b['id'];
        }
        return $muster ?: ($anderer ?: $aus);
    }

    public static function bogenSetzen(int $id): void {
        if ($id !== 0 && !Boegen::eins($id)) throw new \InvalidArgumentException('Diesen Fragebogen gibt es nicht.');
        Speicher::setzen('einw_bogen', (string)$id);
    }

    /**
     * Angeforderte Fragebögen zur Einwilligung schicken (aus dem Abgleich, jede Minute). Jede Anforderung (Patient + Zeit) genau einmal;
     * das Ergebnis geht als Meldung an die Basis, die die Anforderung dann löscht. @return int Zahl der verschickten Fragebögen
     */
    public static function auftraege(\PraxisherzModul $k, string $praxis, ?int $jetzt = null): int {
        $v = class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::verzeichnis() : null;
        if (!$v || !method_exists($v, 'anfragen')) return 0;
        $jetzt ??= time();
        $erledigt = json_decode(Speicher::wert('einw_erledigt', '{}'), true);
        $erledigt = is_array($erledigt) ? array_filter($erledigt, 'is_int') : [];
        $n = 0;
        foreach ($v::anfragen(self::JE_LAUF) as $p) {
            $schluessel = $p['rid'] . ':' . $p['anfrage'];
            if (isset($erledigt[$schluessel])) continue;           // schon geschickt, die Basis hat die Rückmeldung noch nicht übernommen
            $erledigt[$schluessel] = $jetzt;
            $patient = ['nummer' => (string)$p['nummer'], 'vorname' => (string)$p['vorname'], 'nachname' => (string)$p['nachname'], 'geburtsdatum' => (string)$p['geburt']];
            $mail = (string)$p['email'];
            $handy = $v::handyVon($p);
            $grund = '';
            if ((string)$p['nachname'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$p['geburt'])) $grund = 'daten';
            elseif ($mail === '' && $handy === '') $grund = 'adresse';
            elseif (method_exists($v, 'eigenerKontakt')) {      // nie an ein Heim oder jemanden, dem der Patient die Auskunft entzogen hat; ein eigener anderer Weg geht vor
                ['email' => $mail, 'handy' => $handy] = $v::eigenerKontakt($p);
                if ($mail === '' && $handy === '') $grund = 'fremd';
            }
            if ($grund === '' && ($bogen = self::bogenId()) === 0) $grund = 'bogen';
            if ($grund === '') {
                try {
                    $neu = Einladungen::anlegen($k, $bogen, ['name' => trim($p['vorname'] . ' ' . $p['nachname']), 'geburtsdatum' => (string)$p['geburt'], 'telefon' => $handy,
                        'email' => $mail, 'nummer' => (string)$p['nummer'], 'geschlecht' => (string)($p['geschlecht'] ?? '')], false, 'Verzeichnis', $jetzt);
                    Einladungen::verschicken($k, (array)Einladungen::eins($neu['id']), [$mail !== '' ? 'email' : 'sms'], $neu['code'], $praxis);
                    $n++;
                } catch (\Throwable) {
                    $grund = 'versand';
                }
            }
            try {
                \PraxisherzPatienten::melden(['patient' => $patient, 'wer' => 'Modul Fragebogen']
                    + ($grund === '' ? ['einwilligung' => 'geschickt', 'anfrage' => 'erledigt'] : ['anfrage' => 'fehler', 'anfrage_grund' => $grund]));
            } catch (\Throwable) {}
        }
        arsort($erledigt);
        Speicher::setzen('einw_erledigt', (string)json_encode(array_slice($erledigt, 0, 500, true)));
        return $n;
    }

    /** Ist das der Bogen zur Einwilligung (für den Text der E-Mail bzw. SMS)? Er fragt nur nach Versand, Einwilligung (auch zur Verrechnungsstelle) und Kontakt – Aufnahmebögen mit denselben Fragen nicht. */
    public static function istEinwilligung(array $bogen): bool {
        $einw = false;
        foreach (is_array($bogen['bausteine'] ?? null) ? $bogen['bausteine'] : [] as $b) {
            if (in_array($b['typ'] ?? '', ['info', 'email', 'telefon', 'unterschrift'], true)) continue;
            if (Abrechnung::zaehlt($b)) continue;
            if (!array_intersect_key($b, Boegen::EINW_FELDER + ['versand' => 1, 'dokversand' => 1])) return false;
            $einw = $einw || is_array($b['einwilligung'] ?? null);
        }
        return $einw;
    }
}
