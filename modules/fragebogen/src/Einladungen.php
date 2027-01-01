<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Einladungen: je Einladung eine Zufallskennung und ein eigenes Schlüsselpaar (P-256). Der geheime Teil bleibt verschlüsselt hier;
 * in den Briefkasten gehen nur Kennung, Ablauf, ggf. der Prüfwert des SMS-Codes und der Fragebogen als verschlüsseltes Paket (Umschlag) –
 * nie Name oder Geburtsdatum. Der Link trägt hinter „#“ den Zufallsschlüssel dieses Pakets. Kann der Briefkasten das noch nicht, steht dort wie früher
 * der Abdruck des öffentlichen Schlüssels, damit ein veränderter Briefkasten keinen anderen unterschieben kann; solche Links gelten bis zu ihrem Ablauf.
 */
final class Einladungen {
    public const REITER = ['ausgefuellt' => 'Ausgefüllt', 'ohne' => 'Ohne Patient', 'verschickt' => 'Verschickt', 'abgelegt' => 'Abgelegt', 'abgelaufen' => 'Abgelaufen', 'archiv' => 'Archiv'];
    private const STATUS = ['ausgefuellt' => ['ausgefuellt'], 'verschickt' => ['neu', 'offen'], 'abgelegt' => ['abgelegt'], 'abgelaufen' => ['abgelaufen', 'zurueckgezogen']];
    public const FAKTOREN = ['geburtsdatum' => 'Nur Geburtsdatum', 'sms' => 'Geburtsdatum und SMS-Code', 'waehlen' => 'Bei jeder Einladung wählen'];
    private const INFO = 'praxisherz-fragebogen-v1';
    private const INFO2 = 'praxisherz-fragebogen-v2';
    /** So lange nach dem Ablauf wird eine rechtzeitig gesendete Antwort noch angenommen (der Briefkasten hebt sie 30 Tage auf). */
    private const SPAET = 31 * 86400;
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    /** Größe des Fragebogens für den Briefkasten (dort höchstens 600 000 Zeichen samt Praxis und Titel). */
    public const SAMMEL_MAX = 500000;
    /** So viele Tage gilt ein Link höchstens (der Briefkasten nimmt bis 120) */
    private const GILT_MAX = 118;
    /** Größtes angenommenes Antwortpaket in Bytes (Briefkasten::ANTWORT_MAX Zeichen Base64) und so viel Bögen höchstens je Abgleich (der Briefkasten nimmt 8 MB). */
    public const PAKET_MAX = 300000;
    public const ABGLEICH_MAX = 5000000;

    // ---- Einstellungen ---------------------------------------------------------------------------------------------------------

    /** Was mit einer Telefonnummer bzw. E-Mail-Adresse aus dem Fragebogen geschieht, die von T2med abweicht (je Angabe einstellbar). */
    public const KONTAKT_REGELN = ['frage' => 'Rückfrage beim Praxisteam', 'leer' => 'Automatisch eintragen, wenn in T2med nichts steht – sonst Rückfrage',
        'ersetzen' => 'Immer automatisch ersetzen', 'zusatz' => 'Automatisch zusätzlich eintragen (Vorhandenes bleibt)', 'nie' => 'Nie in die Patientendaten – nur als Akteneintrag'];

    /** @return array{faktor:string, link_tage:int, behalten_tage:int, abgelaufen_tage:int, ohne_tage:int, automatisch:bool, pruefung_sperre:bool, kontakt_telefon:string, kontakt_email:string, kontakt_wer:string, kontakt_wann:int} */
    public static function einstellungen(): array {
        $d = json_decode(Speicher::wert('einstellungen'), true);
        $d = is_array($d) ? $d : [];
        $zahl = static fn(string $n, int $vor, int $min, int $max): int => is_int($d[$n] ?? null) ? max($min, min($max, $d[$n])) : $vor;
        return ['faktor' => isset(self::FAKTOREN[$d['faktor'] ?? '']) ? $d['faktor'] : 'geburtsdatum', 'link_tage' => $zahl('link_tage', 14, 1, 90),
            'behalten_tage' => $zahl('behalten_tage', 30, 1, 365), 'abgelaufen_tage' => $zahl('abgelaufen_tage', 30, 1, 365), 'ohne_tage' => $zahl('ohne_tage', 90, 7, 365), 'automatisch' => ($d['automatisch'] ?? true) !== false, 'pruefung_sperre' => ($d['pruefung_sperre'] ?? false) === true,
            'kontakt_telefon' => isset(self::KONTAKT_REGELN[$d['kontakt_telefon'] ?? '']) ? $d['kontakt_telefon'] : 'frage', 'kontakt_email' => isset(self::KONTAKT_REGELN[$d['kontakt_email'] ?? '']) ? $d['kontakt_email'] : 'frage',
            // Die Regeln ändern nur Admins (public/index.php); wer sie zuletzt wann geändert hat
            'kontakt_wer' => is_string($d['kontakt_wer'] ?? null) ? $d['kontakt_wer'] : '', 'kontakt_wann' => is_int($d['kontakt_wann'] ?? null) ? $d['kontakt_wann'] : 0];
    }

    /** Teile der Einstellungen: je Formular die Felder, die es ändert. */
    private const TEILE = ['schutz' => ['faktor', 'link_tage', 'pruefung_sperre'], 'ablage' => ['automatisch'], 'kontaktdaten' => ['kontakt_telefon', 'kontakt_email'],
        'aufbewahrung' => ['behalten_tage', 'abgelaufen_tage', 'ohne_tage']];
    /** Feld => [kleinster, größter Wert, Name in der Meldung] */
    private const TAGE = ['link_tage' => [1, 90, 'Gültigkeit des Links'], 'behalten_tage' => [1, 365, 'Aufbewahrung nach der Ablage'],
        'abgelaufen_tage' => [1, 365, 'Aufbewahrung abgelaufener Einladungen'], 'ohne_tage' => [7, 365, 'Löschen ohne Zuordnung']];

    /** Speichert genau einen Teil (Schlüssel aus TEILE); alles andere bleibt, wie es ist. Ein fehlendes Häkchen des Teils heißt „aus“. */
    public static function einstellungenSpeichern(string $teil, array $p, string $wer = ''): void {
        $o = self::einstellungen();
        foreach (self::TEILE[$teil] as $n) {
            $w = is_string($p[$n] ?? null) ? trim($p[$n]) : '';
            if (isset(self::TAGE[$n])) {
                [$min, $max, $text] = self::TAGE[$n];
                if (!preg_match('/^\d{1,3}$/D', $w) || (int)$w < $min || (int)$w > $max) throw new \InvalidArgumentException($text . ': bitte ' . $min . ' bis ' . $max . ' Tage.');
                $o[$n] = (int)$w;
            } elseif (is_bool($o[$n])) {
                $o[$n] = $w === '1';
            } else {
                if (!isset(($n === 'faktor' ? self::FAKTOREN : self::KONTAKT_REGELN)[$w])) throw new \InvalidArgumentException($n === 'faktor' ? 'Bitte den zweiten Schutz wählen.' : 'Bitte wählen, was mit neuen Kontaktdaten geschieht.');
                $o[$n] = $w;
            }
        }
        if ($teil === 'kontaktdaten') { $o['kontakt_wer'] = mb_substr($wer, 0, 80); $o['kontakt_wann'] = time(); }
        Speicher::setzen('einstellungen', (string)json_encode($o, JSON_UNESCAPED_UNICODE));
    }

    /** Fehlende Handynummer bzw. E-Mail-Adresse an einer offenen Einladung nachtragen, damit der Link dorthin gehen kann. */
    public static function angabeNachtragen(string $id, string $weg, string $wert): void {
        $wert = trim($wert);
        if ($weg === 'sms') {
            if (strlen($wert) > 40 || self::handy($wert) === '') throw new \InvalidArgumentException('Bitte eine gültige Handynummer eintragen, z. B. 0170 1234567.');
        } elseif (strlen($wert) > 254 || !filter_var($wert, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Die E-Mail-Adresse ist ungültig.');
        }
        $e = self::eins($id);
        if (!$e) return;
        $fest = (array)json_decode((string)$e['fest'], true);
        if ((string)$e['geburtsdatum'] !== '' && Zentral::hinterlegt((string)$e['nummer'], (string)$e['name'], (string)$e['geburtsdatum'], $weg === 'sms' ? $wert : '', $weg === 'sms' ? '' : $wert) === false) {
            if (FesteLinks::zeigtBekanntes($e)) throw new \InvalidArgumentException('Das steht nicht beim Patienten, und dieser Fragebogen zeigt schon Gespeichertes. Bitte dafür einen neuen schicken.');
            $fest = FesteLinks::FREMDES_ZIEL + $fest;
        }
        Speicher::pdo()->prepare('UPDATE einladungen SET ' . ($weg === 'sms' ? 'telefon' : 'email') . " = ?, fest = ? WHERE id = ? AND status = 'offen'")->execute([$wert, $fest ? (string)json_encode($fest) : '', $id]);
    }

    /** War beim Schicken kein Geburtsdatum bekannt? Dann ging der Bogen ohne die Sperre hinaus, und das Team prüft nach dem Ausfüllen das angegebene. */
    public static function gebFehlte(array $e): bool { return (json_decode((string)($e['fest'] ?? ''), true)['geb_fehlt'] ?? false) === true; }

    /** Zuletzt geändertes Geburtsdatum einer verschickten Einladung (Hinweis, es auch in T2med und im Verzeichnis zu berichtigen). @return array{von:string,zeit:int}|null */
    public static function gebGeaendert(array $e): ?array {
        $g = json_decode((string)($e['fest'] ?? ''), true)['geb_neu'] ?? null;
        return is_array($g) ? ['von' => (string)($g['von'] ?? ''), 'zeit' => (int)($g['zeit'] ?? 0)] : null;
    }

    /** Auch Jahre vor 1900 ablehnen: Ein zweistellig getipptes Jahr macht das Datumsfeld zu 0070, und mit der Sperre käme der Patient dann nicht in den Bogen. */
    private static function gebGueltig(string $geb, int $jetzt): bool {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) && $geb >= '1900' && checkdate((int)substr($geb, 5, 2), (int)substr($geb, 8, 2), (int)substr($geb, 0, 4)) && $geb <= date('Y-m-d', $jetzt);
    }

    /** Lässt sich an dieser Einladung das Geburtsdatum ändern oder nachtragen? Nur an Patienten geschickte, noch nicht ausgefüllte. */
    public static function gebAenderbar(array $e): bool {
        return in_array($e['status'], ['neu', 'offen'], true) && (int)$e['ablauf'] > time() + 60 && (string)($e['vertretung'] ?? '') === '' && ((string)$e['geburtsdatum'] !== '' || self::gebFehlte($e));
    }

    /**
     * Der Patient meldet, dass sein Geburtsdatum nicht angenommen wird: anderes Datum an derselben Einladung. Der Link bleibt gleich; der Bogen geht mit dem nächsten
     * Abgleich neu verschlüsselt in den Briefkasten und öffnet sich danach nur noch mit dem neuen Datum.
     */
    public static function gebAendern(string $id, string $geb, string $wer, ?int $jetzt = null): void {
        $jetzt ??= time();
        $e = self::eins($id);
        if (!$e || !self::gebAenderbar($e)) throw new \InvalidArgumentException('Das Geburtsdatum lässt sich nur ändern, solange der Fragebogen noch nicht ausgefüllt ist und der Link gilt.');
        if (!self::gebGueltig($geb, $jetzt)) throw new \InvalidArgumentException('Bitte ein gültiges Geburtsdatum eintragen.');
        if ($geb === (string)$e['geburtsdatum']) throw new \InvalidArgumentException('Dieses Geburtsdatum steht schon an der Einladung. Bitte das eintragen, das der Patient nennt.');
        $fest = (array)json_decode((string)$e['fest'], true);
        unset($fest['geb_fehlt']);
        $fest['geb_neu'] = ['von' => $wer, 'zeit' => $jetzt];
        Speicher::pdo()->prepare("UPDATE einladungen SET geburtsdatum = ?, fest = ?, status = 'neu', geaendert = ? WHERE id = ? AND status IN ('neu', 'offen')")
            ->execute([$geb, (string)json_encode($fest, JSON_UNESCAPED_UNICODE), $jetzt, $id]);
    }

    // ---- Hilfen -------------------------------------------------------------------------------------------------------------

    public static function abdruck(string $spkiB64): string {
        return substr(rtrim(strtr(base64_encode(hash('sha256', (string)base64_decode($spkiB64, true), true)), '+/', '-_'), '='), 0, 22);
    }

    /** Was im Link hinter „#“ steht: der Schlüssel zum verschlüsselten Bogen, bei Einladungen alter Art der Abdruck des öffentlichen Schlüssels. */
    public static function anhang(\PraxisherzModul $k, array $e): string {
        return (string)($e['anhang'] ?? '') !== '' ? $k->entschluesseln((string)$e['anhang'], 'einladung') : self::abdruck((string)$e['schluessel']);
    }

    public static function link(\PraxisherzModul $k, array $e): string { return Postfach::adresse() . '/f/' . $e['id'] . '#' . self::anhang($k, $e); }

    /** Zufallsschlüssel für eine neue Einladung, verschlüsselt für die Datenbank; '' = Einladung alter Art (der Briefkasten kann es noch nicht). */
    private static function neuerAnhang(\PraxisherzModul $k): string { return Umschlag::soll() ? $k->verschluesseln(Umschlag::neu(), 'einladung') : ''; }

    /** Muss diese Einladung warten, bis der Briefkasten aktualisiert ist? Meldung oder ''. */
    private static function zurueckhalten(array $e): string { return Umschlag::sperre($e) ?: Fachbaustein::sperre($e['bogen']); }

    /** Handynummer ins Format +49… bringen; '' wenn keine gültige Nummer. */
    public static function handy(string $nr): string {
        $n = (string)preg_replace('/[\s()\/.-]/', '', $nr);
        if (str_starts_with($n, '00')) $n = '+' . substr($n, 2);
        elseif (str_starts_with($n, '0')) $n = '+49' . substr($n, 1);
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/D', $n)) return '';
        return str_starts_with($n, '+49') && !preg_match('/^\+491[567][0-9]{7,10}$/D', $n) ? '' : $n;   // deutsche Nummern nur mit Mobilvorwahl
    }

    private static function datumDe(string $iso): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $iso) ? substr($iso, 8, 2) . '.' . substr($iso, 5, 2) . '.' . substr($iso, 0, 4) : ''; }

    // ---- Anlegen ------------------------------------------------------------------------------------------------------------

    /**
     * Einladung anlegen. $patient: pid (T2med, optional), name, geburtsdatum (JJJJ-MM-TT), telefon, email; wege = je Bogen (Kennung) Versicherung und
     * Vertretung – fehlt die Versicherung, gilt die aus dem Verzeichnis, sonst fragt der Bogen den Patienten; selbst = von Hand gewählt. t2med = Kontakt aus dem
     * Aufruf in T2med; ohne_geb = das Geburtsdatum darf fehlen (der Bogen geht dann ohne die Sperre hinaus); selbst = der Patient hat Name, Geburtsdatum und Nummer selbst angegeben (FesteLinks::SELBST). Was die Praxis schon weiß, steht nur im Bogen, wenn jede angegebene Nummer und Adresse beim Patienten hinterlegt ist (Zentral::hinterlegt).
     * @return array{id:string, code:string} code = SMS-Code (nur zum Verschicken, wird nicht gespeichert) oder ''
     */
    public static function anlegen(\PraxisherzModul $k, int|array $boegen, array $patient, bool $sms, string $wer, ?int $jetzt = null): array {
        $jetzt ??= time();
        if (self::einstellungen()['pruefung_sperre'] && Pruefung::sperrt()) throw new \InvalidArgumentException('Neue Einladungen sind gesperrt: Der Briefkasten auf dem Webspace wurde verändert oder lässt sich nicht prüfen (Einstellungen → Briefkasten).');
        // Mehrere Bögen (Gruppe): ein Sammelbogen mit einem Link; nach dem Eingang wird er wieder je Bogen aufgeteilt (Sammelbogen).
        $ids = is_int($boegen) ? [$boegen] : Auswahl::boegenPruefen($boegen);
        $liste = [];
        foreach ($ids as $bid) {
            $b = Boegen::eins($bid);
            if (!$b || !$b['aktiv']) throw new \InvalidArgumentException('Bitte einen eingeschalteten Fragebogen wählen.');
            $b['daten']['versicherung'] = Boegen::versicherung($b) ?? '';      // die Einladung behält ihre eigene Kopie
            $liste[] = $b;
        }
        $b = $liste[0];
        // Anmeldung zur Lehrpraxis: Es genügt die E-Mail-Adresse; Name und alles Weitere fragt der Bogen selbst, ein Geburtsdatum gibt es nicht.
        $lehr = !array_filter($liste, static fn($x) => !Lehranmeldung::hat($x['daten']));
        $name = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($patient['name'] ?? '')));
        $mail = trim((string)($patient['email'] ?? ''));
        if ($lehr) {
            if ($mail === '') throw new \InvalidArgumentException('Bitte die E-Mail-Adresse angeben – mehr ist für die Anmeldung zur Lehrpraxis nicht nötig.');
            if ($name === '') $name = mb_substr($mail, 0, 80);
            $patient = ['name' => $name, 'email' => $mail, 'telefon' => (string)($patient['telefon'] ?? '')];
            $sms = false;
        }
        if ($name === '' || mb_strlen($name) > 80) throw new \InvalidArgumentException('Bitte den Namen des Patienten angeben.');
        $geb = $lehr ? '' : (string)($patient['geburtsdatum'] ?? '');
        $gebFehlt = !$lehr && $geb === '' && ($patient['ohne_geb'] ?? false) === true;
        if (!$lehr && !$gebFehlt && !self::gebGueltig($geb, $jetzt)) {
            throw new \InvalidArgumentException('Bitte das Geburtsdatum angeben – der Patient muss es zur Sicherheit eingeben.');
        }
        $tel = trim((string)($patient['telefon'] ?? ''));
        if ($mail !== '' && (strlen($mail) > 254 || !filter_var($mail, FILTER_VALIDATE_EMAIL))) throw new \InvalidArgumentException('Die E-Mail-Adresse ist ungültig.');
        if ($tel !== '' && !preg_match('/^[0-9 +()\/.-]{3,40}$/D', $tel)) throw new \InvalidArgumentException('Die Telefonnummer ist ungültig.');
        $geschlecht = Boegen::geschlecht((string)($patient['geschlecht'] ?? ''));
        $pid = (string)($patient['pid'] ?? '');
        if ($pid !== '' && !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $pid)) $pid = '';
        // Patientennummer aus dem Aufruf aus T2med, dem Telefonbuch oder von Hand; dient der Ablage ohne gültigen Aufruf (Device Flow, GDT).
        $nummer = ltrim(trim((string)($patient['nummer'] ?? '')), '0');
        if ($pid !== '' && !preg_match('/^[1-9][0-9]{0,11}$/D', $nummer)) $nummer = '';
        if ($nummer !== '' && !preg_match('/^[1-9][0-9]{0,11}$/D', $nummer)) throw new \InvalidArgumentException('Die Patientennummer besteht nur aus Ziffern.');
        $faktor = self::einstellungen()['faktor'];
        $sms = !$lehr && ($faktor === 'sms' || ($faktor === 'waehlen' && $sms));
        $code = '';
        if ($sms) {
            if (self::handy($tel) === '') throw new \InvalidArgumentException('Für den SMS-Code fehlt eine gültige Handynummer.');
            if (!$k->nachrichtenBereit()['sms']) throw new \InvalidArgumentException('SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS); der SMS-Code kann nicht verschickt werden.');
            $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        }
        [$schluessel, $geheimText] = self::schluesselPaar();
        $id = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        // Fragen nur für bestimmte Patienten (Geschlecht, Alter) schon hier auswählen: der Briefkasten erfährt beides nie.
        $wege = is_array($patient['wege'] ?? null) ? $patient['wege'] : [];
        // Nicht hinterlegt: derselbe Bogen wie für Unbekannte, und Neues daraus gilt erst nach Bestätigung durch das Team (FesteLinks::filtern)
        $hinterlegt = $lehr ? null : ($gebFehlt ? false : Zentral::hinterlegt($nummer, $name, $geb, $tel, $mail, is_array($patient['t2med'] ?? null) ? $patient['t2med'] : []));
        $selbst = !$lehr && ($patient['selbst'] ?? false) === true && $hinterlegt !== true;
        $fest = ($hinterlegt === false || $selbst ? FesteLinks::FREMDES_ZIEL : []) + ($selbst ? [FesteLinks::SELBST => true] : []) + ($gebFehlt ? ['geb_fehlt' => true] : []);
        // Einladung zum Kontrolltermin: Der Patient liest nur diesen Titel, nie den des Bogens (oft der Name eines Programms); in der Praxis bleibt der echte
        $aussen = mb_substr(trim((string)($patient['aussen'] ?? '')), 0, 120);
        if ($aussen === '' && array_filter($liste, static fn($x) => Laborwahl::hat($x['daten']))) $aussen = Laborwahl::NEUTRAL;      // „Blutabnahme“ steht in keiner Nachricht
        if ($aussen !== '') $fest['aussen'] = $aussen;
        $bekannt = null;
        $teile = [];
        foreach ($liste as $x) {
            $roh = $wege[$x['id']] ?? [];
            if (!$lehr && Wege::wahl($x['daten'])['versicherung'] && empty($roh['selbst'])) {
                // Aus dem Verzeichnis, auch wenn das Formular es schon vorbelegt hat: nur an einen hinterlegten Kontakt, sonst fragt der Bogen wie bei Unbekannten
                $bekannt ??= Zentral::kontakt($nummer, $name, $geb)['versicherung'];
                if ($bekannt !== '' && in_array($roh['versicherung'] ?? '', ['', $bekannt], true)) {
                    $roh['versicherung'] = $hinterlegt === true ? $bekannt : '';
                    if ($hinterlegt === true) $fest['bekannt'] = true;
                }
            }
            $weg = Wege::pruefen($x['daten'], $roh, Wege::FRAGEN);
            if ($weg['versicherung'] !== '') $x['daten']['versicherung'] = $weg['versicherung'] === Wege::FRAGEN ? '' : $weg['versicherung'];      // geht mit dem ausgefüllten Bogen ins Verzeichnis
            if (($sperre = Laborwahl::sperre($x['daten'])) !== '') throw new \InvalidArgumentException($sperre);
            $bogen = Laborwahl::einsetzen(Lehranmeldung::einsetzen(Boegen::fuerPatient($x['daten'], $geschlecht, Boegen::alter($geb, $jetzt), $weg)), Boegen::alter($geb, $jetzt), $geschlecht, ($patient['ersetzt'] ?? false) === true);
            if (!$bogen['bausteine']) throw new \InvalidArgumentException('Für diese Wahl hat „' . $x['titel'] . '“ keine Fragen.');
            $titelHier = (string)($bogen['titel'] ?? $x['titel']);
            unset($bogen['titel']);
            if ($hinterlegt === true) {      // schon Festgelegtes nur bestätigen lassen
                $bogen = Bekannt::setzen($bogen, Zentral::patient(['name' => $name, 'geburtsdatum' => $geb, 'nummer' => $nummer]));
                if (array_filter($bogen['bausteine'], static fn($b) => isset($b['bekannt']))) $fest['bekannt'] = true;
            }
            $teile[] = ['bogen_id' => $x['id'], 'titel' => $titelHier, 'bogen' => $bogen];
        }
        $titel = $teile[0]['titel'];
        $teileJson = '';
        if (count($teile) === 1) {
            $bogen = $teile[0]['bogen'];
        } else {
            $s = Sammelbogen::bauen($teile);
            $bogen = $s['bogen'];
            $titel = Sammelbogen::titel(array_column($teile, 'titel'));
            $teileJson = (string)json_encode($s['teile'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (($sperre = Fachbaustein::sperre($bogen)) !== '') throw new \InvalidArgumentException($sperre);
        $json = (string)json_encode($bogen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > self::SAMMEL_MAX) throw new \InvalidArgumentException('Zusammen sind die Fragebögen zu groß für einen Link. Bitte weniger auf einmal schicken.');
        // PC, an dem der Bogen verschickt wird: dorthin geht das Ergebnis im Hintergrund, falls es per GDT zurück muss.
        $pc = (string)($k->arbeitsplatz()['id'] ?? '');
        $ablauf = $jetzt + min(self::einstellungen()['link_tage'], ...array_map(static fn($x) => (int)($x['daten']['link_tage'] ?? 90), $liste)) * 86400;
        // Der Link steht in der Einladung zum Termin: Er gilt dann mindestens bis zu deren letztem Tag (der Briefkasten nimmt höchstens 120 Tage)
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $bis = (string)($patient['gilt_bis'] ?? ''))) $ablauf = max($ablauf, min((int)strtotime($bis . ' 23:59'), $jetzt + self::GILT_MAX * 86400));
        Speicher::pdo()->prepare('INSERT INTO einladungen (id, bogen_id, titel, bogen, pid, name, geburtsdatum, telefon, email, schluessel, geheim, sms_hash, status, ablauf, erstellt, erstellt_von, geaendert, geschlecht, teile, nummer, platz, anhang, fest)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$id, $b['id'], $titel, $json,
            $pid, $name, $geb, $tel, $mail, $schluessel, $k->verschluesseln($geheimText, 'einladung'), $code !== '' ? password_hash($code, PASSWORD_BCRYPT) : '', 'neu',
            $ablauf, $jetzt, $wer, $jetzt, $geschlecht, $teileJson, $nummer, preg_match('/^[0-9a-f]{16}$/D', $pc) ? $pc : '', self::neuerAnhang($k), $fest ? (string)json_encode($fest) : '']);
        return ['id' => $id, 'code' => $code];
    }

    /**
     * Einladung für eine Vertretungsanfrage der Basis (Vertretung::auftraege): ohne Geburtsdatum, ohne SMS-Code; Name = Praxis, E-Mail = Praxis.
     * Gilt 30 Tage. Spalte „vertretung“ = Kennung des Auftrags und die Urlaube mit Praxistagen (für die Antwort an die Basis).
     */
    public static function anlegenVertretung(\PraxisherzModul $k, array $a, ?int $jetzt = null): array {
        $jetzt ??= time();
        $bogen = Vertretung::bogen($a);
        $name = $a['praxis'] !== '' ? mb_substr($a['praxis'], 0, 80) : mb_substr($a['email'], 0, 80);
        $v = (string)json_encode(['kennung' => $a['kennung'], 'urlaube' => array_map(static fn($u) => ['id' => $u['id'], 'tage' => $u['tage']], $a['urlaube'])]);
        return self::anlegenOhnePatient($k, 'Vertretungsanfrage', $bogen, $name, (string)$a['email'], $v, $jetzt + 30 * 86400, $jetzt);
    }

    /** Einladung ohne Patient (Spalte „vertretung“ = $v, daher in keiner Liste): Vertretungsanfrage, „Können Sie einspringen?“. */
    public static function anlegenOhnePatient(\PraxisherzModul $k, string $titel, array $bogen, string $name, string $email, string $v, int $ablauf, int $jetzt): array {
        [$schluessel, $geheimText] = self::schluesselPaar();
        $id = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        Speicher::pdo()->prepare('INSERT INTO einladungen (id, bogen_id, titel, bogen, pid, name, geburtsdatum, telefon, email, schluessel, geheim, sms_hash, status, ablauf, erstellt, erstellt_von, geaendert, geschlecht, teile, nummer, vertretung, anhang)
            VALUES (?, 0, ?, ?, \'\', ?, \'\', \'\', ?, ?, ?, \'\', \'neu\', ?, ?, ?, ?, \'\', \'\', \'\', ?, ?)')->execute([$id, $titel, (string)json_encode($bogen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $name, $email, $schluessel, $k->verschluesseln($geheimText, 'einladung'), $ablauf, $jetzt, $titel, $jetzt, $v, self::neuerAnhang($k)]);
        return self::eins($id) ?? throw new \RuntimeException('Einladung nicht angelegt.');
    }

    /**
     * Link per SMS und/oder E-Mail verschicken (über den Nachrichten-Ausgang der Basis); den SMS-Code immer in einer eigenen SMS.
     * $neutral = an eine Nummer, die nicht beim Patienten hinterlegt ist (Fragebogen zum Termin): Der Text sagt nur, dass es Fragen gibt, nicht wozu.
     * $ergaenzen (nur mit $neutral) = er hatte den Bogen schon, vor einer Blutabnahme kommt er noch einmal.
     * Texte ohne Gesundheitsangaben; die übliche Einladung steht unter Praxis → Texte und Signatur, Einwilligung und Lehrpraxis fest hier. @return list<string> was verschickt wurde (für die Meldung)
     */
    public static function verschicken(\PraxisherzModul $k, array $e, array $wege, string $code, string $praxis, int $warten = 0, bool $neu = false, bool $neutral = false, bool $ergaenzen = false): array {
        $praxis = $praxis !== '' ? $praxis : 'Ihre Praxis';
        $bis = date('d.m.Y', (int)$e['ablauf']);
        $link = self::link($k, $e);
        $gesendet = [];
        $jobs = [];
        $rueck = $warten > 0 ? ['rueck' => $neu ? 'neu' : 'link', 'wege' => (string)$e['wege']] : [];     // „Rückgängig“: siehe zuruecknehmen()
        $ohneGeb = (string)$e['geburtsdatum'] === '' && !self::gebFehlte($e);     // Anmeldung zur Lehrpraxis: kein Termin, kein Geburtsdatum
        // Fragebogen „Versand und Einwilligung“: kein Termin; der Text sagt, warum er kommt (Wunsch des Nutzers 17.12.2026).
        $du = $ohneGeb && ($e['bogen']['anrede'] ?? '') === 'du';
        $einw = (string)($e['erstellt_von'] ?? '') === 'Verzeichnis' || Zentral::istEinwilligung((array)$e['bogen']);
        if (in_array('sms', $wege, true)) {
            $nr = self::handy((string)$e['telefon']);
            if ($nr === '') throw new \InvalidArgumentException('Für die SMS fehlt eine gültige Handynummer.');
            $text = $neutral ? mb_substr($praxis, 0, 60) . ($ergaenzen ? ': Möchten Sie vor Ihrem Termin noch etwas ergänzen? Hier geht es (gültig bis ' : ': Bitte füllen Sie vor Ihrem Termin noch einige Fragen aus (gültig bis ') . $bis . '): ' . $link
                : ($einw || $ohneGeb ? mb_substr($praxis, 0, 60) . ($einw ? ': Dokumente können wir Ihnen nur mit Ihrer Einwilligung elektronisch schicken. Bitte wählen Sie hier, wie Sie Rechnungen und Dokumente bekommen möchten (gültig bis '
                : ($du ? ': Bitte fülle den Fragebogen aus (gültig bis ' : ': Bitte füllen Sie den Fragebogen aus (gültig bis ')) . $bis . '): ' . $link
                : $k->festerText(Kurzbogen::ist((array)$e['bogen']) ? 'kurzbogen_sms' : 'fragebogen_sms', ['praxis' => mb_substr($praxis, 0, 60), 'gueltig_bis' => $bis, 'link' => $link])['text']);
            $jobs[] = ['art' => 'SMS', 'job' => $k->smsSenden($nr, $text, $warten), 'zeit' => time()] + $rueck;
            $gesendet[] = 'SMS';
        }
        if (in_array('email', $wege, true)) {
            if ((string)$e['email'] === '') throw new \InvalidArgumentException('Für die E-Mail fehlt die Adresse.');
            if ($einw || $ohneGeb) $text = ($einw ? "Guten Tag,\n\nDokumente wie Befunde, Arztbriefe und Atteste können wir Ihnen nur mit Ihrer Einwilligung elektronisch (per E-Mail) schicken. "
                . "Bitte wählen Sie in " . self::welche($e) . ", wie Sie Rechnungen und Dokumente von uns bekommen möchten, und unterschreiben Sie:\n\n"
                : "Guten Tag,\n\nbitte füllen Sie " . self::welche($e) . " aus:\n\n") . $link . "\n\nDer Link gilt bis zum " . $bis . " und nur einmal." . ($ohneGeb ? '' : ' Zur Sicherheit werden Sie nach Ihrem Geburtsdatum gefragt.')
                . " Ihre Angaben werden auf Ihrem Gerät verschlüsselt; nur die Praxis kann sie lesen.";
            if ($du && !$einw) $text = "Hallo,\n\nbitte fülle " . self::welche($e) . " aus:\n\n" . $link . "\n\nDer Link gilt bis zum " . $bis . " und nur einmal. Deine Angaben werden auf deinem Gerät verschlüsselt; nur die Praxis kann sie lesen.";
            $betreff = ($einw ? 'Versand von Rechnungen und Dokumenten – ' : 'Fragebogen von ') . mb_substr($praxis, 0, 100);
            if (!$einw && !$ohneGeb) ['betreff' => $betreff, 'text' => $text] = $k->festerText('fragebogen_mail', ['praxis' => mb_substr($praxis, 0, 100), 'fragebogen' => self::welche($e), 'gueltig_bis' => $bis, 'link' => $link]);
            $jobs[] = ['art' => 'E-Mail', 'zeit' => time(), 'job' => $k->mailSenden((string)$e['email'], $betreff, $text . "\n\n" . $k->signatur(), null, '', [], $warten)] + $rueck;
            $gesendet[] = 'E-Mail';
        }
        if ($code !== '') {
            $jobs[] = ['art' => 'SMS-Code', 'zeit' => time(), 'job' => $k->smsSenden(self::handy((string)$e['telefon']), mb_substr($praxis, 0, 60) . ': Ihr Code für den Fragebogen lautet ' . $code . '. Bitte nicht weitergeben.', $warten)] + $rueck;
            $gesendet[] = 'SMS-Code';
        }
        if ($jobs) {
            $alt = json_decode((string)(self::eins((string)$e['id'])['nachrichten'] ?? '[]'), true);
            Speicher::pdo()->prepare('UPDATE einladungen SET nachrichten = ? WHERE id = ?')
                ->execute([(string)json_encode(array_slice(array_merge(is_array($alt) ? $alt : [], $jobs), -10)), $e['id']]);
        }
        if ($wege) {
            $alt = array_filter(explode(',', (string)$e['wege']));
            Speicher::pdo()->prepare('UPDATE einladungen SET wege = ?, geaendert = ? WHERE id = ?')->execute([implode(',', array_unique(array_merge($alt, $wege))), time(), $e['id']]);
        }
        return $gesendet;
    }

    /** „den Fragebogen“ bzw. „die Fragebögen“ für die E-Mail an den Patienten, nie der Titel: Er kann Beschwerde oder Behandlung nennen, und die E-Mail ist unverschlüsselt. */
    public static function welche(array $e): string {
        return Kurzbogen::ist((array)$e['bogen']) ? 'den Kurzfragebogen' : (count(self::teileTitel($e)) < 2 ? 'den Fragebogen' : 'die Fragebögen');
    }

    /** Titel der Teile einer noch nicht ausgefüllten Einladung mit mehreren Bögen (sonst nur der eigene). @return list<string> */
    public static function teileTitel(array $e): array {
        $t = json_decode((string)($e['teile'] ?? ''), true);
        return is_array($t) && $t ? array_map(static fn($x) => (string)($x['titel'] ?? ''), $t) : [(string)$e['titel']];
    }

    public static function wegMerken(string $id, string $weg): void {
        $e = self::eins($id);
        if (!$e) return;
        $alt = array_filter(explode(',', (string)$e['wege']));
        Speicher::pdo()->prepare('UPDATE einladungen SET wege = ? WHERE id = ?')->execute([implode(',', array_unique(array_merge($alt, [$weg]))), $id]);
    }

    // ---- Lesen ------------------------------------------------------------------------------------------------------------

    public static function eins(string $id): ?array {
        if (!preg_match('/^[A-Za-z0-9_-]{22}$/D', $id)) return null;
        $s = Speicher::pdo()->prepare('SELECT * FROM einladungen WHERE id = ?');
        $s->execute([$id]);
        $e = $s->fetch();
        if (!$e) return null;
        $e['bogen'] = (array)json_decode($e['bogen'], true);
        return $e;
    }

    /** Alle Teile eines ausgefüllten Sammelbogens, der erste zuerst. @return list<array<string,mixed>> */
    public static function gruppe(string $id): array {
        $s = Speicher::pdo()->prepare('SELECT id FROM einladungen WHERE gruppe = ? ORDER BY id = ? DESC, rowid');
        $s->execute([$id, $id]);
        return array_values(array_filter(array_map(self::eins(...), $s->fetchAll(\PDO::FETCH_COLUMN))));
    }

    /** Antworten einer ausgefüllten Einladung (entschlüsselt). */
    public static function antworten(\PraxisherzModul $k, array $e): array {
        if ($e['antworten'] === '') return [];
        $d = json_decode($k->entschluesseln($e['antworten'], 'antworten'), true);
        return is_array($d) ? $d : [];
    }

    public static function reiter(string $status, int $archiviert = 0, string $vertretung = ''): string {
        if ($vertretung === FesteLinks::MARKE) return 'ohne';
        if ($archiviert === 1) return 'archiv';
        foreach (self::STATUS as $r => $l) if (in_array($status, $l, true)) return $r;
        return 'abgelaufen';
    }

    /** Archivieren geht für alles außer offenen Einladungen (die laufen noch im Briefkasten). */
    public static function archivierbar(array $e): bool { return !in_array($e['status'], ['neu', 'offen'], true); }

    public static function archivieren(string $id, bool $an): void {
        $e = self::eins($id);
        if (!$e) throw new \InvalidArgumentException('Diesen Fragebogen gibt es nicht mehr.');
        if ($an && !self::archivierbar($e)) throw new \InvalidArgumentException('Offene Einladungen bitte erst zurückziehen.');
        Speicher::pdo()->prepare('UPDATE einladungen SET archiviert = ?, geaendert = ? WHERE id = ?')->execute([$an ? 1 : 0, time(), $id]);
    }

    /** So viele Zeilen hat die Liste; ältere stehen auf der nächsten Seite. */
    public const SEITE = 300;

    /** @return list<array> Einladungen eines Reiters, Neueste zuerst (ohne Antworten), ab der Zeile $ab. */
    public static function liste(string $reiter, int $ab = 0): array {
        if ($reiter === 'ohne') {
            $s = Speicher::pdo()->prepare('SELECT * FROM einladungen WHERE vertretung = ? AND status = \'ausgefuellt\' ORDER BY ausgefuellt DESC, id LIMIT ' . self::SEITE . ' OFFSET ' . max(0, $ab));
            $s->execute([FesteLinks::MARKE]);
            return $s->fetchAll();
        }
        $archiv = $reiter === 'archiv';
        $st = $archiv ? array_merge(...array_values(self::STATUS)) : (self::STATUS[$reiter] ?? self::STATUS['ausgefuellt']);
        $s = Speicher::pdo()->prepare('SELECT id, bogen_id, titel, name, geburtsdatum, pid, status, wege, ablauf, erstellt, ausgefuellt, abgelegt, geb_ok, punkte, telefon, email, archiviert, kontakt_offen, auto_fehler, tablet, warn, fest FROM einladungen WHERE vertretung = \'\' AND archiviert = '
            . ($archiv ? '1' : '0') . ' AND status IN (' . implode(',', array_fill(0, count($st), '?')) . ') ORDER BY CASE status WHEN \'ausgefuellt\' THEN ausgefuellt WHEN \'abgelegt\' THEN abgelegt ELSE geaendert END DESC, id LIMIT ' . self::SEITE . ' OFFSET ' . max(0, $ab));
        $s->execute($st);
        return $s->fetchAll();
    }

    /**
     * Kennung des nächsten ausgefüllten Bogens nach dem Ablegen, sonst ''. Ist ein Patient aus T2med geöffnet, nur ein weiterer Bogen dieses Patienten:
     * Ein geöffneter Bogen macht seinen Patienten zum Patienten des Tabs (data-ph-oeffnet), und der darf nicht unbemerkt wechseln.
     */
    public static function naechster(?array $patient): string {
        foreach (self::liste('ausgefuellt') as $e) if ($patient === null || Start::passt($e, $patient)) return (string)$e['id'];
        return '';
    }

    /** @return array<string,int> Anzahl je Reiter */
    public static function zaehler(): array {
        $o = array_fill_keys(array_keys(self::REITER), 0);
        foreach (Speicher::pdo()->query('SELECT status, archiviert, COUNT(*) AS n FROM einladungen WHERE vertretung = \'\' GROUP BY status, archiviert') as $z) $o[self::reiter($z['status'], (int)$z['archiviert'])] += (int)$z['n'];
        $o['ohne'] = FesteLinks::anzahl();
        return $o;
    }

    /** Nachrichten des letzten Versands, der sich zurücknehmen lässt (gleiche Sekunde, mit „rueck“). @return list<array> */
    private static function letzterVersand(array $e): array {
        $alle = array_values(array_filter((array)json_decode((string)($e['nachrichten'] ?? '[]'), true), 'is_array'));
        $letzte = $alle ? $alle[count($alle) - 1] : [];
        if (!isset($letzte['rueck'])) return [];
        return array_values(array_filter($alle, static fn($n) => isset($n['rueck']) && abs((int)($n['zeit'] ?? 0) - (int)$letzte['zeit']) <= 2));
    }

    /** Sekunden, die „Rückgängig“ nach dem Verschicken noch dasteht (0 = nicht mehr). */
    public static function rueckRest(\PraxisherzModul $k, array $e, ?int $jetzt = null): int {
        $n = self::letzterVersand($e);
        if (!$n || !in_array($e['status'], ['neu', 'offen'], true) || !method_exists($k, 'rueckRest')) return 0;
        return $k->rueckRest((int)$n[0]['zeit'], $jetzt);
    }

    /** Gerade verschickte SMS/E-Mail zurücknehmen; eine eben erst angelegte Einladung wird ganz zurückgezogen. @return string neu|link */
    public static function zuruecknehmen(\PraxisherzModul $k, string $id): string {
        $e = self::eins($id);
        $n = $e ? self::letzterVersand($e) : [];
        $spaet = 'Zu spät: Die Nachricht ist schon unterwegs. Mit „Zurückziehen“ wird der Link ungültig.';
        if (!$n) throw new \InvalidArgumentException($spaet);
        $weg = [];
        foreach ($n as $x) if ($k->nachrichtZurueck((string)$x['job'])) $weg[] = $x['job'];
        if (!$weg) throw new \InvalidArgumentException($spaet);
        $rest = array_values(array_filter((array)json_decode((string)$e['nachrichten'], true), static fn($x) => !in_array($x['job'] ?? '', $weg, true)));
        Speicher::pdo()->prepare('UPDATE einladungen SET nachrichten = ?, wege = ?, geaendert = ? WHERE id = ?')
            ->execute([(string)json_encode($rest), count($weg) === count($n) ? (string)($n[0]['wege'] ?? '') : (string)$e['wege'], time(), $id]);
        if ($n[0]['rueck'] === 'neu') self::zurueckziehen($id);         // auch falls ein Teil schon hinaus ist: der Link gilt nicht mehr
        if (count($weg) < count($n)) throw new \InvalidArgumentException('Nur zum Teil zurückgenommen: Eine Nachricht war schon unterwegs.' . ($n[0]['rueck'] === 'neu' ? ' Der Link gilt nicht mehr.' : ''));
        return $n[0]['rueck'];
    }

    // ---- Ändern -----------------------------------------------------------------------------------------------------------

    /** Offene Einladung zurückziehen (Link gilt nicht mehr; der Briefkasten löscht sie beim nächsten Abgleich). */
    public static function zurueckziehen(string $id): void {
        $e = self::eins($id);
        if (!$e || !in_array($e['status'], ['neu', 'offen'], true)) throw new \InvalidArgumentException('Nur offene Einladungen lassen sich zurückziehen.');
        Tablets::wegnehmen($e);
        Speicher::pdo()->prepare('UPDATE einladungen SET status = \'zurueckgezogen\', weg_offen = ?, geheim = \'\', anhang = \'\', sms_hash = \'\', geaendert = ? WHERE id = ?')
            ->execute([$e['status'] === 'offen' ? 1 : 0, time(), $id]);
    }

    /** Ausgefüllten, abgelegten oder abgelaufenen Fragebogen ganz löschen. */
    public static function loeschen(string $id): void {
        $e = self::eins($id);
        if (!$e) return;
        if (in_array($e['status'], ['neu', 'offen'], true)) throw new \InvalidArgumentException('Offene Einladungen bitte erst zurückziehen.');
        if ($e['status'] === 'zurueckgezogen' && (int)$e['weg_offen'] === 1) throw new \InvalidArgumentException('Die Einladung wird gerade aus dem Briefkasten entfernt. Bitte in einer Minute erneut.');
        if ((int)$e['warn'] === Warnzeichen::OFFEN) throw new \InvalidArgumentException('Hier ist ein Warnzeichen angegeben. Löschen geht erst, wenn eine Ärztin oder ein Arzt „Gesehen“ getippt hat.');
        Datenschutz::verworfen($e);
        if ($e['status'] === 'ausgefuellt') { Vertrag::zuruecknehmen($e); Vorsorge::zuruecknehmen($e); }      // vor der Ablage verworfen: gilt auch an der Kasse und in der Auswertung nicht mehr
        Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$id]);
        Anlagen::aufraeumen();
    }

    /** Antworten (mit Übersetzungen) wieder verschlüsselt speichern. */
    public static function inhaltSpeichern(\PraxisherzModul $k, string $id, array $inhalt): void {
        Speicher::pdo()->prepare('UPDATE einladungen SET antworten = ?, geaendert = ? WHERE id = ?')
            ->execute([$k->verschluesseln((string)json_encode($inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'antworten'), time(), $id]);
    }

    /** Telefonnummer und E-Mail-Adresse aus den Antworten (erste beantwortete Frage dieser Art), für „Kontakt in T2med übernehmen“. */
    public static function kontakt(array $e, array $inhalt): array {
        $o = ['telefon' => '', 'email' => ''];
        if (FesteLinks::ohneKontakt($e)) return $o;       // beim Zuordnen nicht bestätigt: auch nicht nach T2med
        foreach ($e['bogen']['bausteine'] as $b) {
            $w = $inhalt['antworten'][$b['id']] ?? null;
            if (Boegen::fremderKontakt($b)) continue;
            if ($b['typ'] === 'telefon' && $o['telefon'] === '' && is_string($w)) $o['telefon'] = $w;
            if ($b['typ'] === 'email' && $o['email'] === '' && is_string($w)) $o['email'] = $w;
        }
        // Neue Patienten am festen Link geben beides schon bei den Angaben zur Person an
        if ($o['telefon'] === '') $o['telefon'] = (string)($inhalt['stamm']['handy'] ?? '');
        if ($o['email'] === '') $o['email'] = (string)($inhalt['stamm']['email'] ?? '');
        return $o;
    }

    /** Stand der verschickten Nachrichten: [art, zeit, stand (wartet|gesendet|fehler|unbekannt), meldung]. */
    public static function nachrichtenStand(\PraxisherzModul $k, array $e): array {
        $o = [];
        foreach ((array)json_decode((string)($e['nachrichten'] ?? '[]'), true) as $n) {
            if (!is_array($n) || !is_string($n['job'] ?? null)) continue;
            $st = $k->nachricht($n['job']);
            $o[] = ['art' => (string)($n['art'] ?? ''), 'zeit' => (int)($n['zeit'] ?? 0), 'stand' => $st['stand'], 'meldung' => $st['meldung']];
        }
        return $o;
    }

    /** Freitexte (kurzer/langer Text), die übersetzt werden können: id → Text. */
    public static function freitexte(array $e, array $inhalt): array {
        $o = [];
        foreach ($e['bogen']['bausteine'] as $b) {
            $w = $inhalt['antworten'][$b['id']] ?? null;
            if (in_array($b['typ'], ['text', 'textlang'], true) && is_string($w) && trim($w) !== '') $o[$b['id']] = $w;
        }
        return $o;
    }

    /**
     * Freitexte mit der lokalen Übersetzung (LibreTranslate auf dem Praxisserver) ins Deutsche übersetzen und speichern.
     * Ausgangssprache: die Sprache, in der der Patient den Bogen ausgefüllt hat, sonst automatisch erkannt. @return int Anzahl
     */
    public static function uebersetzen(\PraxisherzModul $k, array $e, Lokal $lokal): int {
        $inhalt = self::antworten($k, $e);
        $texte = self::freitexte($e, $inhalt);
        if (!$texte) return 0;
        $quelle = (string)($inhalt['sprache'] ?? 'de');
        $neu = $lokal->texte(array_values($texte), $quelle === 'de' ? 'auto' : $quelle, 'de');
        $inhalt['uebersetzt'] = array_combine(array_keys($texte), $neu);
        $inhalt['uebersetzt_von'] = $quelle;
        self::inhaltSpeichern($k, (string)$e['id'], $inhalt);
        return count($texte);
    }

    /** Geburtsdatum stimmte nicht oder fehlte beim Schicken: nach Prüfung durch die Praxis trotzdem freigeben. $geb = Angabe des Patienten, gilt nur, wenn die Praxis keines hatte. */
    public static function freigeben(string $id, string $wer, string $geb = ''): void {
        if (self::gebGueltig($geb, time())) Speicher::pdo()->prepare("UPDATE einladungen SET geburtsdatum = ? WHERE id = ? AND status = 'ausgefuellt' AND geb_ok = 0 AND geburtsdatum = ''")->execute([$geb, $id]);
        Speicher::pdo()->prepare('UPDATE einladungen SET geb_ok = 1, freigegeben_von = ?, geaendert = ? WHERE id = ? AND status = \'ausgefuellt\' AND geb_ok = 0')->execute([$wer, time(), $id]);
    }

    /** In der Akte: Meldungen und Sperren früherer Versuche sind damit erledigt. */
    public static function abgelegt(string $id, string $wer, string $pid): void {
        Speicher::pdo()->prepare('UPDATE einladungen SET status = \'abgelegt\', unklar = 0, auto_fehler = \'\', auto_versuch = 0, abgelegt = ?, abgelegt_von = ?, pid = CASE WHEN pid = \'\' THEN ? ELSE pid END, geaendert = ? WHERE id = ?')
            ->execute([time(), $wer, $pid, time(), $id]);
    }

    // ---- Abgleich mit dem Briefkasten -------------------------------------------------------------------------------------

    /**
     * Welches Verfahren neue Einladungen bekommen: hybrid, wenn dieser Server ML-KEM kann (lib/mlkem.py), sonst P-256.
     * @return array{hybrid:bool, grund:string} grund = ''|mlkem
     */
    public static function verfahren(): array {
        return Mlkem::verfuegbar() ? ['hybrid' => true, 'grund' => ''] : ['hybrid' => false, 'grund' => 'mlkem'];
    }

    /**
     * Schlüsselpaar für eine Einladung. Mit ML-KEM (lib/mlkem.py) hybrid: „PHQ1“ + X25519 (32) + ML-KEM-768 (1184 Byte), geheim = JSON {x, m};
     * sonst das bisherige P-256-Paar (geheim = PEM). @return array{0:string, 1:string} öffentlich (Base64), geheim
     */
    public static function schluesselPaar(): array {
        if (self::verfahren()['hybrid'] && ($m = Mlkem::erzeugen()) !== null) {
            $x = random_bytes(32);
            return [base64_encode('PHQ1' . sodium_crypto_scalarmult_base($x) . $m['ek']),
                (string)json_encode(['x' => base64_encode($x), 'm' => base64_encode($m['seed'])])];
        }
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if ($key === false || !openssl_pkey_export($key, $pem)) throw new \RuntimeException('Schlüssel ließ sich nicht erzeugen.');
        $der = base64_decode((string)preg_replace('/-----[A-Z ]+-----|\s+/', '', (string)(openssl_pkey_get_details($key)['key'] ?? '')), true);
        if ($der === false || strlen($der) !== 91 || !str_starts_with(bin2hex($der), self::SPKI_P256)) throw new \RuntimeException('Schlüssel ließ sich nicht erzeugen.');
        return [base64_encode($der), $pem];
    }

    /**
     * Paket aus dem Browser entschlüsseln. Fassung 1: ECDH P-256, HKDF-SHA-256 (Salz epk), AES-256-GCM, Zusatzdaten INFO|Kennung.
     * Fassung 2 (hybrid): ML-KEM-768 und X25519; beide Geheimnisse (ML-KEM zuerst) in HKDF-SHA-256 mit Salz epk + kem, INFO2.
     * $geheim: P-256-Schlüssel (Fassung 1) oder Text aus schluesselPaar (PEM bzw. JSON).
     */
    public static function entschluesseln(array $paket, \OpenSSLAsymmetricKey|string $geheim, string $id): array {
        foreach (['epk', 'iv', 'ct', 'kem'] as $f) if (!is_string($paket[$f] ?? '')) throw new \InvalidArgumentException('Unbekanntes Format.');
        $epk = base64_decode($paket['epk'] ?? '', true);
        $iv = base64_decode($paket['iv'] ?? '', true);
        $ct = base64_decode($paket['ct'] ?? '', true);
        if ($epk === false || $iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) < 17 || strlen($ct) > self::PAKET_MAX) throw new \InvalidArgumentException('Unbekanntes Format.');
        if (is_string($geheim) && !str_starts_with($geheim, '{')) {
            $geheim = openssl_pkey_get_private($geheim);
            if ($geheim === false) throw new \RuntimeException('Schlüssel');
        }
        if (($paket['v'] ?? null) === 2) {
            $kem = base64_decode($paket['kem'] ?? '', true);
            $g = is_string($geheim) ? json_decode($geheim, true) : null;
            $x = is_array($g) ? base64_decode((string)($g['x'] ?? ''), true) : false;
            $m = is_array($g) ? base64_decode((string)($g['m'] ?? ''), true) : false;
            if (strlen($epk) !== 32 || $kem === false || strlen($kem) !== 1088) throw new \InvalidArgumentException('Unbekanntes Format.');
            if ($x === false || $m === false || strlen($x) !== 32) throw new \InvalidArgumentException('Schlüssel passt nicht.');
            try {
                $xg = sodium_crypto_scalarmult($x, $epk);
            } catch (\SodiumException) {
                throw new \InvalidArgumentException('Schlüssel passt nicht.');   // Punkt niedriger Ordnung: absichtlich verändert
            }
            $mg = Mlkem::entkapseln($m, $kem);          // wirft RuntimeException: Antwort bleibt liegen, wird später erneut versucht
            $schluessel = hash_hkdf('sha256', $mg . $xg, 32, self::INFO2, $epk . $kem);
            $zusatz = self::INFO2 . '|' . $id;
        } elseif (($paket['v'] ?? null) === 1 && $geheim instanceof \OpenSSLAsymmetricKey && strlen($epk) === 65 && $epk[0] === "\x04") {
            $peer = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::SPKI_P256) . $epk), 64, "\n") . "-----END PUBLIC KEY-----\n");
            $gemeinsam = $peer === false ? false : openssl_pkey_derive($peer, $geheim, 32);
            if ($gemeinsam === false || strlen($gemeinsam) !== 32) throw new \InvalidArgumentException('Schlüssel passt nicht.');
            $schluessel = hash_hkdf('sha256', $gemeinsam, 32, self::INFO, $epk);
            $zusatz = self::INFO . '|' . $id;
        } else {
            throw new \InvalidArgumentException('Unbekanntes Format.');
        }
        $klar = openssl_decrypt(substr($ct, 0, -16), 'aes-256-gcm', $schluessel, OPENSSL_RAW_DATA, $iv, substr($ct, -16), $zusatz);
        $d = $klar === false ? null : json_decode($klar, true);
        if (!is_array($d)) throw new \InvalidArgumentException('Inhalt beschädigt oder verändert.');
        unset($d['fuell']);      // nur Länge (formular.js, auffuellen)
        return $d;
    }

    /** Antwort prüfen und speichern (verschlüsselt). Wirft bei Unsinn. */
    private static function uebernehmen(\PraxisherzModul $k, array $e, array $d, int $zeit): void {
        if (($d['id'] ?? '') !== $e['id']) throw new \InvalidArgumentException('Kennung passt nicht.');
        if (($e['vertretung'] ?? '') === Daten::MARKE) { Daten::antwort($k, $e, $d, $zeit); return; }
        $unklar = [];
        $antworten = Boegen::antwortenPruefen(Bekannt::ohneEntfallenes($e['bogen'], $d), $d['antworten'] ?? null, $unklar);
        $geb = (string)($d['geburtsdatum'] ?? '');
        $gebOk = $e['geburtsdatum'] === '' ? (self::gebFehlte($e) ? 0 : -1) : ($geb === $e['geburtsdatum'] ? 1 : 0);
        $sprache = (string)($d['sprache'] ?? 'de');
        $inhalt = ['antworten' => $antworten, 'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) ? $geb : '',
            'sprache' => isset($e['bogen']['sprachen'][$sprache]) ? $sprache : 'de'];
        if ($unklar) $inhalt['unklar'] = $unklar;     // nicht übernommene Eingaben mit ihrem Text: die Praxis prüft sie
        if ((string)($e['vertretung'] ?? '') !== '') {
            // Vertretungsanfrage der Basis: Antwort an die Basis melden; die Einladung ist damit erledigt (keine Ablage, nicht in den Listen).
            // „Können Sie einspringen?“ des Moduls Personal genauso.
            if (!Einspringen::antwort($e, $antworten)) Vertretung::antwort($k, $e, $antworten);
            Speicher::pdo()->prepare('UPDATE einladungen SET status = \'abgelegt\', ausgefuellt = ?, abgelegt = ?, geheim = \'\', anhang = \'\', geaendert = ? WHERE id = ?')->execute([$zeit, time(), time(), $e['id']]);
            return;
        }
        if ($nur = Bekannt::ausPaket($e['bogen'], $antworten, $d['bestaetigt'] ?? null)) $inhalt = Bekannt::pruefen($e, $inhalt + ['bestaetigt' => $nur]);
        $inhalt['stift'] = Stiftdaten::pruefen($e['bogen'], $antworten, $d['stift'] ?? null);
        $siegeln = static fn(array $i): array => Stiftdaten::versiegeln($i, $e['bogen'], (string)$e['titel'], (string)$e['name'], (string)$e['geburtsdatum'], $zeit);
        $teile = json_decode((string)($e['teile'] ?? ''), true);
        if (FesteLinks::selbst($e) || !is_array($teile) || !$teile) [$inhalt, $dokumente] = self::dokumente($k, $e, (string)$e['id'], $e['bogen'], $inhalt, $zeit);
        else $dokumente = 1;      // je Teil in aufteilen()
        if ($dokumente === 0) Anlagen::erledigt($e, $zeit);
        if (FesteLinks::selbst($e)) { $inhalt = $siegeln($inhalt); FesteLinks::warten($k, $e, $inhalt, $gebOk !== 0, $zeit); return; }      // Name und Geburtsdatum kann hier jeder eingetippt haben: Das Team ordnet zu, vorher geht nichts weiter
        if (is_array($teile) && $teile) {
            self::aufteilen($k, $e, $teile, $inhalt, $gebOk, $zeit);
            return;
        }
        $inhalt = $siegeln($inhalt);
        Speicher::pdo()->prepare('UPDATE einladungen SET status = \'ausgefuellt\', ausgefuellt = ?, antworten = ?, geb_ok = ?, punkte = ?, geheim = \'\', anhang = \'\', sms_hash = \'\', tablet = \'\', geaendert = ?, warn = ? WHERE id = ?')
            ->execute([$zeit, $k->verschluesseln((string)json_encode($inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'antworten'), $gebOk, Boegen::punkte($e['bogen'], $antworten), time(), Warnzeichen::stand($e['bogen'], $inhalt), $e['id']]);
        $e['ausgefuellt'] = $zeit;
        if ($gebOk === 1) { Rechnungsversand::melden($e, $inhalt); Vertrag::melden(['geb_ok' => 1] + $e, $inhalt); Zentral::meldenMerken($e, $inhalt); }   // Versandwahl an Kasse und Verzeichnis; bei falschem Geburtsdatum erst nach der Freigabe
        if ($gebOk === 1) Vorsorge::melden(['geb_ok' => 1, 'ausgefuellt' => $zeit] + $e, $inhalt);
        if ($gebOk !== 0) Lehranmeldung::melden($e, $inhalt);     // ohne Geburtsdatum (Lehrpraxis) gleich, sonst nur bei passendem
        if ($gebOk === -1) self::nameAusBogen($e['id'], $e, $inhalt);
    }

    /** Hochgeladene Dokumente dieses Bogens vormerken; in der Antwort bleiben nur Bezeichnung und Umfang. @return array{0:array, 1:int} Inhalt und Anzahl */
    private static function dokumente(\PraxisherzModul $k, array $e, string $id, array $bogen, array $inhalt, int $zeit): array {
        [$inhalt, $liste] = Anlagen::loesen($bogen, $inhalt);
        Anlagen::anlegen($k, $id, (string)$e['id'], $liste, $zeit);
        return [$inhalt, count($liste)];
    }

    /** Einladung ohne Geburtsdatum (nur E-Mail-Adresse): den im Bogen angegebenen Namen in die Liste übernehmen. */
    private static function nameAusBogen(string $id, array $e, array $inhalt): void {
        $name = Lehranmeldung::name($e, $inhalt);
        if ($name !== '') Speicher::pdo()->prepare('UPDATE einladungen SET name = ? WHERE id = ?')->execute([mb_substr($name, 0, 80), $id]);
    }

    /**
     * Ausgefüllter Sammelbogen: je Teil eine eigene ausgefüllte Einladung. Der erste Teil bleibt unter der Kennung der Einladung, die
     * weiteren bekommen neue; alle tragen in „gruppe“ die ursprüngliche Kennung. Danach geht alles wie bei einem einzelnen Bogen.
     */
    private static function aufteilen(\PraxisherzModul $k, array $e, array $teile, array $inhalt, int $gebOk, int $zeit): void {
        $pdo = Speicher::pdo();
        $pdo->beginTransaction();
        try {
            $neu = [];
            $dokumente = 0;
            foreach (Sammelbogen::aufteilen($teile, $inhalt) as $n => $t) {
                $id = $n === 0 ? $e['id'] : rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
                [$t['inhalt'], $mehr] = self::dokumente($k, $e, $id, $t['bogen'], $t['inhalt'], $zeit);
                $dokumente += $mehr;
                $t['inhalt'] = Stiftdaten::versiegeln($t['inhalt'], $t['bogen'], $t['titel'], (string)$e['name'], (string)$e['geburtsdatum'], $zeit);
                $json = (string)json_encode($t['bogen'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $antworten = $k->verschluesseln((string)json_encode($t['inhalt'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'antworten');
                $punkte = Boegen::punkte($t['bogen'], $t['inhalt']['antworten']);
                $warn = Warnzeichen::stand($t['bogen'], $t['inhalt']);
                if ($n === 0) {
                    $pdo->prepare('UPDATE einladungen SET bogen_id = ?, titel = ?, bogen = ?, teile = \'\', gruppe = ?, status = \'ausgefuellt\', ausgefuellt = ?, antworten = ?, geb_ok = ?, punkte = ?,
                        geheim = \'\', anhang = \'\', sms_hash = \'\', tablet = \'\', geaendert = ?, warn = ? WHERE id = ?')->execute([$t['bogen_id'], $t['titel'], $json, $e['id'], $zeit, $antworten, $gebOk, $punkte, time(), $warn, $id]);
                } else {
                    $pdo->prepare('INSERT INTO einladungen (id, bogen_id, titel, bogen, pid, name, geburtsdatum, telefon, email, schluessel, geheim, sms_hash, status, wege, ablauf, erstellt, erstellt_von,
                        ausgefuellt, antworten, geb_ok, punkte, geaendert, geschlecht, gruppe, nummer, platz, warn, fest) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'\', \'\', \'ausgefuellt\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$id, $t['bogen_id'], $t['titel'], $json, $e['pid'], $e['name'], $e['geburtsdatum'], $e['telefon'], $e['email'], $e['schluessel'], $e['wege'], $e['ablauf'],
                            $e['erstellt'], $e['erstellt_von'], $zeit, $antworten, $gebOk, $punkte, time(), $e['geschlecht'], $e['id'], (string)($e['nummer'] ?? ''), (string)($e['platz'] ?? ''), $warn, (string)($e['fest'] ?? '')]);
                }
                $neu[] = [$id, $t['inhalt']];
            }
            if ($dokumente === 0) Anlagen::erledigt($e, $zeit);
            $pdo->commit();
        } catch (\Throwable $x) {
            $pdo->rollBack();
            throw $x;
        }
        if ($gebOk === 0) return;
        foreach ($neu as [$id, $hier]) {
            if (($x = self::eins($id)) === null) continue;
            if ($gebOk === 1) { Rechnungsversand::melden($x, $hier); Vertrag::melden($x, $hier); Zentral::meldenMerken($x, $hier); Vorsorge::melden($x, $hier); }
            Lehranmeldung::melden($x, $hier);
            if ($gebOk === -1) self::nameAusBogen($id, $x, $hier);
        }
    }

    /**
     * Was der Patient als Titel liest. Ist ein neutraler vorgegeben, steht auch in den Sprachfassungen und vor den Teilen eines Sammelbogens kein Titel eines Bogens mehr
     * („Teil 1 von 2“). @return array{0:string, 1:array}
     */
    private static function aussen(array $e, array $bogen): array {
        $aussen = json_decode((string)($e['fest'] ?? ''), true)['aussen'] ?? '';
        if (!is_string($aussen) || $aussen === '') return [(string)$e['titel'], $bogen];
        $teile = (array)json_decode((string)($e['teile'] ?? ''), true);
        $titel = array_column($teile, 'titel');
        $n = 0;
        foreach ($bogen['bausteine'] ?? [] as $i => $b) {
            if (!$teile || ($b['typ'] ?? '') !== 'info' || ($b['frage'] ?? '') !== ($titel[$n] ?? null)) continue;
            $n++;
            $bogen['bausteine'][$i]['frage'] = 'Teil ' . $n . ' von ' . count($teile);
            foreach (array_keys($bogen['sprachen'] ?? []) as $c) if (isset($bogen['sprachen'][$c]['bausteine'][$b['id']])) $bogen['sprachen'][$c]['bausteine'][$b['id']]['frage'] = $n . ' / ' . count($teile);
        }
        foreach (array_keys($bogen['sprachen'] ?? []) as $c) $bogen['sprachen'][$c]['titel'] = '';      // dann zeigt der Briefkasten den Titel der Einladung
        return [$aussen, $bogen];
    }

    /** Inhalt einer Einladung für den Briefkasten (ohne Patientendaten; verschlüsselt, sobald er das kann, und nur mit dem Geburtsdatum zu öffnen, wenn die Praxis es kennt). $bewertung = Bewertung::marke; nur für Bögen an Patienten, nicht für Vertretungspraxen und Lehrpraxis. */
    private static function fuerBriefkasten(\PraxisherzModul $k, array $e, string $praxis, string $bewertung = ''): array {
        if (($e['vertretung'] ?? '') === Daten::MARKE) return ['id' => $e['id'], 'ablauf' => (int)$e['ablauf'], 'schluessel' => $e['schluessel'], 'sms' => '',
            'inhalt' => ['praxis' => $praxis, 'titel' => $e['titel'], 'bogen' => ['daten' => true]]];
        if (($e['vertretung'] ?? '') !== '' || Lehranmeldung::hat($e['bogen'])) $bewertung = '';
        $geb = (string)$e['geburtsdatum'];
        $bogen = Boegen::fuerBriefkasten($e['bogen']) + ($geb === '' && !self::gebFehlte($e) ? ['ohne_geb' => true] : []) + ($bewertung !== '' ? ['bewertung' => $bewertung] : [])
            + (($e['vertretung'] ?? '') === '' ? Stiftdaten::fuerBogen($e['bogen']) : []);
        [$titel, $bogen] = self::aussen($e, $bogen);
        $o = ['id' => $e['id'], 'ablauf' => (int)$e['ablauf'], 'sms' => $e['sms_hash']];
        if ((string)$e['anhang'] === '') return $o + ['schluessel' => $e['schluessel'], 'inhalt' => ['praxis' => $praxis, 'titel' => $titel, 'bogen' => $bogen]];
        return $o + ['inhalt' => ['praxis' => $praxis, 'paket' => Umschlag::schliessen(['titel' => $titel, 'bogen' => $bogen, 'schluessel' => $e['schluessel']],
            self::anhang($k, $e), (string)$e['id'], $geb, Speicher::wert('praxis_telefon'))]];
    }

    /**
     * Verbindung trennen: vorher alles abholen, dann den Briefkasten leeren (offene Einladungen, Tablets, feste Links, Bewertung). Beim nächsten Verbinden gehen die noch gültigen
     * Einladungen von selbst wieder hinaus. false = er war nicht erreichbar, getrennt ist trotzdem.
     */
    public static function trennen(\PraxisherzModul $k, string $praxis): bool {
        $leer = !Postfach::eingerichtet();
        $s = ['ok' => false];
        for ($i = 0; !$leer && $i < 40; $i++) {      // bis nichts mehr nachkommt
            $s = self::abgleichen($k, $praxis);
            if (!$s['ok'] || $s['neu'] + $s['verworfen'] === 0) break;
        }
        if (!$leer && $s['ok']) {
            // Der Briefkasten nennt, was dort noch unbeantwortet liegt. Eine Antwort, die gerade erst ankommt, fällt nicht darunter.
            for ($weg = [], $i = 0; $i < 20; $i++) {
                [$leer, $antwort] = Postfach::abgleich($k, ['neu' => [], 'weg' => $weg, 'tablets' => [], 'umfrage' => null, 'feste' => []]);
                $weg = $leer && is_array($antwort['offen'] ?? null) ? array_slice(array_values(array_filter($antwort['offen'], 'is_string')), 0, 500) : [];
                if (!$weg) break;
            }
        }
        // Ohne Verbindung käme niemand mehr an sie heran; antwortet der Briefkasten nicht, geht das Trennen trotzdem
        if ($s['ok'] && ($n = Anlagen::wartend()) > 0) throw new \InvalidArgumentException('Im Briefkasten ' . ($n === 1 ? 'liegt noch ein Dokument' : 'liegen noch ' . $n . ' Dokumente') . ' von Patienten. Praxisherz holt sie gerade. Bitte in einigen Minuten noch einmal trennen.');
        Postfach::trennen();
        return $leer;
    }

    /**
     * Abgleich (Dienst jede Minute und gleich nach dem Anlegen): neue Einladungen hochladen, zurückgezogene entfernen, Antworten
     * abholen, entschlüsseln, prüfen und quittieren; danach aufräumen. Ins Protokoll nur Zahlen.
     * @return array{ok:bool, meldung:string, neu:int, verworfen:int}
     */
    public static function abgleichen(\PraxisherzModul $k, string $praxis): array {
        try { Datenschutz::nachtragen($k); Datenschutz::abgleichen(); } catch (\Throwable) { /* beim nächsten Abgleich erneut */ }       // vor dem Aufräumen
        try { Abrechnung::bereitstellen(); } catch (\Throwable) { /* ebenso */ }
        self::aufraeumen();
        try { Vertretung::auftraege($k, $praxis); } catch (\Throwable) { /* Vertretungsanfragen nie den Abgleich der Patientenbögen stören lassen */ }
        try { Einspringen::auftraege($k); } catch (\Throwable) { /* ebenso */ }
        if (!Postfach::eingerichtet()) return ['ok' => true, 'meldung' => 'aus', 'neu' => 0, 'verworfen' => 0];
        $pdo = Speicher::pdo();
        $quittung = json_decode(Speicher::wert('quittung'), true);
        $quittung = is_array($quittung) ? array_values(array_filter($quittung, 'is_string')) : [];
        $neu = $verworfen = 0;
        $gesperrt = $defekt = [];
        $festeQuittung = json_decode(Speicher::wert('feste_quittung'), true);
        $festeQuittung = is_array($festeQuittung) ? array_values(array_filter($festeQuittung, 'is_string')) : [];
        $bwQuittung = json_decode(Speicher::wert('bw_quittung'), true);
        $bwQuittung = is_array($bwQuittung) ? array_values(array_filter($bwQuittung, 'is_int')) : [];
        $marke = Bewertung::marke($k);
        $abQuittung = Recall::quittung();
        for ($runde = 0; $runde < 6; $runde++) {
            $hoch = $gebHoch = [];
            $gross = 0;
            $defekt = [];
            $gesperrt = [];        // Bausteine, die dieser Briefkasten (noch) nicht anzeigen kann: nie halb hinausgeben, warten bis er aktualisiert ist
            foreach ($pdo->query('SELECT * FROM einladungen WHERE status = \'neu\' LIMIT 100')->fetchAll() as $e) {
                $e['bogen'] = (array)json_decode($e['bogen'], true);
                if (($sperre = self::zurueckhalten($e)) !== '') { $gesperrt[$e['id']] = $sperre; continue; }
                try { $hoch[] = $einladung = self::fuerBriefkasten($k, $e, $praxis, $marke); }
                catch (\Throwable) { $defekt[$e['id']] = true; continue; }      // ihr Schlüssel ist nicht lesbar: die anderen gehen trotzdem hinaus
                $gebHoch[$e['id']] = (string)$e['geburtsdatum'];
                if (($gross += strlen((string)json_encode($einladung))) > self::ABGLEICH_MAX) break;      // Rest in der nächsten Runde (Bögen mit eigenen Bildern)
            }
            $weg = $pdo->query('SELECT id FROM einladungen WHERE weg_offen = 1 LIMIT 200')->fetchAll(\PDO::FETCH_COLUMN);
            // Tablets und Bewertung: Die Listen gehen jedes Mal ganz mit (klein), damit ein neu eingerichteter Briefkasten von selbst stimmt.
            $post = Tablets::wartend(time());
            $feste = FesteLinks::fuerBriefkasten($praxis, $marke);
            $tablets = Tablets::fuerBriefkasten($k, $praxis);
            $dokQuittung = Anlagen::quittung();
            [$ok, $antwort, $meldung] = Postfach::abgleich($k, ['neu' => $hoch, 'weg' => $weg, 'quittung' => $quittung, 'tablets' => $tablets,
                'tablet_auftrag' => $post['auftrag'], 'tablet_weg' => $post['weg'], 'umfrage' => Bewertung::fuerBriefkasten($k, $praxis), 'bewertung_quittung' => $bwQuittung,
                'rechtliches' => Postfach::rechtliches(), 'feste' => $feste, 'feste_quittung' => $festeQuittung, 'abbestellt_quittung' => $abQuittung, 'dateien_quittung' => $dokQuittung]);
            if (!$ok) {
                Umschlag::abgelehnt($hoch, $meldung);
                Postfach::festhalten(false, $meldung, $neu);
                return ['ok' => false, 'meldung' => $meldung, 'neu' => $neu, 'verworfen' => $verworfen];
            }
            $quittung = [];
            Speicher::setzen('quittung', '[]');
            Anlagen::quittiert($dokQuittung);
            $abQuittung = Recall::uebernehmen($k, $antwort);
            Umschlag::merken($antwort['umschlag'] ?? null);
            if (Speicher::wert('bk_daten') !== (($antwort['daten'] ?? false) === true ? '1' : '')) Speicher::setzen('bk_daten', ($antwort['daten'] ?? false) === true ? '1' : '');
            $koppelnNeu = !Tablets::einmal() && ($antwort['koppeln'] ?? false) === true;       // Briefkasten kann es seit eben: wartenden Tablets gleich den einmaligen Code geben
            if (Speicher::wert('bk_koppeln') !== (($antwort['koppeln'] ?? false) === true ? '1' : '')) Speicher::setzen('bk_koppeln', ($antwort['koppeln'] ?? false) === true ? '1' : '');
            if (Speicher::wert('bk_abrechnung') !== (($antwort['abrechnung'] ?? false) === true ? '1' : '')) Speicher::setzen('bk_abrechnung', ($antwort['abrechnung'] ?? false) === true ? '1' : '');
            if (Speicher::wert('bk_versicherung') !== (($antwort['versicherung'] ?? false) === true ? '1' : '')) Speicher::setzen('bk_versicherung', ($antwort['versicherung'] ?? false) === true ? '1' : '');
            // Feste Links: Eingänge ohne Patient ablegen; fehlt dort noch ein Bogen, gleich noch eine Runde
            $festeOffen = FesteLinks::standMerken($antwort['feste'] ?? null, $feste);
            $fl = FesteLinks::uebernehmen($k, $antwort['feste_antworten'] ?? null);
            $festeQuittung = $fl['quittung'];
            Speicher::setzen('feste_quittung', (string)json_encode($festeQuittung));
            $neu += $fl['neu'];
            $verworfen += $fl['verworfen'];
            $festeOffen = $festeOffen || $festeQuittung || (!$fl['voll'] && ($antwort['feste_mehr'] ?? false) === true);
            Tablets::erledigt($post['bis']);
            $nachKoppeln = Tablets::standMerken($k, $antwort['tablets'] ?? null, $tablets) || ($koppelnNeu && array_filter(Tablets::liste(), Tablets::wartet(...)));
            // Die Bewertung ist Nebensache: Was dort schiefgeht, hält die Antworten der Patienten nie auf.
            try {
                Bewertung::melden($k);
                $bwQuittung = Bewertung::uebernehmen($k, $antwort['bewertungen'] ?? null, $bwQuittung)['quittung'];
                Speicher::setzen('bw_quittung', (string)json_encode($bwQuittung));
                Bewertung::meldenQm();
            } catch (\Throwable $x) {
                $bwQuittung = [];
                error_log('Fragebogen, Bewertung: ' . get_class($x));
            }
            // Wurde das Geburtsdatum während der Übertragung geändert, bleibt sie „neu“: Dort liegt noch das Paket mit dem alten Datum.
            foreach ($gebHoch as $id => $geb) $pdo->prepare('UPDATE einladungen SET status = \'offen\', geaendert = ? WHERE id = ? AND status = \'neu\' AND geburtsdatum = ?')->execute([time(), $id, $geb]);
            foreach ($weg as $w) $pdo->prepare('UPDATE einladungen SET weg_offen = 0 WHERE id = ?')->execute([$w]);
            foreach (is_array($antwort['antworten'] ?? null) ? array_slice($antwort['antworten'], 0, 100) : [] as $a) {
                $id = is_array($a) && is_string($a['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{22}$/D', $a['id']) ? $a['id'] : null;
                if ($id === null) continue;
                $e = self::eins($id);
                try {
                    // Auch abgelaufene Einladungen: Der Briefkasten nimmt nur bis zum Ablauf an; war der Praxisserver danach eine
                    // Weile nicht erreichbar, liegt die rechtzeitig gesendete Antwort dort noch und darf nicht verloren gehen. „neu“: liegt schon dort und wartet auf ihre Änderung.
                    if (!$e || !in_array($e['status'], ['neu', 'offen', 'abgelaufen'], true) || $e['geheim'] === '') throw new \InvalidArgumentException('unbekannt');
                    $geheim = $k->entschluesseln($e['geheim'], 'einladung');
                    self::uebernehmen($k, $e, self::entschluesseln(is_array($a['paket'] ?? null) ? $a['paket'] : [], $geheim, $id), max(0, min(time(), (int)($a['zeit'] ?? time()))));
                    $neu++;
                } catch (\InvalidArgumentException) {
                    $verworfen++;          // unlesbar, verändert oder unbekannt: im Briefkasten löschen
                    if ($e) Anlagen::erledigt($e, time());
                } catch (\Throwable) {
                    continue;              // z. B. Modulschlüssel gerade nicht lesbar: liegen lassen
                }
                $quittung[] = $id;
                Speicher::setzen('quittung', (string)json_encode($quittung));
            }
            // Im Briefkasten fehlende offene Einladungen (z. B. Briefkasten neu eingerichtet) erneut hochladen, solange sie gelten.
            if (is_array($antwort['offen'] ?? null) && !($antwort['mehr'] ?? false)) {
                $dort = array_flip(array_filter($antwort['offen'], 'is_string'));
                $beantwortet = array_flip($quittung);
                foreach ($pdo->query('SELECT id FROM einladungen WHERE status = \'offen\'')->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                    if (!isset($dort[$id]) && !isset($beantwortet[$id])) $pdo->prepare('UPDATE einladungen SET status = \'neu\' WHERE id = ? AND ablauf > ?')->execute([$id, time()]);
                }
            }
            $nochNeu = (int)$pdo->query('SELECT COUNT(*) FROM einladungen WHERE status = \'neu\' AND ablauf > ' . time())->fetchColumn();
            // Zurückgehaltene zählen nur, wenn die eben gemeldete Fassung sie jetzt doch anzeigen kann (gleich noch eine Runde).
            foreach (array_keys($gesperrt) as $id) if (($x = self::eins($id)) !== null && ($sperre = self::zurueckhalten($x)) !== '') { $gesperrt[$id] = $sperre; $nochNeu--; } else unset($gesperrt[$id]);
            $nochNeu -= count($defekt);
            if (!($antwort['mehr'] ?? false) && !$quittung && $nochNeu === 0 && !$bwQuittung && !$festeOffen && !$nachKoppeln) break;
        }
        if ($gesperrt || $defekt) {
            $sperre = $gesperrt ? (string)reset($gesperrt) : 'Eine Einladung lässt sich nicht verschlüsseln. Bitte die wartende Einladung zurückziehen und neu schicken.';
            Postfach::festhalten(false, $sperre, $neu);
            return ['ok' => false, 'meldung' => $sperre, 'neu' => $neu, 'verworfen' => $verworfen];
        }
        Postfach::festhalten(true, '', $neu);
        return ['ok' => true, 'meldung' => '', 'neu' => $neu, 'verworfen' => $verworfen];
    }

    /** Zurückgezogene Einladungen nach so vielen Tagen löschen; eine kürzere Frist der Praxis für abgelaufene gilt auch hier. */
    public const ZURUECK_TAGE = 7;

    public static function zurueckTage(): int { return min(self::ZURUECK_TAGE, self::einstellungen()['abgelaufen_tage']); }

    /** Abgelaufene Einladungen markieren (Schlüssel löschen); nach den eingestellten Fristen ganz löschen. */
    public static function aufraeumen(?int $jetzt = null): void {
        $jetzt ??= time();
        $e = self::einstellungen();
        $pdo = Speicher::pdo();
        // Der Schlüssel bleibt noch SPAET: Eine vor dem Ablauf gesendete Antwort kann so lange im Briefkasten liegen.
        $pdo->prepare('UPDATE einladungen SET status = \'abgelaufen\', sms_hash = \'\', tablet = \'\', geaendert = ? WHERE status IN (\'neu\', \'offen\') AND ablauf < ?')->execute([$jetzt, $jetzt - 600]);
        $pdo->prepare('UPDATE einladungen SET geheim = \'\', anhang = \'\' WHERE status = \'abgelaufen\' AND geheim <> \'\' AND ablauf < ?')->execute([$jetzt - self::SPAET]);
        $pdo->prepare('DELETE FROM einladungen WHERE status = \'abgelegt\' AND daten = \'\' AND ' . Anlagen::FERTIG . ' AND ' . Warnzeichen::loeschbar($jetzt) . ' AND abgelegt < ?')->execute([$jetzt - $e['behalten_tage'] * 86400]);
        $pdo->prepare('DELETE FROM einladungen WHERE status = \'abgelaufen\' AND weg_offen = 0 AND geaendert < ?')->execute([$jetzt - $e['abgelaufen_tage'] * 86400]);
        // weg_offen = 1: Der Briefkasten hat das Löschen noch nicht bestätigt; so lange bleibt die Einladung stehen, sonst fehlte ihm der Auftrag dazu.
        $pdo->prepare('DELETE FROM einladungen WHERE status = \'zurueckgezogen\' AND weg_offen = 0 AND geaendert < ?')->execute([$jetzt - self::zurueckTage() * 86400]);
        Lehranmeldung::aufraeumen($jetzt);
        FesteLinks::aufraeumen($e['ohne_tage'], $jetzt);
        Daten::aufraeumen($jetzt);
        Datenschutz::aufraeumen($jetzt);
        Start::aufraeumen($pdo, $jetzt);
        $pdo->prepare('DELETE FROM starts WHERE bis < ?')->execute([$jetzt]);
        Anlagen::aufraeumen();
    }

    /** Für Seitenleiste und Startseite der Basis: ausgefüllte, noch nicht abgelegte Bögen; gestörter Abgleich. Ohne Namen. */
    public static function hinweise(string $base): array {
        $o = [];
        $pdo = Speicher::pdo();
        // Zuerst und rot („Jetzt wichtig“); nur die Zahl, kein Name. Diese Bögen zählen unten nicht noch einmal.
        $n = Warnzeichen::anzahl();
        if ($n > 0) $o[] = ['titel' => 'Fragebogen: ' . $n . ' mit Warnzeichen', 'text' => 'Bitte gleich einer Ärztin oder einem Arzt zeigen', 'marke' => 'Warnzeichen', 'stufe' => 'err', 'zahl' => $n, 'link' => $base . '/?warn=1', 'ton' => true, 'vorrang' => true];
        $n = (int)Speicher::pdo()->query('SELECT COUNT(*) FROM einladungen WHERE status = \'ausgefuellt\' AND archiviert = 0 AND vertretung = \'\' AND warn <> ' . Warnzeichen::OFFEN)->fetchColumn();
        if ($n > 0) $o[] = ['titel' => 'Fragebogen: ' . $n . ($n === 1 ? ' ausgefüllt' : ' ausgefüllt'), 'text' => 'Bitte ansehen und in T2med ablegen', 'marke' => 'neu', 'stufe' => 'warn', 'zahl' => $n,
            'link' => $base . '/?reiter=ausgefuellt', 'ton' => true];
        // Nur an abgelegten Bögen: An den anderen steht es beim Ansehen dabei
        $s = $pdo->query("SELECT a.einladung, COUNT(*) AS n FROM anlagen a JOIN einladungen e ON e.id = a.einladung WHERE a.stand IN ('neu', 'fehlt') AND e.status = 'abgelegt' GROUP BY a.einladung ORDER BY MIN(a.erstellt)")->fetchAll();
        $n = array_sum(array_map('intval', array_column($s, 'n')));
        if ($n > 0) $o[] = ['titel' => 'Fragebogen: ' . $n . ($n === 1 ? ' Dokument prüfen' : ' Dokumente prüfen'), 'text' => 'Vom Patienten hochgeladen, noch nicht in T2med', 'marke' => 'prüfen', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/?reiter=abgelegt&id=' . $s[0]['einladung'], 'ton' => true];
        $n = FesteLinks::anzahl(true);
        if ($n > 0) $o[] = ['titel' => 'Fragebogen: ' . $n . ' ohne Patient', 'text' => 'Über einen festen Link ausgefüllt – bitte zuordnen', 'marke' => 'zuordnen', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/?reiter=ohne', 'ton' => true];
        if (FesteLinks::anzahl() >= FesteLinks::OFFEN_MAX) $o[] = ['titel' => 'Fragebogen: „Ohne Patient“ ist voll', 'text' => 'Weitere Bögen über feste Links bleiben im Briefkasten und verfallen dort nach 30 Tagen. Bitte zuordnen oder löschen.',
            'marke' => 'voll', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/?reiter=ohne'];
        $kf = Uebertragung::offeneEntscheidungen();
        if ($kf > 0) $o[] = ['titel' => 'Fragebogen: neue Kontaktdaten', 'text' => 'Patient hat andere Telefonnummer oder E-Mail angegeben – in T2med übernehmen?', 'marke' => 'prüfen',
            'stufe' => 'warn', 'zahl' => $kf, 'link' => $base . '/?reiter=abgelegt'];
        $s = Postfach::stand();
        if (Postfach::eingerichtet() && $s && !$s['ok'] && time() - (int)$s['zeit'] < 3600) $o[] = ['titel' => 'Fragebogen: Briefkasten nicht erreichbar', 'text' => mb_substr((string)$s['meldung'], 0, 200),
            'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/einstellungen#briefkasten'];
        foreach (Postfach::eingerichtet() ? array_filter(Tablets::liste(), Tablets::mehrere(...)) : [] as $t) $o[] = ['titel' => 'Fragebogen: Tablet „' . $t['name'] . '“ prüfen', 'text' => 'Mehrere Geräte nutzen denselben Koppel-Code. Bitte neu koppeln',
            'marke' => 'Warnung', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/einstellungen?tablet=' . $t['id'] . '#tablets'];
        if (Umschlag::zuAlt()) $o[] = ['titel' => 'Fragebogen: Briefkasten aktualisieren', 'text' => Umschlag::HINWEIS, 'marke' => 'aktualisieren', 'stufe' => 'warn', 'zahl' => 1, 'link' => $base . '/einstellungen#briefkasten-neu'];
        if ($p = Pruefung::hinweis()) $o[] = ['titel' => 'Fragebogen: ' . $p['titel'], 'text' => $p['text'], 'marke' => $p['stufe'] === 'err' ? 'Warnung' : 'prüfen', 'stufe' => $p['stufe'], 'zahl' => 1, 'link' => $base . '/einstellungen#briefkasten'];
        return $o;
    }
}
