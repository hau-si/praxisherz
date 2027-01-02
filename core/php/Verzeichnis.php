<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Zentrales Telefon- und Patientenverzeichnis der Basis (Praxis → Verzeichnis; Wunsch des Nutzers 17.12.2026: Telefonbuch, Kontaktdaten und
 * Versandwunsch zentral statt in Telefon und Kasse). Patienten (aus der CSV-Liste der Patientensuche von T2med oder von Hand) und feste
 * Nummern (Apotheken, Labor …) mit Name, Geburtsdatum, Geschlecht, Telefonnummern, Handy, E-Mail, Wünschen für Rechnungen und Dokumente und der
 * Einwilligung in den Versand per E-Mail.
 *
 * Gespeichert in /var/lib/praxisherz/patienten/patienten.sqlite (Besitzer ph-core, Gruppe ph-patienten, 0640; Journal, kein WAL): Module mit
 * der Verbindung „patienten“ gehören zur Gruppe und lesen die Datei nur (PraxisherzPatienten der Modulhilfe, lib/anrufername.agi des Telefons).
 * Ändern dürfen nur die Basis (Seite, ph-core) und – über Meldungen im Ordner /var/spool/praxisherz/patienten – die Module (meldungen()).
 */
final class Verzeichnis {
    public const MAX_PATIENTEN = 200000;
    public const FASSUNG = 17;
    /** Kennung eines neuen Eintrags: höher als jede, die es gibt oder gab (meta rid_max, Auslöser patient_rid). */
    private const RID_NEU = "(SELECT MAX(COALESCE((SELECT MAX(rid) FROM patienten), 0), COALESCE((SELECT CAST(v AS INTEGER) FROM meta WHERE k = 'rid_max'), 0)) + 1)";
    /** Wünsche des Patienten: Rechnungen, Dokumente, Passwort der verschlüsselten E-Mail. */
    public const RECHNUNG = ['' => 'Nicht festgelegt', 'post' => 'Post', 'postdup' => 'Post + Duplikat', 'mail' => 'E-Mail'];
    public const DOKUMENTE = ['' => 'Nicht festgelegt', 'nein' => 'Nur in der Praxis', 'mail' => 'Per E-Mail'];
    public const PASSWORT = ['' => 'Nicht festgelegt', 'sms' => 'Per SMS', 'geb' => 'Geburtsdatum'];
    /** Standardweg für Antworten (Fassung 17), je Patient und je festem Eintrag; '' = das Modul wählt nach dem, was hinterlegt ist. Er wählt nur vor und ersetzt keine Einwilligung. */
    public const ANTWORTWEG = ['patient' => ['' => 'Automatisch', 'sms' => 'SMS', 'mail' => 'E-Mail', 'telefon' => 'Anruf'],
        'fest' => ['' => 'Automatisch', 'kim' => 'KIM', 'fax' => 'Fax', 'mail' => 'E-Mail', 'telefon' => 'Anruf']];
    /** Einwilligung in den Versand per E-Mail: Stand und woher. Ohne Rückfrage versenden die Module nur mit „ja“ aus Fragebogen oder Signatur. */
    public const EINW = ['' => 'Keine', 'geschickt' => 'Fragebogen geschickt', 'ja' => 'Eingewilligt', 'nein' => 'Abgelehnt'];
    /** Merker der Basis, bis zu welchem Stand sie die Datei umgestellt hat; der Teil nach dem Punkt zählt nachgereichte Indizes (neueDb). */
    public const UMGESTELLT = self::FASSUNG . '.1';
    public const EINW_QUELLE = ['fragebogen' => 'Fragebogen', 'signatur' => 'Unterschrift am Pad', 'muendlich' => 'Mündlich', 'hand' => 'Von Hand', 'abbestellt' => 'Vom Patienten abbestellt'];
    /**
     * Die Einwilligungen des Patienten (Fassung 7, „abrechnung“ Fassung 9): Kennung => [Spalte des Stands (dazu _quelle, _zeit, _wer), Name, Feld der Meldung]. „email“ ist die
     * bisherige Einwilligung (einw), nur sie kennt den Stand „geschickt“. „abrechnung“ = Datenweitergabe und Abrechnung über die privatärztliche
     * Verrechnungsstelle samt Entbindung von der Schweigepflicht: nur bei Privatversicherten von Bedeutung (abrechnungGefragt) und nie mündlich.
     * Module lesen sie über einwilligungen().
     */
    public const EINW_ARTEN = ['email' => ['einw', 'Versand per E-Mail', 'einwilligung'], 'sms' => ['einw_sms', 'Nachrichten per SMS', 'einwilligung_sms'],
        'erinnerung' => ['einw_erinnerung', 'Erinnerungen', 'einwilligung_erinnerung'],
        'abrechnung' => ['einw_abrechnung', 'Abrechnung über PVS', 'einwilligung_abrechnung']];
    /** Versicherung (Fassung 7): nur von Hand oder durch eine ausdrückliche Meldung, nie aus Rechnungen geschlossen (die gibt es auch für gesetzlich Versicherte). */
    public const VERSICHERUNG = ['' => 'Nicht festgelegt', 'privat' => 'Privat', 'hzv' => 'HZV', 'gesetzlich' => 'Gesetzlich'];
    /** Gesetzlich versichert; „hzv“ = dazu in die Hausarztzentrierte Versorgung eingeschrieben. Module behandeln beides gleich. */
    public const KASSE = ['gesetzlich', 'hzv'];
    /** Listen aus T2med, die nur die Versicherung setzen (Verzeichnis::versListe): Name in der Oberfläche. */
    public const VERSLISTE = ['privat' => 'Privatpatienten', 'hzv' => 'HZV-Patienten'];
    /** Geschlecht (Fassung 9, Kennungen wie in FHIR): aus der Spalte der Liste aus T2med oder von Hand, nie aus Anrede oder Vornamen geraten. */
    public const GESCHLECHT = ['' => 'Unbekannt', 'female' => 'Weiblich', 'male' => 'Männlich', 'other' => 'Divers'];
    /** Patientendaten erneut prüfen nach so vielen Monaten (0 = nie). */
    public const PRUEFUNG_VORGABE = 12;
    public const PRUEFUNG_MAX = 60;
    /** Warum das Modul Fragebogen einen angeforderten Fragebogen zur Einwilligung nicht schicken konnte (anfrage_stand). */
    public const ANFRAGE_GRUND = ['adresse' => 'Keine E-Mail-Adresse und keine Handynummer', 'bogen' => 'Kein Bogen zur Einwilligung eingestellt (Fragebogen → Einstellungen → Einwilligung)',
        'versand' => 'Versand gescheitert (bitte prüfen: Einrichtung → Verbindungen → E-Mail und Einrichtung → Verbindungen → SMS)', 'daten' => 'Name oder Geburtsdatum fehlt',
        'fremd' => 'Die eingetragene Adresse oder Nummer gehört nicht dem Patienten'];
    /** Ordner des Verzeichnisses (Tests setzen ihn). */
    public static string $ordner = '/var/lib/praxisherz/patienten';
    /** Ordner der Meldungen der Module (Tests setzen ihn). */
    public static string $meldungen = '/var/spool/praxisherz/patienten';
    /** Liste aus T2med (CSV) höchstens so groß (80 000 Patienten sind etwa 40 MB). */
    public const IMPORT_MAX = 64_000_000;
    /** Die Liste kommt in Teilen dieser Größe an; die Basis nimmt Anfragen bis 1 MB an. */
    public const TEIL_MAX = 750_000;
    /** Eine hochgeladene, noch nicht eingelesene Liste wird nach dieser Zeit gelöscht. */
    public const IMPORT_FRIST = 3600;
    public const MAX_TELEFONE = 8;
    /** Feste Einträge: Bereiche je Einrichtung (z. B. Wohnbereiche eines Pflegeheims), kleine Symbole (Namen aus der Symboltabelle der Basis). */
    public const MAX_BEREICHE = 30;
    public const SYMBOLE = ['' => 'Ohne', 'arztpraxis' => 'Arztpraxis', 'krankenhaus' => 'Krankenhaus', 'apotheke' => 'Apotheke', 'pflegeheim' => 'Altenpflegeheim', 'labor' => 'Labor',
        'pflegedienst' => 'Pflegedienst', 'sanitaetshaus' => 'Sanitätshaus', 'physiotherapie' => 'Physiotherapie', 'person' => 'Person'];
    /** Vorschläge für die Fachrichtung einer Arztpraxis (freie Eingabe bleibt möglich); dieselben Namen liefert die Suche im KIM-Verzeichnis (kim_suche.py FACH). */
    public const FACH = ['Allgemeinmedizin', 'Anästhesiologie', 'Arbeitsmedizin', 'Augenheilkunde', 'Chirurgie', 'Frauenheilkunde', 'Gastroenterologie', 'Hals-Nasen-Ohrenheilkunde', 'Haut- und Geschlechtskrankheiten',
        'Innere Medizin', 'Kardiologie', 'Kinder- und Jugendmedizin', 'Labormedizin', 'Nephrologie', 'Neurologie', 'Nuklearmedizin', 'Onkologie', 'Orthopädie', 'Pathologie', 'Pneumologie', 'Psychiatrie', 'Psychotherapie',
        'Radiologie', 'Rheumatologie', 'Urologie', 'Zahnmedizin'];
    /** Ärztinnen und Ärzte einer Praxis: je Zeile einer, auf Wunsch mit Fachrichtung nach einem Komma. */
    public const MAX_AERZTE = 30;
    /** Zeichen für Bereiche (Stockwerke): werden als kleine runde Marke mit dem Text gezeigt, nicht als Bild. */
    public const ZIFFERN = ['UG', 'EG', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /** Gültiges Symbol eines festen Eintrags oder Bereichs ('' = keins): Name aus SYMBOLE oder Zeichen aus ZIFFERN. */
    public static function symbol(mixed $v): string {
        $v = is_string($v) ? $v : '';
        return isset(self::SYMBOLE[$v]) || in_array($v, self::ZIFFERN, true) ? $v : '';
    }

    private static function ordner(): string {
        $d = self::$ordner;
        if (!is_dir($d)) @mkdir($d, 0750, true);
        return $d;
    }

    public static function datei(): string { return self::ordner() . '/patienten.sqlite'; }

    // ---- Einstellungen -------------------------------------------------------------------------------------------
    /** Ortsvorwahl der Praxis (für Nummern ohne Vorwahl); steht in der Datei, damit auch die Module sie lesen. */
    public static function einstellungen(): array {
        $db = self::db();
        $vw = $db ? (string)$db->query("SELECT v FROM meta WHERE k = 'ortsvorwahl'")->fetchColumn() : '';
        return ['ortsvorwahl' => preg_match('/^0[1-9][0-9]{1,5}$/D', $vw) ? $vw : ''];
    }

    /**
     * Regeln für das erneute Einlesen der Liste aus T2med (Einstellungen, nur Admin): abweichend = Vorwahl für Patienten, die hier von Hand
     * geändert wurden und in T2med anders sind (fragen = jedes Mal wählen); fehlende = Patienten, die in der neuen Liste fehlen;
     * kontakt = E-Mail-Adressen, die in Praxisherz eingetragen wurden (von Hand, Fragebogen, Signatur …): eigen = bleiben, T2med füllt
     * nur Lücken; t2med = eine Adresse aus T2med ersetzt sie. Eine leere Adresse in T2med löscht nie eine in Praxisherz eingetragene.
     */
    public const REGELN = [
        'abweichend' => ['fragen' => 'Jedes Mal fragen', 't2med' => 'T2med übernehmen', 'hand' => 'Meine Fassung behalten', 'beide' => 'Zusammenführen'],
        'fehlende' => ['behalten' => 'Im Verzeichnis behalten', 'entfernen' => 'Aus dem Verzeichnis entfernen'],
        'kontakt' => ['eigen' => 'In Praxisherz eingetragene Adresse behalten', 't2med' => 'Adresse aus T2med übernehmen'],
    ];

    public static function regeln(): array {
        $db = self::db();
        $r = $db ? json_decode((string)$db->query("SELECT v FROM meta WHERE k = 'regeln'")->fetchColumn(), true) : null;
        $o = [];
        foreach (self::REGELN as $k => $werte) $o[$k] = is_array($r) && isset($werte[$r[$k] ?? '']) ? (string)$r[$k] : array_key_first($werte);
        return $o;
    }

    public static function regelnSpeichern(array $p): void {
        $neu = [];
        foreach (self::REGELN as $k => $werte) {
            if (!isset($werte[(string)($p[$k] ?? '')])) throw new \InvalidArgumentException('Bitte zu jeder Regel eine Wahl treffen.');
            $neu[$k] = (string)$p[$k];
        }
        self::schreiben()->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['regeln', (string)json_encode($neu)]);
        self::vorschauVerwerfen();
    }

    /** Voreinstellung der Praxis für Antworten an Patienten ohne eigenen Weg; '' = das Programm wählt. */
    public static function antwortVorgabe(): string {
        $db = self::db();
        $w = $db ? (string)$db->query("SELECT v FROM meta WHERE k = 'antwortweg'")->fetchColumn() : '';
        return isset(self::ANTWORTWEG['patient'][$w]) ? $w : '';
    }

    public static function antwortVorgabeSpeichern(mixed $w): void {
        if (!is_string($w) || !isset(self::ANTWORTWEG['patient'][$w])) throw new \InvalidArgumentException('Ungültige Auswahl.');
        if ($w !== self::antwortVorgabe()) self::schreiben()->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['antwortweg', $w]);
    }

    public static function einstellungenSpeichern(array $p): void {
        $vw = preg_replace('/\D/', '', (string)($p['ortsvorwahl'] ?? '')) ?? '';
        if ($vw !== '' && !preg_match('/^0[1-9][0-9]{1,5}$/D', $vw)) throw new \InvalidArgumentException('Ortsvorwahl: mit 0 beginnen, z. B. 030 oder 02331.');
        $db = self::schreiben();
        $alt = self::einstellungen()['ortsvorwahl'];
        $db->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['ortsvorwahl', $vw]);
        // Nummern ohne Vorwahl neu verschlüsseln, wenn sich die Ortsvorwahl ändert
        if ($alt !== $vw) {
            $db->beginTransaction();
            $neu = $db->prepare('UPDATE telefone SET schluessel = ? WHERE rowid = ?');
            foreach ($db->query('SELECT rowid AS r, original FROM telefone')->fetchAll() as $t) $neu->execute([self::schluessel((string)$t['original'], $vw) ?? '', $t['r']]);
            $neu = $db->prepare('UPDATE auskunft SET schluessel = ? WHERE aid = ?');
            foreach ($db->query("SELECT aid, telefon FROM auskunft WHERE telefon <> ''")->fetchAll() as $t) $neu->execute([self::schluessel((string)$t['telefon'], $vw) ?? '', $t['aid']]);
            $db->commit();
        }
    }

    // ---- Nummern ---------------------------------------------------------------------------------------------------
    /**
     * Einheitlicher Schlüssel einer Telefonnummer (wie kienzlefon-t2med Phone::key, gleich in lib/anrufername.agi): Ziffern ohne +,
     * deutsch mit 49. 030 1234567, +49 30 1234567, 0049…, 49301234567 und „+49 (0)30 …“ ergeben 49301234567. Ohne Vorwahl nur mit
     * eingestellter Ortsvorwahl. null, wenn sich nichts Eindeutiges ergibt.
     */
    public static function schluessel(string $roh, string $ortsvorwahl = ''): ?string {
        $s = trim(str_ireplace(['tel:', '(0)'], '', $roh));
        if (!preg_match('/^\+?[0-9 ()\/.-]{3,40}$/D', $s)) return null;
        $plus = str_starts_with($s, '+');
        $d = preg_replace('/\D/', '', $s) ?? '';
        $k = match (true) {
            $plus => $d,
            str_starts_with($d, '00') => substr($d, 2),
            str_starts_with($d, '0') => '49' . substr($d, 1),
            str_starts_with($d, '49') && strlen($d) >= 10 => $d,
            $ortsvorwahl !== '' && strlen($d) >= 3 && strlen($d) <= 9 => '49' . substr($ortsvorwahl, 1) . $d,
            default => '',
        };
        return preg_match('/^[1-9][0-9]{5,14}$/D', $k) ? $k : null;
    }

    /** Anzeige: 49301234567 → 030 1234567, sonst +… */
    public static function anzeige(string $schluessel): string { return str_starts_with($schluessel, '49') ? '0' . substr($schluessel, 2) : '+' . $schluessel; }

    public static function suchname(string $vorname, string $nachname): string {
        $s = mb_strtolower($vorname . ' ' . $nachname);
        return strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a']);
    }

    /** Woran die Suche einen festen Eintrag findet: Name, Art, Fachrichtung und die Ärzte. */
    private static function festSuchname(string $name, string $symbol, string $fach, string $aerzte): string {
        return trim(self::suchname('', implode(' ', array_filter([$name, $symbol !== '' ? self::SYMBOLE[$symbol] ?? '' : '', $fach, str_replace("\n", ' ', $aerzte)], 'strlen'))));
    }

    /** Ärzte aus dem Formular: je Zeile einer, ohne Leerzeilen und Doppelte. */
    private static function aerzte(mixed $roh): string {
        $o = [];
        foreach (preg_split('/\R/u', is_string($roh) ? mb_scrub($roh, 'UTF-8') : '') ?: [] as $zeile) if (($z = self::text($zeile, 1000)) !== '') {
            if (mb_strlen($z) > 120) throw new \InvalidArgumentException('Ärztinnen und Ärzte: bitte je Zeile nur einen Namen, höchstens 120 Zeichen.');
            $o[mb_strtolower($z)] = $z;
        }
        if (count($o) > self::MAX_AERZTE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_AERZTE . ' Ärztinnen und Ärzte je Praxis.');
        return implode("\n", $o);
    }

    private static function neueDb(string $datei): \PDO {
        $pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        $pdo->exec('CREATE TABLE IF NOT EXISTS patienten (rid INTEGER PRIMARY KEY, id TEXT NOT NULL UNIQUE, nummer TEXT NOT NULL, vorname TEXT NOT NULL, nachname TEXT NOT NULL, geburt TEXT NOT NULL, suchname TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS telefone (rid INTEGER NOT NULL, original TEXT NOT NULL, schluessel TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        self::schema($pdo);
        // Nachgereichte Indizes (keine neue FASSUNG: Lesen geht auch ohne sie): Patient zur Patientennummer ohne führende Nullen und zur E-Mail-Adresse.
        $pdo->exec("CREATE INDEX IF NOT EXISTS patienten_nr0 ON patienten(ltrim(nummer, '0'))");
        $pdo->exec('CREATE INDEX IF NOT EXISTS patienten_email ON patienten(email)');
        // Geburtsdatum: Zuordnen über Name + Geburtsdatum (finden), etwa je offener Rechnung der Kasse. Bewusst kein Index auf art:
        // fast alle Einträge sind Patienten, SQLite nähme ihn sonst für jede Suche und würde langsamer.
        $pdo->exec('CREATE INDEX IF NOT EXISTS patienten_geburt ON patienten(geburt)');
        // Vertretungspatienten sind wenige: Die Auswertung liest ihre Angabe zur HZV bei jeder Anfrage
        $pdo->exec('CREATE INDEX IF NOT EXISTS patienten_vertretung ON patienten(vertretung) WHERE vertretung = 1');
        @chmod($datei, 0640);                                   // Gruppe ph-patienten: Module mit der Verbindung „patienten“ lesen
        return $pdo;
    }

    /**
     * Fassung 2 (Telefonbuch, Telefon beta.65): Einträge sind Patienten (art = patient; quelle t2med = aus einer Liste oder aus T2med
     * geladen, hand = hier angelegt) oder feste Nummern (art = fest, z. B. Apotheken; Name steht in nachname, dazu gruppe und notiz).
     * hand = 1: hier von Hand geändert; t2stand = Prüfsumme der zuletzt eingelesenen Fassung aus T2med (für die Rückfrage beim
     * erneuten Einlesen). Die Spalten kommen nur dazu: lib/anrufername.agi liest weiter patienten und telefone.
     * Fassung 3 (Telefon beta.109): E-Mail-Adresse des Patienten (aus der Liste von T2med oder von Hand).
     * Fassung 4 (Basis beta.358, zentral): Handy, Wünsche (rechnung, dokumente, passwort), Einwilligung (einw, einw_quelle, einw_zeit, einw_wer),
     * herkunft (JSON: Feld → [Quelle, Zeit]), geaendert, Tabelle verlauf (wer hat was geändert, ohne Inhalte). Journal statt WAL, damit die
     * Module die Datei nur lesend öffnen können.
     * Fassung 5 (Basis beta.359): anfrage = Zeit, zu der jemand den Fragebogen zur Einwilligung angefordert hat (0 = keine; das Modul Fragebogen
     * schickt ihn und meldet zurück), anfrage_stand = Grund, wenn es nicht ging (ANFRAGE_GRUND).
     * Fassung 6 (Basis beta.405, Wunsch des Nutzers 19.12.2026): feste Einträge mit kurz (Kurzname für die Benennung) und symbol; Tabelle
     * bereiche = Wege je Einrichtung: pos 0 = die Einrichtung selbst, pos ≥ 1 = Bereich (name, kurz, notiz), je Zeile telefon, fax, email, kim
     * (wie eingegeben). Die Tabelle telefone bleibt das Suchregister über die Nummer (Anrufername, Suche) und wird für feste Einträge aus den
     * Bereichen neu geschrieben (art = Bereich bzw. „Fax …“).
     * Fassung 7 (Wunsch des Nutzers 22.12.2026, „Daten prüfen“): Einwilligungen für SMS (einw_sms) und Erinnerungen (einw_erinnerung) je mit _quelle,
     * _zeit, _wer; geprueft = Zeit, zu der der Patient seine Daten zuletzt bestätigt hat, geprueft_quelle (fragebogen | signatur | hand); versicherung.
     * Fassung 8: Notizzettel. Fassung 9: geschlecht ('' | male | female | other) und die Einwilligung in die Abrechnung
     * über die Verrechnungsstelle (einw_abrechnung mit _quelle, _zeit, _wer).
     * Fassung 10 („Heim am Patienten“): anschrift (fester Eintrag und Patient, nur von Hand); am Patienten heim = rid des festen Eintrags, heim_bereich = bid
     * eines Bereichs dieses Heims (0 = nicht angegeben), zimmer. Nur Verweise: Namen, Nummern und Anschrift des Heims stehen allein an dessen Eintrag.
     * Fassung 11: Tabelle t2med_offen = neue Handynummer oder E-Mail, die in T2med noch fehlt (t2medOffen; stand '' offen | nein | erledigt).
     * Fassung 12 (Auskunftspersonen): Tabelle auskunft = wer Auskunft über den Patienten bekommen darf. Die Telefonnummern stehen bewusst nur dort, nie in telefone –
     * lib/anrufername.agi, Suche und Zuordnung hielten den Anrufer sonst für den Patienten. Die unterschriebenen PDFs liegen unter auskunft/<datei>.pdf.
     * Fassung 13 (Abgleich mit der Datensicherung von T2med): gestorben = Sterbedatum J-M-T, '' = lebt oder nicht bekannt.
     * Fassung 14 („nicht mehr bei uns“): weg = '' | hand (hier eingetragen) | pin (ein gewählter Pin in T2med) | beide.
     * Fassung 15 (Vertretungspatient): vertretung = 1, wer nur zur Vertretung kommt und zu einer anderen Praxis gehört. Nur von Hand, nie aus dem HZV-Stand in T2med.
     * Fassung 16 (HZV bei anderem Arzt): vertretung_hzv = '' (nichts angegeben) | nein | Vertrag aus HZV_VERTRAEGE; nur bei Vertretungspatienten;
     *            vertretung_hzv_ab = Quartal der Angabe (J-Q). Wann sie vor dem Stand aus T2med gilt, sagt Symbole::handZaehlt.
     * Fassung 17 (Standardweg beim Antworten): antwortweg = '' (automatisch) oder ein Weg aus ANTWORTWEG, je Patient und je festem Eintrag.
     */
    private static function schema(\PDO $pdo): void {
        $fertig = static fn(): bool => (int)$pdo->query('PRAGMA user_version')->fetchColumn() >= self::FASSUNG;
        if ($fertig()) return;
        // Nach dem Update öffnen Seiten und Dienste die Datei gleichzeitig: Umstellen darf nur einer, die anderen warten und finden sie fertig vor.
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if (!$fertig()) self::umstellen($pdo);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* SQLite hat schon zurückgenommen */ }
            throw $e;
        }
    }

    private static function umstellen(\PDO $pdo): void {
        $hat = static fn(string $tabelle): array => array_column($pdo->query("PRAGMA table_info($tabelle)")->fetchAll(), 'name');
        $p = $hat('patienten');
        foreach (['art' => "'patient'", 'quelle' => "'t2med'", 'hand' => '0', 'gruppe' => "''", 'notiz' => "''", 't2stand' => "''", 'email' => "''", 'handy' => "''", 'rechnung' => "''",
            'dokumente' => "''", 'passwort' => "''", 'einw' => "''", 'einw_quelle' => "''", 'einw_zeit' => '0', 'einw_wer' => "''", 'herkunft' => "''", 'geaendert' => '0', 'anfrage' => '0', 'anfrage_stand' => "''", 'kurz' => "''", 'symbol' => "''",
            'einw_sms' => "''", 'einw_sms_quelle' => "''", 'einw_sms_zeit' => '0', 'einw_sms_wer' => "''", 'einw_erinnerung' => "''", 'einw_erinnerung_quelle' => "''", 'einw_erinnerung_zeit' => '0',
            'einw_erinnerung_wer' => "''", 'geprueft' => '0', 'geprueft_quelle' => "''", 'versicherung' => "''", 'geschlecht' => "''",
            'einw_abrechnung' => "''", 'einw_abrechnung_quelle' => "''", 'einw_abrechnung_zeit' => '0', 'einw_abrechnung_wer' => "''",
            'anschrift' => "''", 'heim' => '0', 'heim_bereich' => '0', 'zimmer' => "''", 'gestorben' => "''", 'weg' => "''", 'vertretung' => '0', 'vertretung_hzv' => "''", 'vertretung_hzv_ab' => "''", 'antwortweg' => "''", 'fach' => "''", 'aerzte' => "''"] as $spalte => $vorgabe) {
            if (!in_array($spalte, $p, true)) $pdo->exec("ALTER TABLE patienten ADD COLUMN $spalte " . ($vorgabe === '0' ? 'INTEGER' : 'TEXT') . " NOT NULL DEFAULT $vorgabe");
        }
        $such = $pdo->prepare('UPDATE patienten SET suchname = ? WHERE rid = ?');       // Art, Fachrichtung und Ärzte sind suchbar
        foreach ($pdo->query("SELECT rid, nachname, symbol, fach, aerzte FROM patienten WHERE art = 'fest'")->fetchAll() as $z) $such->execute([self::festSuchname($z['nachname'], $z['symbol'], $z['fach'], $z['aerzte']), $z['rid']]);
        $pdo->exec('CREATE INDEX IF NOT EXISTS patienten_heim ON patienten(heim) WHERE heim > 0');
        $pdo->exec('CREATE TABLE IF NOT EXISTS verlauf (rid INTEGER NOT NULL, zeit INTEGER NOT NULL, wer TEXT NOT NULL, text TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS verlauf_rid ON verlauf(rid)');
        if (!in_array('art', $hat('telefone'), true)) $pdo->exec("ALTER TABLE telefone ADD COLUMN art TEXT NOT NULL DEFAULT ''");
        $imp = $hat('imp');
        foreach (['email', 'geschlecht'] as $sp) if ($imp && !in_array($sp, $imp, true)) $pdo->exec("ALTER TABLE imp ADD COLUMN $sp TEXT NOT NULL DEFAULT ''");
        $pdo->exec('CREATE INDEX IF NOT EXISTS telefone_schluessel ON telefone(schluessel)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS telefone_rid ON telefone(rid)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS patienten_nummer ON patienten(nummer)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS bereiche (bid INTEGER PRIMARY KEY, rid INTEGER NOT NULL, pos INTEGER NOT NULL, name TEXT NOT NULL DEFAULT '', kurz TEXT NOT NULL DEFAULT '', "
            . "telefon TEXT NOT NULL DEFAULT '', fax TEXT NOT NULL DEFAULT '', email TEXT NOT NULL DEFAULT '', kim TEXT NOT NULL DEFAULT '', notiz TEXT NOT NULL DEFAULT '', symbol TEXT NOT NULL DEFAULT '')");
        $pdo->exec('CREATE INDEX IF NOT EXISTS bereiche_rid ON bereiche(rid)');
        // Fassung 8: Notizzettel am Patienten. Der Auslöser nimmt Zettel und Verlauf auf jedem Weg mit (von Hand, alle, beim Einlesen entfernt) – sonst
        // stünden sie später bei einem neuen Patienten, der dieselbe Kennung bekommt.
        $pdo->exec("CREATE TABLE IF NOT EXISTS notizen (nid INTEGER PRIMARY KEY AUTOINCREMENT, rid INTEGER NOT NULL, zeit INTEGER NOT NULL, wer TEXT NOT NULL, text TEXT NOT NULL, sendung TEXT NOT NULL DEFAULT '')");
        $pdo->exec('CREATE INDEX IF NOT EXISTS notizen_rid ON notizen(rid)');
        // Fassung 12: Auskunftspersonen; derselbe Auslöser nimmt auch sie mit (die PDFs entfernt danach auskunftAufraeumen()).
        $pdo->exec("CREATE TABLE IF NOT EXISTS auskunft (aid INTEGER PRIMARY KEY AUTOINCREMENT, rid INTEGER NOT NULL, name TEXT NOT NULL, art TEXT NOT NULL, art_text TEXT NOT NULL DEFAULT '', telefon TEXT NOT NULL DEFAULT '', "
            . "schluessel TEXT NOT NULL DEFAULT '', umfang TEXT NOT NULL DEFAULT 'alles', notiz TEXT NOT NULL DEFAULT '', ab TEXT NOT NULL DEFAULT '', bis TEXT NOT NULL DEFAULT '', widerrufen TEXT NOT NULL DEFAULT '', "
            . "nachweis TEXT NOT NULL DEFAULT '', datei TEXT NOT NULL DEFAULT '', nachweis_zeit INTEGER NOT NULL DEFAULT 0, nachweis_fuer TEXT NOT NULL DEFAULT '', auftrag TEXT NOT NULL DEFAULT '', auftrag_zeit INTEGER NOT NULL DEFAULT 0, "
            . "auftrag_fuer TEXT NOT NULL DEFAULT '', sendung TEXT NOT NULL DEFAULT '', geaendert INTEGER NOT NULL DEFAULT 0)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS auskunft_rid ON auskunft(rid)');
        $pdo->exec("CREATE INDEX IF NOT EXISTS auskunft_schluessel ON auskunft(schluessel) WHERE schluessel <> ''");
        $pdo->exec('DROP TRIGGER IF EXISTS patient_weg');
        $pdo->exec('CREATE TRIGGER patient_weg AFTER DELETE ON patienten BEGIN DELETE FROM notizen WHERE rid = OLD.rid; DELETE FROM verlauf WHERE rid = OLD.rid; DELETE FROM auskunft WHERE rid = OLD.rid; END');
        // Eine Kennung wird nie wieder vergeben (RID_NEU): Offene Seiten, Verlauf und Lesezeichen des Browsers zeigten sonst auf eine andere Person.
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS patient_rid AFTER DELETE ON patienten WHEN OLD.rid > COALESCE((SELECT MAX(rid) FROM patienten), 0)
            BEGIN INSERT OR REPLACE INTO meta (k, v) VALUES ('rid_max', MAX(OLD.rid, COALESCE((SELECT CAST(v AS INTEGER) FROM meta WHERE k = 'rid_max'), 0))); END");
        // Fassung 11: gemeinsamer Merker „in T2med übernehmen?“ für alle Module
        $pdo->exec("CREATE TABLE IF NOT EXISTS t2med_offen (rid INTEGER NOT NULL, feld TEXT NOT NULL, wert TEXT NOT NULL, stand TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL, wer TEXT NOT NULL DEFAULT '', PRIMARY KEY (rid, feld, wert))");
        $pdo->exec('CREATE TRIGGER IF NOT EXISTS patient_t2med_weg AFTER DELETE ON patienten BEGIN DELETE FROM t2med_offen WHERE rid = OLD.rid; END');
        $pdo->exec('PRAGMA user_version = ' . self::FASSUNG);
    }

    private const LEER = ['name' => '', 'kurz' => '', 'telefon' => '', 'fax' => '', 'email' => '', 'kim' => '', 'notiz' => '', 'symbol' => ''];

    /** Wege eines festen Eintrags ersetzen (Zeile 0 = die Einrichtung) und das Suchregister telefone daraus neu schreiben. Vorhandene behalten ihre bid: Bewohner verweisen darauf. */
    private static function bereicheSchreiben(\PDO $db, int $rid, array $bereiche, ?string $vorwahl = null): void {
        $db->prepare('DELETE FROM bereiche WHERE rid = ?')->execute([$rid]);
        $st = $db->prepare('INSERT INTO bereiche (bid, rid, pos, name, kurz, telefon, fax, email, kim, notiz, symbol) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $bereiche = array_values($bereiche);
        uasort($bereiche, static fn(array $a, array $b): int => empty($a['bid']) <=> empty($b['bid']));      // vorhandene Kennungen zuerst, sonst bekäme ein neuer Bereich eine davon
        foreach ($bereiche as $pos => $b) $st->execute([$b['bid'] ?? null, $rid, $pos, $b['name'], $b['kurz'], $b['telefon'], $b['fax'], $b['email'], $b['kim'], $b['notiz'], $b['symbol'] ?? '']);
        self::registerSchreiben($db, $rid, $vorwahl);
    }

    private static function registerSchreiben(\PDO $db, int $rid, ?string $vorwahl = null): void {
        if ($vorwahl === null) {
            $v = $db->query("SELECT v FROM meta WHERE k = 'ortsvorwahl'")->fetchColumn();
            $vorwahl = is_string($v) ? $v : '';
        }
        $b = $db->prepare('SELECT name, kurz, telefon, fax FROM bereiche WHERE rid = ? ORDER BY pos, bid');
        $b->execute([$rid]);
        $nummern = [];
        foreach ($b->fetchAll() as $z) {
            $wie = $z['name'] !== '' ? $z['name'] : $z['kurz'];
            if ($z['telefon'] !== '') $nummern[preg_replace('/\D/', '', $z['telefon'])] ??= ['original' => $z['telefon'], 'art' => mb_substr($wie, 0, 30)];
            if ($z['fax'] !== '') $nummern[preg_replace('/\D/', '', $z['fax'])] ??= ['original' => $z['fax'], 'art' => mb_substr(trim('Fax ' . $wie), 0, 30)];
        }
        self::nummernSchreiben($db, $rid, array_values($nummern), $vorwahl);
    }

    // ---- Lesen -------------------------------------------------------------------------------------------------
    private static ?\PDO $lesen = null;

    /** Module (PraxisherzPatienten der Modulhilfe): nur lesend öffnen, nie das Schema ändern, nie schreiben. */
    public static bool $nurLesen = false;

    /** Lässt sich das Verzeichnis gerade lesen? false: Datei fehlt, gesperrt oder nach einem Update noch nicht umgestellt – dann nie „Patient unbekannt“ daraus schließen. */
    public static function bereit(): bool { try { return self::db() !== null; } catch (\PDOException) { return false; } }

    private static function db(): ?\PDO {
        if (self::$lesen) return self::$lesen;
        if (!is_file(self::datei())) return null;
        if (self::$nurLesen) {
            $pdo = new \PDO('sqlite:' . self::datei(), null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY]);
            $pdo->exec('PRAGMA busy_timeout = 5000');
            // Eine nach einem Update noch nicht umgestellte Datei gilt als nicht bereit; die Basis stellt sie um.
            return (int)$pdo->query('PRAGMA user_version')->fetchColumn() >= self::FASSUNG ? self::$lesen = $pdo : null;
        }
        // Schreibend geöffnet (kein „sqlite:file:…?mode=ro“, das lehnt open_basedir ab): ältere Dateien bekommen hier die neuen Spalten.
        return self::$lesen = self::neueDb(self::datei());
    }

    /** Verbindung zum Schreiben; legt die Datei an, wenn es noch kein Telefonbuch gibt. */
    private static function schreiben(): \PDO {
        if (self::$nurLesen) throw new \LogicException('Das Verzeichnis ist hier nur lesbar (Änderungen über PraxisherzPatienten::melden).');
        return self::db() ?? (self::$lesen = self::neueDb(self::datei()));
    }

    public static function zuruecksetzen(): void { self::$lesen = null; self::$namen = []; self::$namenssuchen = 0; }

    /** Stand des Verzeichnisses: anzahl, zeit (0 = keins). */
    public static function stand(): array {
        $db = self::db();
        if (!$db) return ['anzahl' => 0, 'zeit' => 0, 'datei' => 0, 'begrenzt' => false, 'patienten' => 0, 'fest' => 0];
        $m = $db->query('SELECT k, v FROM meta')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $n = $db->query('SELECT art, COUNT(*) FROM patienten GROUP BY art')->fetchAll(\PDO::FETCH_KEY_PAIR);
        return ['anzahl' => (int)array_sum($n), 'zeit' => (int)($m['stand'] ?? 0), 'datei' => (int)($m['stand_datei'] ?? $m['stand'] ?? 0), 'begrenzt' => ($m['begrenzt'] ?? '0') === '1', 'patienten' => (int)($n['patient'] ?? 0), 'fest' => (int)($n['fest'] ?? 0)];
    }

    /** Alle Patienten löschen (Einstellungen); feste Nummern bleiben. */
    public static function loeschen(): void {
        self::importAbbrechen();
        $db = self::db();
        if (!$db) return;
        $db->beginTransaction();
        $db->exec("DELETE FROM telefone WHERE rid IN (SELECT rid FROM patienten WHERE art = 'patient')");
        $db->exec("DELETE FROM verlauf WHERE rid IN (SELECT rid FROM patienten WHERE art = 'patient')");
        $db->exec("DELETE FROM patienten WHERE art = 'patient'");
        $db->exec("DELETE FROM meta WHERE k IN ('stand', 'stand_datei', 'anzahl', 'begrenzt')");
        $db->commit();
        self::auskunftAufraeumen();
    }

    private static function mitTelefonen(array $zeilen): array {
        $db = self::db();
        $nummern = [];
        foreach (array_chunk(array_map(static fn($z): int => (int)$z['rid'], $zeilen), 500) as $teil) {   // je 500 Einträge eine Abfrage statt einer je Zeile
            foreach ($db->query('SELECT rid, original, art FROM telefone WHERE rid IN (' . implode(',', $teil) . ') ORDER BY rid, rowid')->fetchAll() as $t) $nummern[(int)$t['rid']][] = $t;
        }
        foreach ($zeilen as &$z) {
            $t = $nummern[(int)$z['rid']] ?? [];
            $z['telefone'] = array_column($t, 'original');
            $z['telefon_arten'] = array_map(fn($x) => (string)$x['art'], $t);   // gleiche Reihenfolge; „Fax …“ = Faxnummer eines festen Eintrags
            unset($z['suchname']);
        }
        return $zeilen;
    }

    /**
     * Suche: nur Ziffern (bis 12) = Patientennummer genau; sieht es nach Telefonnummer aus, auch über die Nummer; sonst müssen alle
     * Wörter im Namen vorkommen (Reihenfolge egal, ä = ae). Höchstens $max Treffer, nach Nachname sortiert.
     */
    public static function suchen(string $q, int $max = 30, string $art = ''): array {
        $db = self::db();
        $q = trim(mb_substr($q, 0, 100));
        if (!$db || $q === '') return [];
        $treffer = [];
        $digits = preg_replace('/\D/', '', $q) ?? '';
        if (preg_match('/^\+?[0-9 ()\/.-]+$/D', $q) && $digits !== '') {
            if (strlen($digits) <= 12 && ctype_digit(str_replace(' ', '', $q))) {
                $st = $db->prepare('SELECT * FROM patienten WHERE nummer = ?');
                $st->execute([$digits]);
                foreach ($st->fetchAll() as $z) $treffer[$z['rid']] = $z;
            }
            $k = self::schluessel($q, self::einstellungen()['ortsvorwahl']);
            if ($k !== null || strlen($digits) >= 5) {
                $st = $db->prepare("SELECT p.* FROM patienten p JOIN telefone t ON t.rid = p.rid WHERE t.schluessel = ? OR (? <> '' AND t.schluessel LIKE ?) LIMIT ?");
                $st->execute([$k ?? '', strlen($digits) >= 5 ? '1' : '', '%' . (str_starts_with($digits, '0') ? substr($digits, 1) : $digits), $max]);
                foreach ($st->fetchAll() as $z) $treffer[$z['rid']] = $z;
            }
        } else {
            $woerter = array_slice(array_filter(preg_split('/[\s,]+/u', self::suchname($q, '')) ?: [], fn($w) => $w !== ''), 0, 5);
            if (!$woerter) return [];
            $rids = self::namensRids($db, $woerter, $art);
            if ($rids === []) return [];
            if ($rids !== null) $st = $db->query('SELECT * FROM patienten WHERE rid IN (' . implode(',', $rids) . ') ORDER BY nachname, vorname LIMIT ' . (int)$max);
            else {
                $sql = 'SELECT * FROM patienten WHERE ' . ($art !== '' ? 'art = ? AND ' : '') . implode(' AND ', array_fill(0, count($woerter), "suchname LIKE ? ESCAPE '\\'")) . ' ORDER BY nachname, vorname LIMIT ' . (int)$max;
                $st = $db->prepare($sql);
                $st->execute([...($art !== '' ? [$art] : []), ...array_map(fn($w) => '%' . addcslashes($w, '%_\\') . '%', $woerter)]);
            }
            foreach ($st->fetchAll() as $z) $treffer[$z['rid']] = $z;
        }
        $liste = array_values($art === '' ? $treffer : array_filter($treffer, fn($z) => $z['art'] === $art));
        usort($liste, fn($a, $b) => [$a['nachname'], $a['vorname']] <=> [$b['nachname'], $b['vorname']]);
        return self::mitTelefonen(array_slice($liste, 0, $max));
    }

    /** Alle Suchnamen je Art als ein Text („Kennung<Tab>Suchname“ je Zeile), nur für die Dauer dieses Aufrufs und nur im Speicher. @var array<string,string> */
    private static array $namen = [];
    private static int $namenssuchen = 0;

    /**
     * Viele Namenssuchen in einem Aufruf (ein Modul ordnet nach einer Änderung im Verzeichnis alle Anliegen neu zu): ab der vierten in einem Text
     * nachsehen, statt jedes Mal alle Einträge der Datei zu lesen. Gleiche Treffer wie LIKE. null = wie sonst über die Datenbank suchen.
     * @param non-empty-list<string> $woerter @return list<int>|null
     */
    private static function namensRids(\PDO $db, array $woerter, string $art): ?array {
        if (!self::$nurLesen || $art === '' || ++self::$namenssuchen <= 3) return null;
        if (!isset(self::$namen[$art])) {
            $st = $db->prepare("SELECT group_concat(rid || char(9) || replace(suchname, char(10), ' '), char(10)) FROM patienten WHERE art = ?");
            $st->execute([$art]);
            self::$namen[$art] = "\n" . $st->fetchColumn() . "\n";
        }
        $text = self::$namen[$art];
        usort($woerter, static fn($a, $b) => strlen($b) <=> strlen($a));
        $rids = [];
        for ($pos = 0; ($pos = strpos($text, $woerter[0], $pos)) !== false; $pos = $ende) {
            $anfang = (int)strrpos($text, "\n", $pos - strlen($text)) + 1;
            $ende = (int)strpos($text, "\n", $pos);
            [$rid, $name] = explode("\t", substr($text, $anfang, $ende - $anfang), 2);
            foreach ($woerter as $w) if (!str_contains($name, $w)) continue 2;
            $rids[] = (int)$rid;
            if (count($rids) > 2000) return null;   // sehr häufiger Namensteil: die Datenbank sortiert und begrenzt selbst
        }
        return $rids;
    }

    /**
     * Patientenwahl der anderen Module (Bauteil der Basis, Praxisherz.patientWahl): nur Patienten, jedes Wort muss passen –
     * Ziffernfolge bis 12 Stellen = Patientennummer, TT.MM.JJJJ = Geburtsdatum, sonst Namensteil. Liefert nur Nummer, Namen,
     * Geburtsdatum und Geschlecht (keine Telefonnummern, keine festen Nummern). Ohne passenden Namensteil nur bei genauer Nummer oder genauem Datum.
     * @return list<array{nummer:string,vorname:string,nachname:string,geburt:string,geschlecht:string}>
     */
    public static function patientWahl(string $q, int $max = 10): array {
        $db = self::db();
        $q = trim(mb_substr($q, 0, 100));
        if (!$db || $q === '') return [];
        $wo = ["art = 'patient'"]; $werte = [];
        foreach (array_slice(preg_split('/[\s,]+/u', $q) ?: [], 0, 5) as $w) {
            if ($w === '') continue;
            if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $w, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) {
                $wo[] = 'geburt = ?'; $werte[] = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            } elseif (preg_match('/^\d{1,12}$/D', $w)) {
                $wo[] = '(nummer = ? OR nummer = ?)'; $werte[] = $w; $werte[] = ltrim($w, '0') !== '' ? ltrim($w, '0') : '0';
            } else {
                $n = self::suchname($w, '');
                $n = trim($n);
                if (mb_strlen($n) < 2) continue;
                $wo[] = "suchname LIKE ? ESCAPE '\\'"; $werte[] = '%' . addcslashes($n, '%_\\') . '%';
            }
        }
        if (count($wo) < 2) return [];
        $st = $db->prepare('SELECT rid, nummer, vorname, nachname, geburt, geschlecht FROM patienten WHERE ' . implode(' AND ', $wo) . ' ORDER BY nachname, vorname, geburt LIMIT ' . max(1, min(20, $max)));
        $st->execute($werte);
        return array_map(fn($z) => ['rid' => (int)$z['rid'], 'nummer' => (string)$z['nummer'], 'vorname' => (string)$z['vorname'], 'nachname' => (string)$z['nachname'], 'geburt' => (string)$z['geburt'], 'geschlecht' => (string)$z['geschlecht']], $st->fetchAll());
    }

    /** Patienten mit einem dieser Geburtstage (JJJJ-MM-TT). @return list<array{rid:int, nummer:string, vorname:string, nachname:string, geburt:string}> */
    public static function mitGeburt(array $tage): array {
        $db = self::db();
        $o = [];
        if ($db) foreach (array_chunk(array_slice(array_values(array_unique(array_filter($tage, static fn($t): bool => is_string($t) && preg_match('/^\d{4}-\d\d-\d\d$/D', $t) === 1))), 0, 2000), 200) as $teil) {
            $st = $db->prepare("SELECT rid, nummer, vorname, nachname, geburt FROM patienten WHERE art = 'patient' AND geburt IN (" . implode(',', array_fill(0, count($teil), '?')) . ')');
            $st->execute($teil);
            foreach ($st->fetchAll() as $z) $o[] = ['rid' => (int)$z['rid'], 'nummer' => (string)$z['nummer'], 'vorname' => (string)$z['vorname'], 'nachname' => (string)$z['nachname'], 'geburt' => (string)$z['geburt']];
        }
        return $o;
    }

    /** Patient mit dieser Patientennummer (mit oder ohne führende Nullen) samt Telefonnummern; null, wenn keiner oder mehrere. */
    public static function nachPatientennummer(string $nr): ?array {
        $db = self::db();
        $nr = ltrim(trim($nr), '0');
        if (!$db || !preg_match('/^[1-9][0-9]{0,11}$/D', $nr)) return null;
        $st = $db->prepare("SELECT rid FROM patienten WHERE art = 'patient' AND (nummer = ? OR ltrim(nummer, '0') = ?) LIMIT 2");
        $st->execute([$nr, $nr]);
        $rids = $st->fetchAll(\PDO::FETCH_COLUMN);
        return count($rids) === 1 ? self::eintrag((int)$rids[0]) : null;
    }

    /** Patient zu einer Anrufernummer; null, wenn keiner oder mehrere verschiedene. */
    public static function nachNummer(string $nummer): ?array {
        $db = self::db();
        $k = $db ? self::schluessel($nummer, self::einstellungen()['ortsvorwahl']) : null;
        if ($k === null) return null;
        $st = $db->prepare('SELECT DISTINCT p.* FROM patienten p JOIN telefone t ON t.rid = p.rid WHERE t.schluessel = ? LIMIT 3');
        $st->execute([$k]);
        $z = $st->fetchAll();
        return count($z) === 1 ? self::mitTelefonen($z)[0] : null;
    }

    /** Alle Einträge zu einer Nummer (gemeinsame Festnetznummern ergeben mehrere Treffer). */
    public static function alleNachNummer(string $nummer, int $max = 10): array {
        $db = self::db();
        $k = $db ? self::schluessel($nummer, self::einstellungen()['ortsvorwahl']) : null;
        if ($k === null) return [];
        $st = $db->prepare('SELECT DISTINCT p.* FROM patienten p JOIN telefone t ON t.rid = p.rid WHERE t.schluessel = ? ORDER BY p.nachname, p.vorname LIMIT ' . max(1, min(50, $max)));
        $st->execute([$k]);
        return self::mitTelefonen($st->fetchAll());
    }

    /** Patienten mit dieser E-Mail-Adresse (für E-Mail-Anliegen: nur ein Vorschlag – eine Absenderadresse lässt sich fälschen). */
    public static function nachEmail(string $mail, int $max = 5): array {
        $db = self::db();
        $mail = self::email($mail);
        if (!$db || $mail === '') return [];
        $st = $db->prepare("SELECT * FROM patienten WHERE art = 'patient' AND email = ? ORDER BY nachname, vorname LIMIT " . max(1, min(20, $max)));
        $st->execute([$mail]);
        return self::mitTelefonen($st->fetchAll());
    }

    /** Geburtsdatum aus der Spracherkennung („12.05.1985“, „12. Mai 1985“, „1985-05-12“) als JJJJ-MM-TT, sonst ''. */
    public static function datum(string $text): string {
        $t = mb_strtolower(trim($text));
        $monate = ['januar' => 1, 'jänner' => 1, 'februar' => 2, 'märz' => 3, 'maerz' => 3, 'april' => 4, 'mai' => 5, 'juni' => 6, 'juli' => 7, 'august' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'dezember' => 12];
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $t, $m)) [$j, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/', $t, $m)) [$d, $mo, $j] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/(\d{1,2})\.?\s+([a-zäöü]+)\s+(\d{4})/u', $t, $m) && isset($monate[$m[2]])) [$d, $mo, $j] = [(int)$m[1], $monate[$m[2]], (int)$m[3]];
        else return '';
        return checkdate($mo, $d, $j) ? sprintf('%04d-%02d-%02d', $j, $mo, $d) : '';
    }

    // ---- Ansehen und bearbeiten --------------------------------------------------------------------------
    /** Ein Eintrag mit seinen Nummern (`nummern` = [original, art]) oder null. */
    public static function eintrag(int $rid): ?array {
        $db = self::db();
        if (!$db) return null;
        $st = $db->prepare('SELECT * FROM patienten WHERE rid = ?');
        $st->execute([$rid]);
        $z = $st->fetch();
        if (!$z) return null;
        $t = $db->prepare('SELECT original, art FROM telefone WHERE rid = ? ORDER BY rowid');
        $t->execute([$rid]);
        $z['nummern'] = $t->fetchAll();
        $z['telefone'] = array_column($z['nummern'], 'original');
        unset($z['suchname']);
        if (($z['art'] ?? '') === 'fest') {
            $alle = self::bereicheVon([(int)$z['rid']])[(int)$z['rid']] ?? [];
            $z['wege'] = ($alle[0] ?? null) && (int)$alle[0]['pos'] === 0 ? array_shift($alle) : self::LEER;      // die Einrichtung selbst
            $z['bereiche'] = $alle;
        }
        return $z;
    }

    /** Wege fester Einträge je rid (Zeile mit pos 0 = die Einrichtung, danach die Bereiche). Ältere Datei ohne die Tabelle: leer. @param list<int> $rids */
    public static function bereicheVon(array $rids): array {
        $db = self::db();
        if (!$db || !$rids) return [];
        try {
            $o = [];
            foreach (array_chunk(array_map('intval', $rids), 400) as $teil) {
                foreach ($db->query('SELECT * FROM bereiche WHERE rid IN (' . implode(',', $teil) . ') ORDER BY rid, pos, bid')->fetchAll() as $b) $o[(int)$b['rid']][] = $b;
            }
            return $o;
        } catch (\PDOException) {
            return [];
        }
    }

    /** Name für die Benennung von Dokumenten: Kurzname der Einrichtung (sonst ihr Name), dahinter der Kurzname des Bereichs (sonst sein Name). */
    public static function benennung(array $eintrag, ?array $bereich = null): string {
        $haupt = trim((string)($eintrag['kurz'] ?? '')) !== '' ? (string)$eintrag['kurz'] : (string)($eintrag['nachname'] ?? $eintrag['name'] ?? '');
        $b = $bereich ? (trim((string)$bereich['kurz']) !== '' ? (string)$bereich['kurz'] : (string)$bereich['name']) : '';
        return trim($haupt . ' ' . $b);
    }

    /**
     * Alle Wege der festen Einträge als flache Liste (für Module: Empfänger beim Faxen, Absender eines Faxes, KIM-Adresse): je Zeile
     * rid, bid, name (Einrichtung), kurz, symbol, gruppe, bereich (Name des Bereichs, '' = Einrichtung selbst), bereich_kurz, bereich_symbol,
     * telefon, fax, email, kim, notiz, antwortweg (Standardweg der Einrichtung, ANTWORTWEG), fach (Fachrichtung), aerzte (je Zeile einer), benennung. $q: alle Wörter müssen in Name, Kurznamen,
     * Bereich, Gruppe, Art, Fachrichtung oder bei den Ärzten vorkommen; Ziffern suchen in den Nummern.
     */
    public static function festWege(string $q = '', int $max = 2000): array {
        $db = self::db();
        if (!$db) return [];
        try {
            $zeilen = $db->query("SELECT p.rid, p.id AS eid, p.nachname AS name, p.kurz, p.symbol, p.gruppe, p.antwortweg, p.fach, p.aerzte, b.bid, b.pos, b.name AS bereich, b.kurz AS bereich_kurz, b.symbol AS bereich_symbol, b.telefon, b.fax, b.email, b.kim, b.notiz "
                . "FROM patienten p JOIN bereiche b ON b.rid = p.rid WHERE p.art = 'fest' ORDER BY p.nachname COLLATE NOCASE, p.rid, b.pos, b.bid LIMIT 20000")->fetchAll();
        } catch (\PDOException) {
            return [];
        }
        $woerter = array_values(array_filter(preg_split('/\s+/', mb_strtolower(trim($q))) ?: [], fn($w) => $w !== ''));
        $o = [];
        foreach ($zeilen as $z) {
            if ($z['telefon'] === '' && $z['fax'] === '' && $z['email'] === '' && $z['kim'] === '') continue;
            $text = mb_strtolower($z['name'] . ' ' . $z['kurz'] . ' ' . $z['bereich'] . ' ' . $z['bereich_kurz'] . ' ' . $z['gruppe'] . ' ' . ($z['symbol'] !== '' ? self::SYMBOLE[$z['symbol']] ?? '' : '') . ' ' . $z['fach'] . ' ' . $z['aerzte']);
            $ziffern = preg_replace('/\D/', '', $z['telefon'] . ' ' . $z['fax']) ?? '';
            foreach ($woerter as $w) {
                $nur = preg_replace('/\D/', '', $w) ?? '';
                if (!str_contains($text, $w) && !($nur !== '' && strlen($nur) >= 3 && str_contains($ziffern, ltrim($nur, '0')))) continue 2;
            }
            $z['benennung'] = self::benennung($z, (int)$z['pos'] > 0 ? ['kurz' => $z['bereich_kurz'], 'name' => $z['bereich']] : null);
            $o[] = $z;
            if (count($o) >= $max) break;
        }
        return $o;
    }

    /** Weg eines festen Eintrags zu einer Nummer ($feld fax | telefon), z. B. der Absender eines empfangenen Faxes; null = unbekannt. */
    public static function festZurNummer(string $nummer, string $feld = 'fax'): ?array {
        $vw = self::einstellungen()['ortsvorwahl'];
        $k = self::schluessel($nummer, $vw);
        if ($k === null || !in_array($feld, ['fax', 'telefon'], true)) return null;
        foreach (self::festWege('', 20000) as $w) if ($w[$feld] !== '' && self::schluessel((string)$w[$feld], $vw) === $k) return $w;
        return null;
    }

    /**
     * Wer schreibt oder ruft da? Alle Wege des festen Eintrags, dem diese Telefonnummer, Faxnummer, E-Mail- oder KIM-Adresse gehört: eigene Wege des Bereichs,
     * was ihm fehlt, von der Einrichtung. null = unbekannt oder die Angabe gehört mehreren Einrichtungen (dann rät niemand).
     * @return ?array{rid:int, bid:int, name:string, telefon:string, fax:string, email:string, kim:string, antwortweg:string}
     */
    public static function antwortKontakt(string $kontakt): ?array {
        $mail = str_contains($kontakt, '@') ? self::email($kontakt) : null;
        $vw = self::einstellungen()['ortsvorwahl'];
        $wert = $mail ?? self::schluessel($kontakt, $vw);
        if ($wert === null || $wert === '') return null;
        $wege = self::festWege('', 20000);
        $passt = [];
        foreach ($wege as $w) {
            $da = $mail !== null ? in_array($mail, [self::email((string)$w['email']), self::email((string)$w['kim'])], true)
                : (($w['telefon'] !== '' && self::schluessel((string)$w['telefon'], $vw) === $wert) || ($w['fax'] !== '' && self::schluessel((string)$w['fax'], $vw) === $wert));
            if ($da) $passt[] = $w;
        }
        if (count(array_unique(array_column($passt, 'rid'))) !== 1) return null;
        $haupt = null;
        foreach ($wege as $w) if ((int)$w['rid'] === (int)$passt[0]['rid'] && (int)$w['pos'] === 0) $haupt = $w;
        // Teilen sich mehrere Bereiche die Angabe, ist es die Einrichtung selbst
        $b = count($passt) === 1 ? $passt[0] : $haupt;
        if (!$b) {          // die Einrichtung hat selbst keine Wege: nur, was die Bereiche gemeinsam haben
            $b = ['bid' => 0, 'pos' => 0] + $passt[0];
            foreach (['telefon', 'fax', 'email', 'kim'] as $f) if (count(array_unique(array_column($passt, $f))) > 1) $b[$f] = '';
        }
        $o = ['rid' => (int)$b['rid'], 'bid' => (int)$b['bid'], 'name' => self::wegName($b), 'antwortweg' => (string)$b['antwortweg']];
        foreach (['telefon', 'fax', 'email', 'kim'] as $f) $o[$f] = (string)($b[$f] !== '' ? $b[$f] : ($haupt[$f] ?? ''));
        return $o;
    }

    // ---- KIM-Verzeichnis (KimSuche): Adressen übernehmen ----------------------------------------------------------
    /** Wo stehen diese KIM-Adressen schon? Adresse (klein) → {rid, bid, name}. @param list<string> $adressen @return array<string, array{rid:int, bid:int, name:string}> */
    public static function kimEingetragen(array $adressen): array {
        $gesucht = array_fill_keys(array_map(mb_strtolower(...), $adressen), true);
        $o = [];
        if ($gesucht) foreach (self::festWege('', 20000) as $w) {
            $k = mb_strtolower((string)$w['kim']);
            if ($k !== '' && isset($gesucht[$k])) $o[$k] ??= ['rid' => (int)$w['rid'], 'bid' => (int)$w['bid'], 'name' => self::wegName($w)];
        }
        return $o;
    }

    /** Kennung und Name eines Ziels ($bid = 0: die Einrichtung selbst). @return array{rid:int, bid:int, name:string}|array{} */
    public static function wegVon(int $rid, int $bid): array {
        foreach (self::bereicheVon([$rid])[$rid] ?? [] as $b) if ($bid > 0 ? (int)$b['bid'] === $bid : (int)$b['pos'] === 0) {
            return ['rid' => $rid, 'bid' => (int)$b['bid'], 'name' => self::wegName(['name' => (string)(self::eintrag($rid)['nachname'] ?? ''), 'pos' => $b['pos'], 'bereich' => $b['name']])];
        }
        return [];
    }

    /** Symbol zu einem Treffer des KIM-Verzeichnisses, nur wenn die Angabe dort eindeutig ist ('' = keins). */
    public static function kimSymbol(array $t): string {
        if (($t['art'] ?? '') === 'person') return 'person';
        return ['Arztpraxis' => 'arztpraxis', 'Krankenhaus' => 'krankenhaus', 'Apotheke' => 'apotheke', 'Physiotherapie' => 'physiotherapie'][(string)($t['beruf'] ?? '') ?: (string)($t['fach'] ?? '')] ?? '';
    }

    private static function wegName(array $w): string { return trim($w['name'] . ((int)$w['pos'] > 0 && $w['bereich'] !== '' ? ' · ' . $w['bereich'] : '')); }

    /**
     * KIM-Adresse an einen festen Eintrag ($bid = 0: die Einrichtung selbst) oder Bereich setzen. Steht dort schon eine andere, geht es nur, wenn $vorher genau sie nennt
     * (der Mensch hat sie gesehen und das Ersetzen bestätigt). Liefert leer = gesetzt (auch: stand schon so da) oder die Adresse, die dort jetzt steht.
     */
    public static function kimSetzen(int $rid, int $bid, string $kim, ?string $vorher, string $wer): string {
        $kim = self::email($kim);
        if ($kim === '') throw new \InvalidArgumentException('Die KIM-Adresse sieht nicht gültig aus.');
        $da = self::kimEingetragen([$kim])[mb_strtolower($kim)] ?? null;
        if ($da && $da['rid'] !== $rid) throw new \InvalidArgumentException('Diese KIM-Adresse steht schon bei „' . $da['name'] . '“.');
        $db = self::schreiben();
        $db->exec('BEGIN IMMEDIATE');
        try {
            $st = $db->prepare("SELECT b.bid, b.pos, b.kim FROM bereiche b JOIN patienten p ON p.rid = b.rid WHERE b.rid = ? AND p.art = 'fest' AND " . ($bid > 0 ? 'b.bid = ?' : 'b.pos = 0'));
            $st->execute($bid > 0 ? [$rid, $bid] : [$rid]);
            $b = $st->fetch();
            if (!$b) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
            $alt = (string)$b['kim'];
            if (mb_strtolower($alt) === mb_strtolower($kim)) { $db->exec('COMMIT'); return ''; }
            if ($alt !== '' && $alt !== $vorher) { $db->exec('COMMIT'); return $alt; }
            $db->prepare('UPDATE bereiche SET kim = ? WHERE bid = ?')->execute([$kim, (int)$b['bid']]);
            $db->prepare('UPDATE patienten SET geaendert = ? WHERE rid = ?')->execute([time(), $rid]);
            self::vermerk($db, $rid, $wer, 'KIM-Adresse ' . ((int)$b['pos'] > 0 ? 'eines Bereichs ' : '') . ($alt === '' ? 'ergänzt' : 'geändert') . ' (KIM-Verzeichnis)');
            $db->exec('COMMIT');
        } catch (\Throwable $e) {
            try { $db->exec('ROLLBACK'); } catch (\PDOException) { /* schon beendet */ }
            throw $e;
        }
        return '';
    }

    /**
     * Neuer fester Eintrag aus dem KIM-Verzeichnis: name, anschrift, symbol, kim (aus dem Treffer) und bekannte Angaben telefon, fax, email. Steht die KIM-Adresse, eine der Angaben oder
     * derselbe Name schon an einem festen Eintrag, entsteht kein zweiter: stand = gibt (die KIM-Adresse steht dort) | aehnlich (grund = was gleich ist; dort eintragen oder mit $trotzdem neu).
     * Angaben, die einem Patienten gehören, kommen nicht mit; ohne nennt sie.
     * @return array{stand:string, rid:int, bid:int, name:string, grund?:string, ohne?:list<string>}
     */
    public static function kimAnlegen(array $a, bool $trotzdem, string $wer): array {
        $worte = ['telefon' => 'Telefonnummer', 'fax' => 'Faxnummer', 'email' => 'E-Mail-Adresse'];
        $w = self::wegePruefen(['telefon' => $a['telefon'] ?? '', 'fax' => $a['fax'] ?? '', 'email' => $a['email'] ?? '', 'kim' => $a['kim'] ?? ''], false);
        $name = self::text($a['name'] ?? '', 80);
        if ($w['kim'] === '' || $name === '') throw new \InvalidArgumentException('Dieser Treffer lässt sich nicht übernehmen.');
        self::schreiben();          // legt Ordner und Datei an, wenn es noch kein Verzeichnis gibt
        // Zwei Klicks oder zwei PCs zugleich: Nachsehen und Anlegen gehören zusammen
        $sperre = fopen(self::ordner() . '/kim-anlegen.lock', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX)) throw new \RuntimeException('Das Verzeichnis ist gerade gesperrt.');
        try {
            if ($da = self::kimEingetragen([$w['kim']])[mb_strtolower($w['kim'])] ?? null) return ['stand' => 'gibt'] + $da;
            if (!$trotzdem) {
                foreach (array_keys($worte) as $feld) if ($w[$feld] !== '' && ($da = self::antwortKontakt($w[$feld]))) return ['stand' => 'aehnlich', 'grund' => $worte[$feld], 'rid' => $da['rid'], 'bid' => $da['bid'], 'name' => $da['name']];
                foreach (self::schreiben()->query("SELECT rid, nachname FROM patienten WHERE art = 'fest'")->fetchAll() as $x) if (mb_strtolower((string)$x['nachname']) === mb_strtolower($name)) return ['stand' => 'aehnlich', 'grund' => 'Name', 'rid' => (int)$x['rid'], 'bid' => 0, 'name' => (string)$x['nachname']];
            }
            $ohne = [];
            foreach ($worte as $feld => $wort) if ($w[$feld] !== '' && ($feld === 'email' ? self::nachEmail($w[$feld], 1) : array_filter(self::alleNachNummer($w[$feld]), static fn(array $x): bool => $x['art'] === 'patient'))) {
                $w[$feld] = ''; $ohne[] = $wort;
            }
            $rid = self::speichern(0, ['name' => $name, 'symbol' => $a['symbol'] ?? '', 'fach' => in_array($a['fach'] ?? '', self::FACH, true) ? $a['fach'] : '', 'anschrift' => $a['anschrift'] ?? '', 'telefon' => $w['telefon'], 'fax' => $w['fax'], 'email_fest' => $w['email'], 'kim' => $w['kim']], 'fest', $wer);
            return ['stand' => 'neu', 'rid' => $rid, 'bid' => (int)(self::eintrag($rid)['wege']['bid'] ?? 0), 'name' => $name, 'ohne' => $ohne];
        } finally {
            flock($sperre, LOCK_UN); fclose($sperre);
        }
    }

    /**
     * Gehört diese Nummer oder E-Mail-Adresse nicht (nur) dem Patienten? null = seine eigene oder unbekannt. Einzige Regel für alle Wege hinaus:
     * fest = Heim, Pflegedienst …, auch wenn sie als seine eigene eingetragen ist: nie von selbst, von Hand nur nach einer Rückfrage.
     * Sonst eine Auskunftsperson (auch eine frühere) mit derselben Nummer: erst zeigen, dann darf es hinaus; widerrufen = der Patient hat ihr die Auskunft entzogen, dann nie von selbst.
     * satz sagt es für die Seite: „Die Handynummer gehört SH Beispiel, nicht dem Patienten.“
     * Ist der Patient verstorben, ist jeder Weg fest gesperrt: keine Erinnerung, kein Versand und kein Anruf von selbst.
     * @return ?array{wem:string, fest:bool, widerrufen:bool, satz:string}
     */
    public static function fremderKontakt(array $e, string $kontakt): ?array {
        if (trim($kontakt) === '') return null;
        if (self::gestorben($e) !== '') return ['wem' => 'einem verstorbenen Patienten', 'fest' => true, 'widerrufen' => false, 'satz' => 'Der Patient ist verstorben.'];
        return self::andererKontakt($e, $kontakt);
    }

    /** Sterbedatum dieses Eintrags (J-M-T), '' = lebt oder nicht bekannt. $e genügt auch nur mit rid. */
    public static function gestorben(array $e): string {
        if (array_key_exists('gestorben', $e)) return (string)$e['gestorben'];
        if (($rid = (int)($e['rid'] ?? 0)) < 1 || !($db = self::db())) return '';
        $st = $db->prepare('SELECT gestorben FROM patienten WHERE rid = ?');
        $st->execute([$rid]);
        return (string)$st->fetchColumn();
    }

    public const WEG = ['hand' => 'von Hand eingetragen', 'pin' => 'Pin in T2med', 'beide' => 'von Hand eingetragen und Pin in T2med'];
    /**
     * „Nicht mehr bei uns“: '' | hand | pin | beide. Sperrt, was die Praxis von sich aus anbietet: Recall, Vorschläge, Anrufliste, Hinweise auf mögliche Leistungen.
     * Nicht gesperrt sind vereinbarte Termine, Rechnungen und Befundmitteilungen. $e genügt auch nur mit rid.
     */
    public static function nichtMehrDa(array $e): string {
        if (array_key_exists('weg', $e)) return (string)$e['weg'];
        if (($rid = (int)($e['rid'] ?? 0)) < 1 || !($db = self::db())) return '';
        $st = $db->prepare('SELECT weg FROM patienten WHERE rid = ?');
        $st->execute([$rid]);
        return (string)$st->fetchColumn();
    }
    /** Kommt nur zur Vertretung und gehört zu einer anderen Praxis (von Hand gesetzt). $e genügt auch nur mit rid. */
    public static function vertretung(array $e): bool {
        if (array_key_exists('vertretung', $e)) return (int)$e['vertretung'] === 1;
        if (($rid = (int)($e['rid'] ?? 0)) < 1 || !($db = self::db())) return false;
        $st = $db->prepare('SELECT vertretung FROM patienten WHERE rid = ?');
        $st->execute([$rid]);
        return (int)$st->fetchColumn() === 1;
    }
    /** Dieselbe Entscheidung wie ohneAngebot() in SQL, für die Tabelle patienten als „p“ */
    public const OHNE_ANGEBOT = "(p.gestorben <> '' OR p.weg <> '' OR p.vertretung = 1)";
    /**
     * Warum die Praxis diesem Patienten von sich aus nichts anbietet (Recall, automatische Erinnerungen, „hier auch fällig“): '' | gestorben | weg | vertretung.
     * Die eine Stelle dafür. Vereinbarte Termine, Rechnungen, Befunde und Terminerinnerungen fragen hier nicht. $e genügt auch nur mit rid.
     */
    public static function ohneAngebot(array $e): string {
        if (!isset($e['gestorben'], $e['weg'], $e['vertretung'])) {
            if (($rid = (int)($e['rid'] ?? 0)) < 1 || !($db = self::db())) return '';
            $st = $db->prepare('SELECT gestorben, weg, vertretung FROM patienten WHERE rid = ?');
            $st->execute([$rid]);
            $e = $st->fetch() ?: ['gestorben' => '', 'weg' => '', 'vertretung' => 0];
        }
        return (string)$e['gestorben'] !== '' ? 'gestorben' : ((string)$e['weg'] !== '' ? 'weg' : ((int)$e['vertretung'] === 1 ? 'vertretung' : ''));
    }
    /** HZV-Verträge zum Auswählen je Bundesland, wie sie in T2med und in den Regelpaketen heißen: Kennung → Name. Ein weiteres Land kommt hier mit eigener Zeile dazu, sonst ist nichts zu ändern. */
    public const HZV_VERTRAEGE = [
        'BY' => ['AOK_BY_HZV' => 'AOK Bayern', 'BKK_BY_HZV' => 'BKK', 'EK_BY_HZV' => 'Ersatzkassen (ohne TK)', 'TK_HZV' => 'Techniker (TK)', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'BKK_BOSCH_BY_HZV' => 'Bosch BKK', 'SI_IKK_HZV' => 'IKK classic', 'LKK_BY_HZV' => 'SVLFG (LKK)'],
        'BW' => ['AOK_BW_HZV' => 'AOK Baden-Württemberg', 'BKK_LV_SUED_BW_HZV' => 'BKK Landesverband Süd Baden-Württemberg', 'BKK_GWQ_BW_HZV' => 'BKK GWQ', 'BKK_BOSCH_BW_HZV' => 'Bosch BKK Baden-Württemberg', 'EK_BW_HZV' => 'Ersatzkassen (ohne TK)', 'TK_BW_HZV' => 'Techniker (TK)', 'IKK_CL_BW_HZV' => 'IKK classic', 'LKK_BW_HZV' => 'SVLFG (LKK)', 'RV_KBS_BW_HZV' => 'Knappschaft'],
        'BE' => ['AOK_IKK_BLN_HZV' => 'AOK Nordost und IKK BB', 'BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'EK_BLN_HZV' => 'Ersatzkassen (Barmer, DAK)', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic'],
        'BB' => ['BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic'],
        'HB' => ['BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'EK_HB_HZV' => 'Ersatzkassen (Barmer, DAK)', 'HKK_HZV_NORD' => 'hkk', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic'],
        'HH' => ['AOK_HH_HZV' => 'AOK Rheinland/Hamburg', 'BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'EK_HH_HZV' => 'Ersatzkassen (Barmer, DAK)', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic'],
        'HE' => ['AOK_HE_HZV' => 'AOK Hessen', 'BKK_VAG_HE' => 'BKK Landesverband Süd Hessen', 'BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'EK_HE_HZV' => 'Ersatzkassen (Barmer, DAK)', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic', 'LKK_HZV' => 'SVLFG (LKK)'],
        'NI' => ['BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic'],
        'NW' => ['AOK_NO_HZV' => 'AOK Rheinland/Hamburg (Nordrhein)', 'AOK_WL_HZV' => 'AOK NordWest (Westfalen-Lippe)', 'BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'EK_NO_HZV' => 'Ersatzkassen (Barmer, DAK), Nordrhein', 'EK_WL_HZV' => 'Ersatzkassen (Barmer, DAK), Westfalen-Lippe', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic', 'LKK_NO_HZV' => 'SVLFG (LKK), Nordrhein', 'LKK_WL_HZV' => 'SVLFG (LKK), Westfalen-Lippe', 'RV_KBS_NO_HZV' => 'Knappschaft, Nordrhein', 'RV_KBS_WL_HZV' => 'Knappschaft, Westfalen-Lippe'],
        'RP' => ['AOK_RP_HZV' => 'AOK Rheinland-Pfalz/Saarland', 'BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'DAK_HZV' => 'DAK-Gesundheit', 'EK_RLP_HZV' => 'Barmer', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic', 'LKK_HZV' => 'SVLFG (LKK)'],
        'SL' => ['AOK_SL_HZV' => 'AOK Rheinland-Pfalz/Saarland', 'BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'EK_SL_HZV' => 'Ersatzkassen (Barmer, DAK)', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic'],
        'SN' => ['AOK_PLUS_HZV' => 'AOK PLUS', 'BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'EK_SN_HZV' => 'Ersatzkassen (Barmer, DAK)', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic', 'RV_KBS_SN_HZV' => 'Knappschaft'],
        'SH' => ['AOK_SH_HZV' => 'AOK NordWest', 'BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'EK_SH_HZV' => 'Ersatzkassen (Barmer, DAK)', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic'],
        'TH' => ['BKK_GWQ_HZV' => 'BKK der GWQ (Hausarzt+)', 'BKK_SPECTRUM_HZV' => 'BKK über spectrumK', 'BKK_BAHN_HZV' => 'BAHN-BKK', 'TK_HZV' => 'Techniker (TK)', 'SI_IKK_HZV' => 'IKK classic'],
    ];
    /** Name eines Vertrags (auch mit Fassung, „…_S15“), sonst die Kennung selbst */
    public static function hzvName(string $v): string { $k = (string)preg_replace('/_S\d+$/D', '', $v); foreach (self::HZV_VERTRAEGE as $l) if (isset($l[$k])) return $l[$k]; return $v; }
    /**
     * Was die Angaben aus der T2med-Sicherung (Besuchsdaten) zur HZV sagen: bei einer anderen Praxis oder hier eingeschrieben.
     * @return array{erkannt:array{0:string,1:string,2:string}, eigen:array{0:string,1:string}} [Kennung, Name, Quartal] bzw. [Name, Quartal], '' = nichts
     */
    public static function hzvLaut(array $a, string $versicherung): array {
        $stand = $versicherung === 'privat' ? '' : (string)($a['hzv_stand'] ?? ''); $v = (string)preg_replace('/_S\d+$/D', '', (string)($a['hzv_name'] ?? '')); $q = (string)($a['hzv_quartal'] ?? '');
        return ['erkannt' => $stand === 'vertretung' ? [$v, self::hzvName($v), $q] : ['', '', ''], 'eigen' => $stand === 'aktiv' ? [self::hzvName($v), $q] : ['', '']];
    }
    /** Laufendes Quartal J-Q; Tests setzen $quartal */
    public static ?string $quartal = null;
    public static function quartal(): string { $d = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')); return self::$quartal ?? $d->format('Y') . '-' . intdiv((int)$d->format('n') + 2, 3); }
    /** Quartal, ab dem eine Angabe gelten darf: das laufende oder eins der vier davor */
    private static function quartalGueltig(mixed $q): bool { [$j, $n] = array_map(intval(...), explode('-', self::quartal())); return is_string($q) && preg_match('/^20\d\d-[1-4]$/D', $q) === 1 && ($w = $j * 4 + $n - (int)substr($q, 0, 4) * 4 - (int)$q[5]) >= 0 && $w <= 4; }
    /** HZV bei einem anderen Arzt, von Hand angegeben: [wert, Quartal der Angabe]; wert = '' (nichts angegeben oder kein Vertretungspatient) | nein | Vertrag. $e genügt auch nur mit rid. @return array{0:string, 1:string} */
    public static function vertretungHzv(array $e): array {
        if (!array_key_exists('vertretung_hzv_ab', $e) || !array_key_exists('vertretung', $e)) {
            if (($rid = (int)($e['rid'] ?? 0)) < 1 || !($db = self::db())) return ['', ''];
            $st = $db->prepare('SELECT vertretung, vertretung_hzv, vertretung_hzv_ab FROM patienten WHERE rid = ?');
            $st->execute([$rid]);
            $e = $st->fetch() ?: ['vertretung' => 0];
        }
        return (int)$e['vertretung'] === 1 && $e['vertretung_hzv'] !== '' ? [(string)$e['vertretung_hzv'], (string)$e['vertretung_hzv_ab']] : ['', ''];
    }
    /** Darf das in vertretung_hzv stehen? */
    public static function hzvGueltig(string $wert): bool { return $wert === '' || $wert === 'nein' || isset(array_merge(...array_values(self::HZV_VERTRAEGE))[$wert]); }
    /** „HZV bei anderem Arzt“ zu einem Vertretungspatienten angeben, '' = Angabe zurücknehmen; $ab = Quartal, ab dem sie gilt (sonst das laufende). @return bool geändert */
    public static function vertretungHzvSetzen(int $rid, string $wert, string $wer, ?string $ab = null): bool {
        $ab ??= self::quartal();
        if (!self::hzvGueltig($wert) || !self::quartalGueltig($ab)) throw new \InvalidArgumentException('Diesen Vertrag gibt es hier nicht.');
        if ($wert === '') $ab = '';
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        if (!self::vertretung($e)) throw new \InvalidArgumentException('Bitte zuerst als Vertretungspatient markieren.');
        $db = self::schreiben();
        $jetzt = time();
        $db->beginTransaction();
        $st = $db->prepare('UPDATE patienten SET vertretung_hzv = ?, vertretung_hzv_ab = ?, geaendert = ? WHERE rid = ? AND vertretung = 1 AND (vertretung_hzv <> ? OR vertretung_hzv_ab <> ?)');
        $st->execute([$wert, $ab, $jetzt, $rid, $wert, $ab]);
        if ($st->rowCount() !== 1) { $db->rollBack(); return false; }
        self::vermerk($db, $rid, $wer, $wert === '' ? 'Angabe „HZV bei anderem Arzt“ zurückgenommen' : 'HZV bei anderem Arzt: ' . ($wert === 'nein' ? 'nein' : self::hzvName($wert)), $jetzt);
        $db->commit();
        self::vorschauVerwerfen();
        return true;
    }
    /** Als Vertretungspatient markieren oder zurücknehmen; die Angabe zur HZV geht dabei mit zurück; steht es schon so da, geschieht nichts. Recall-Einträge bleiben stehen und ruhen nur. @return bool geändert */
    public static function vertretungSetzen(int $rid, bool $an, string $wer): bool {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        if (self::vertretung($e) === $an) return false;
        $w = $an ? 1 : 0;
        $db = self::schreiben();
        $jetzt = time();
        $db->beginTransaction();
        // Doppelklick, zwei PCs oder Auswertung und Verzeichnis zugleich: Nur wer wirklich ändert, steht im Verlauf
        $st = $db->prepare('UPDATE patienten SET vertretung = CAST(? AS INTEGER), vertretung_hzv = \'\', vertretung_hzv_ab = \'\', geaendert = ? WHERE rid = ? AND vertretung <> CAST(? AS INTEGER)');
        $st->execute([$w, $jetzt, $rid, $w]);
        if ($st->rowCount() !== 1) { $db->rollBack(); return false; }
        self::vermerk($db, $rid, $wer, $an ? 'Als Vertretungspatient markiert' : 'Vertretungspatient zurückgenommen', $jetzt);
        $db->commit();
        self::vorschauVerwerfen();
        return true;
    }
    /** Kennzeichen nach einer Änderung; null = dieser Teil bleibt, wie er ist. Ein Pin überschreibt nie, was jemand von Hand eingetragen hat, und umgekehrt. */
    public static function wegMit(string $alt, ?bool $hand, ?bool $pin): string {
        $hand ??= in_array($alt, ['hand', 'beide'], true); $pin ??= in_array($alt, ['pin', 'beide'], true);
        return $hand ? ($pin ? 'beide' : 'hand') : ($pin ? 'pin' : '');
    }
    /** Pins werden nicht mehr gelesen oder keiner ist mehr gewählt: Ihr Kennzeichen verschwindet sofort. @return int Patienten */
    public static function pinsVergessen(string $wer): int {
        if (!($db = self::db()) || !($rids = $db->query("SELECT rid FROM patienten WHERE weg IN ('pin', 'beide')")->fetchAll(\PDO::FETCH_COLUMN))) return 0;
        $db = self::schreiben(); $db->beginTransaction();
        $db->exec("UPDATE patienten SET weg = CASE weg WHEN 'beide' THEN 'hand' ELSE '' END, geaendert = " . time() . " WHERE weg IN ('pin', 'beide')");
        foreach ($rids as $rid) self::vermerk($db, (int)$rid, $wer, '„Nicht mehr bei uns“ (Pin in T2med) aufgehoben');
        $db->commit();
        return count($rids);
    }

    /** Wie fremderKontakt, nur nach dem Besitzer der Nummer gefragt. */
    private static function andererKontakt(array $e, string $kontakt): ?array {
        $mail = str_contains($kontakt, '@');
        $was = $mail ? 'Die E-Mail-Adresse' : (self::handy($kontakt) !== '' ? 'Die Handynummer' : 'Die Nummer');
        if (($w = self::festZumKontakt($kontakt)) !== null) return ['wem' => (string)$w['benennung'], 'fest' => true, 'widerrufen' => false, 'satz' => $was . ' gehört ' . $w['benennung'] . ', nicht dem Patienten.'];
        $rid = (int)($e['rid'] ?? 0);
        if ($mail || $rid < 1 || !self::auskunftNummer($rid, $kontakt)) return null;
        $o = ['wem' => 'einer früheren Auskunftsperson', 'fest' => false, 'widerrufen' => false];
        $k = self::schluessel($kontakt, self::einstellungen()['ortsvorwahl']);
        $stand = array_column(array_filter(self::auskunftVon($rid), static fn(array $a): bool => $a['schluessel'] === $k), 'stand');
        foreach (self::auskunftZurNummer($kontakt, 50) as $a) if ($a['rid'] === $rid) $o['wem'] = $a['name'];
        $o['widerrufen'] = !in_array('gilt', $stand, true) && in_array('widerrufen', $stand, true);
        return $o + ['satz' => $was . ' gehört auch ' . ($o['widerrufen'] ? 'einer Person, der der Patient die Auskunft entzogen hat' : $o['wem']) . '.'];
    }

    /** Fester Eintrag (Zeile wie festWege), dem diese Nummer oder Adresse gehört. Erst die Frage an die Datenbank: Fast immer ist es keiner, und Listen fragen für viele Patienten. */
    private static function festZumKontakt(string $kontakt): ?array {
        $db = self::db();
        $mail = str_contains($kontakt, '@') ? self::email($kontakt) : null;
        $wert = $mail ?? self::schluessel($kontakt, self::einstellungen()['ortsvorwahl']);
        if (!$db || $wert === null || $wert === '') return null;
        try {
            $st = $db->prepare($mail !== null ? 'SELECT 1 FROM bereiche WHERE lower(email) = ? LIMIT 1' : "SELECT 1 FROM telefone t JOIN patienten p ON p.rid = t.rid WHERE t.schluessel = ? AND p.art = 'fest' LIMIT 1");
            $st->execute([$wert]);
            if ($st->fetchColumn() === false) return null;
        } catch (\PDOException) { return null; }
        if ($mail === null) return self::festZurNummer($kontakt, 'telefon');
        foreach (self::festWege('', 20000) as $w) if (self::email((string)$w['email']) === $mail) return $w;
        return null;
    }

    /**
     * Wohin von selbst etwas gehen darf: E-Mail-Adresse und Handynummer des Patienten ohne die eines Heims und ohne die einer Person, der er die Auskunft entzogen hat
     * ('' = keine). Ist das Handyfeld fremd, zählt die nächste eigene Handynummer unter seinen Telefonnummern. @return array{email:string, handy:string}
     */
    public static function eigenerKontakt(array $e): array {
        $darf = static fn(string $n): bool => $n !== '' && (($f = self::fremderKontakt($e, $n)) === null || (!$f['fest'] && !$f['widerrufen']));
        $o = ['email' => $darf((string)$e['email']) ? (string)$e['email'] : '', 'handy' => ''];
        foreach ([(string)$e['handy'], ...array_map(static fn($t): string => self::handy((string)$t), (array)($e['telefone'] ?? []))] as $n) if ($darf($n)) { $o['handy'] = $n; break; }
        return $o;
    }

    /** Nummern und Adresse, die beim Patienten eingetragen sind, aber nicht (nur) ihm gehören (für die Seite Verzeichnis). @return list<array{feld:string, wert:string, wem:string, fest:bool, widerrufen:bool, satz:string}> */
    public static function fremdeKontakte(array $e): array {
        if (($e['art'] ?? '') !== 'patient') return [];
        $o = [];
        foreach ([['email', (string)$e['email']], ['handy', (string)$e['handy']], ...array_map(static fn($t): array => ['telefon', (string)$t], (array)($e['telefone'] ?? []))] as [$feld, $wert]) {
            $k = $feld === 'email' ? $wert : (string)self::schluessel($wert, self::einstellungen()['ortsvorwahl']);
            if ($wert !== '' && !isset($o[$k]) && ($f = self::andererKontakt($e, $wert))) $o[$k] = ['feld' => $feld, 'wert' => $wert] + $f;
        }
        return array_values($o);
    }

    /** Fremde Nummer oder Adresse beim Patienten entfernen (Handyfeld und Telefonnummern); nur, was jetzt noch dort steht und ihm nicht (allein) gehört. */
    public static function fremdenKontaktEntfernen(int $rid, string $wert, string $wer): void {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        if (!in_array($wert, array_column(self::fremdeKontakte($e), 'wert'), true)) throw new \InvalidArgumentException('Das steht nicht mehr beim Patienten.');
        $vw = self::einstellungen()['ortsvorwahl'];
        $k = str_contains($wert, '@') ? null : self::schluessel($wert, $vw);
        $weg = static fn(string $n): bool => $k !== null && $n !== '' && self::schluessel($n, $vw) === $k;
        $nummern = array_values(array_filter($e['nummern'], static fn(array $n): bool => !$weg((string)$n['original'])));
        self::speichern($rid, ['vorname' => $e['vorname'], 'nachname' => $e['nachname'], 'geburt' => $e['geburt'], 'notiz' => $e['notiz'], 'email' => $k === null ? '' : $e['email'], 'handy' => $weg((string)$e['handy']) ? '' : $e['handy'],
            'tel' => array_column($nummern, 'original'), 'tel_art' => array_column($nummern, 'art')], 'patient', '');
        $db = self::schreiben();
        self::vermerk($db, $rid, $wer, $k === null ? 'Fremde E-Mail-Adresse entfernt' : 'Fremde Telefonnummer entfernt');
    }

    /** Gruppen der festen Nummern mit Anzahl (Apotheke => 2 …), nach Namen sortiert. */
    public static function gruppen(): array {
        $db = self::db();
        if (!$db) return [];
        return array_map('intval', $db->query("SELECT gruppe, COUNT(*) FROM patienten WHERE art = 'fest' AND gruppe <> '' GROUP BY gruppe ORDER BY gruppe COLLATE NOCASE")->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    /** Filter der Patientenliste (Seite Praxis → Verzeichnis). */
    public const FILTER = ['email' => ['E-Mail', "email <> ''"], 'wunsch' => ['Wunsch E-Mail', "(rechnung = 'mail' OR dokumente = 'mail')"],
        'einw' => ['Einwilligung', "einw = 'ja'"], 'privat' => ['Privat', "versicherung = 'privat'"], 'hzv' => ['HZV', "versicherung = 'hzv'"],
        'heim' => ['Heimpatienten', 'heim > 0'], 'hand' => ['von Hand', "(quelle = 'hand' OR hand = 1)"], 'gestorben' => ['Verstorben', "gestorben <> ''"], 'weg' => ['Nicht mehr bei uns', "weg <> ''"], 'vertretung' => ['Vertretung', 'vertretung = 1']];

    /** Zahl der Patienten je Filter (und alle). */
    public static function zahlen(): array {
        $db = self::db();
        $o = ['alle' => 0] + array_fill_keys(array_keys(self::FILTER), 0);
        if (!$db) return $o;
        $sql = "SELECT COUNT(*) AS alle";
        foreach (self::FILTER as $k => [, $wo]) $sql .= ", SUM(CASE WHEN $wo THEN 1 ELSE 0 END) AS $k";
        $z = $db->query($sql . " FROM patienten WHERE art = 'patient'")->fetch();
        foreach ($o as $k => $_) $o[$k] = (int)($z[$k] ?? 0);
        return $o;
    }

    /**
     * Liste für die Seite: feste Nummern (alle, wahlweise eine Gruppe) oder Patienten (ohne Suchwort die ersten $max nach Namen,
     * wahlweise mit Filter). Mit Suchwort wie suchen().
     */
    public static function liste(string $art, string $q = '', string $gruppe = '', int $max = 200, string $filter = ''): array {
        $db = self::db();
        if (!$db) return [];
        $art = $art === 'fest' ? 'fest' : 'patient';
        $wo = $art === 'patient' && isset(self::FILTER[$filter]) ? ' AND ' . self::FILTER[$filter][1] : '';
        if (trim($q) !== '') {
            $zeilen = self::suchen($q, $max, $art);
            if ($wo !== '') {
                $ids = array_column($zeilen, 'rid');
                $passt = $ids ? $db->query('SELECT rid FROM patienten WHERE rid IN (' . implode(',', array_map('intval', $ids)) . ')' . $wo)->fetchAll(\PDO::FETCH_COLUMN) : [];
                $zeilen = array_values(array_filter($zeilen, fn($z) => in_array($z['rid'], $passt)));
            }
        } else {
            $st = $db->prepare('SELECT * FROM patienten WHERE art = ?' . $wo . ' ORDER BY nachname COLLATE NOCASE, vorname COLLATE NOCASE LIMIT ' . max(1, min(1000, $max)));
            $st->execute([$art]);
            $zeilen = self::mitTelefonen($st->fetchAll());
        }
        return $gruppe === '' ? $zeilen : array_values(array_filter($zeilen, fn($z) => $z['gruppe'] === $gruppe));
    }

    public const EMAIL_MAX = 120;

    /** E-Mail-Adresse prüfen: gültig (klein geschrieben) oder ''. */
    public static function email(string $roh): string {
        $roh = trim($roh);
        if ($roh === '' || strlen($roh) > self::EMAIL_MAX) return '';
        return filter_var($roh, FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($roh) : '';
    }

    /** Erste gültige Adresse aus einer Zelle („max@example.org“, „Max <max@example.org>“, „mailto:…“, mehrere mit ; oder ,). */
    public static function emailAus(string $zelle): string {
        if (($m = self::email(self::text($zelle, self::EMAIL_MAX))) !== '') return $m;
        if (preg_match_all('/[^\s<>;,:"\'()\[\]]+@[^\s<>;,:"\'()\[\]]+/u', mb_substr($zelle, 0, 1000), $t)) foreach ($t[0] as $kandidat) if (($m = self::email($kandidat)) !== '') return $m;
        return '';
    }

    private static function text(mixed $v, int $max): string {
        $t = is_scalar($v) ? trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)$v) ?? '') : '';
        return mb_substr($t, 0, $max);
    }

    /** Nummern aus dem Formular (tel[] und tel_art[]): leere Zeilen fallen weg, jede Nummer nur einmal. */
    private static function nummernPruefen(array $p): array {
        $o = [];
        $arten = is_array($p['tel_art'] ?? null) ? array_values($p['tel_art']) : [];
        foreach (array_values(is_array($p['tel'] ?? null) ? $p['tel'] : []) as $i => $roh) {
            $n = self::text($roh, 40);
            if ($n === '') continue;
            if (!preg_match('/^\+?[0-9 ()\/.-]{3,40}$/D', $n)) throw new \InvalidArgumentException('Telefonnummer „' . $n . '“: nur Ziffern, Leerzeichen, + ( ) / . und -.');
            $o[preg_replace('/\D/', '', $n)] = ['original' => $n, 'art' => self::text($arten[$i] ?? '', 30)];
        }
        if (count($o) > self::MAX_TELEFONE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_TELEFONE . ' Nummern je Eintrag.');
        return array_values($o);
    }

    private static function nummernSchreiben(\PDO $db, int $rid, array $nummern, string $vorwahl, bool $neu = false): void {
        if (!$neu) $db->prepare('DELETE FROM telefone WHERE rid = ?')->execute([$rid]);
        $t = $db->prepare('INSERT INTO telefone (rid, original, schluessel, art) VALUES (?, ?, ?, ?)');
        foreach ($nummern as $n) $t->execute([$rid, $n['original'], self::schluessel($n['original'], $vorwahl) ?? '', $n['art']]);
    }

    /** Gültige Handynummer (wie PraxisherzModul::handy: +[1-9] mit 8–15 Ziffern, deutsche nur +4915/16/17) oder ''. */
    public static function handy(string $roh): string {
        $d = preg_replace('/[\s\/().-]/', '', trim($roh)) ?? '';
        if (str_starts_with($d, '00')) $d = '+' . substr($d, 2);
        elseif (str_starts_with($d, '0')) $d = '+49' . substr($d, 1);
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/D', $d)) return '';
        return str_starts_with($d, '+49') && !preg_match('/^\+491[567][0-9]{7,10}$/D', $d) ? '' : $d;
    }

    /** Handy des Eintrags: eingetragen, sonst die erste gültige Handynummer unter seinen Telefonnummern. */
    public static function handyVon(array $e): string {
        if (($e['handy'] ?? '') !== '') return (string)$e['handy'];
        foreach ((array)($e['telefone'] ?? []) as $t) if (($h = self::handy((string)$t)) !== '') return $h;
        return '';
    }

    /** Von hier kommen Angaben, die niemand in der Praxis angesehen hat: Wer Name und Geburtsdatum kennt, kann dort jede Nummer eintragen. */
    public const UNGEPRUEFT = ['telefon', 'fragebogen', 'homepage', 'kalender'];

    /**
     * Ist das seine hinterlegte Nummer? Einzige Regel für alles, was an eine Nummer geht: verglichen wird die Nummer, an die gesendet wird, mit Handy und Telefonnummern des
     * Patienten – aus T2med, von Hand oder vom Team bestätigt. Nur aus einem Anliegen oder Fragebogen genügt nicht, die Nummer eines Heims oder einer Person, der er die
     * Auskunft entzogen hat, auch nicht. false ⇒ nur der neutrale Text (Texte::NEUTRAL), ohne Anrede und Namen.
     */
    public static function seineNummer(?array $e, string $nummer): bool {
        $vw = self::einstellungen()['ortsvorwahl'];
        $k = (string)self::schluessel($nummer, $vw);
        if ($k === '' || !($e = self::fuerKontakt($e))) return false;
        $gleich = static fn(mixed $n): bool => is_string($n) && $n !== '' && self::schluessel($n, $vw) === $k;
        // Unter „Telefon“ trägt nur jemand vom Team oder die Liste aus T2med ein
        $da = ($gleich($e['handy']) && self::kontaktGeprueft($e, 'handy')) || array_filter((array)($e['telefone'] ?? []), $gleich) !== [];
        return $da && (($f = self::fremderKontakt($e, $nummer)) === null || (!$f['fest'] && !$f['widerrufen']));
    }

    /** Dasselbe für die E-Mail-Adresse. */
    public static function seineAdresse(?array $e, string $adresse): bool {
        $a = self::email($adresse);
        return $a !== '' && ($e = self::fuerKontakt($e)) !== null && self::email((string)$e['email']) === $a && self::kontaktGeprueft($e, 'email') && self::fremderKontakt($e, $a) === null;
    }

    /** Vollständiger Eintrag des Patienten (Treffer aus einer Suche haben nicht alle Felder), null = keiner. */
    private static function fuerKontakt(?array $e): ?array {
        if ($e !== null && !isset($e['herkunft'], $e['handy'], $e['email'], $e['telefone'], $e['art'])) $e = (int)($e['rid'] ?? 0) > 0 ? self::eintrag((int)$e['rid']) : null;
        return $e !== null && $e['art'] === 'patient' ? $e : null;
    }

    /** Hat Handynummer oder E-Mail-Adresse jemand vom Team eingetragen oder bestätigt, oder steht sie so in T2med? */
    public static function kontaktGeprueft(array $e, string $feld): bool {
        $h = self::herkunft($e)[$feld] ?? null;
        if (!is_array($h) || !in_array($h[0] ?? '', self::UNGEPRUEFT, true) || in_array($h[2] ?? '', ['bestaetigt', 't2med'], true)) return true;
        $db = self::db();
        if (!$db || (int)($e['rid'] ?? 0) < 1) return false;
        $st = $db->prepare("SELECT 1 FROM t2med_offen WHERE rid = ? AND feld = ? AND wert = ? AND stand = 'erledigt'");      // „in T2med eingetragen“ angeklickt
        $st->execute([(int)$e['rid'], $feld, (string)$e[$feld]]);
        return $st->fetchColumn() !== false;
    }

    /** „Stimmt“ am Eintrag: Handynummer oder E-Mail-Adresse, die nur aus einem Anliegen oder Fragebogen kam, gilt ab jetzt als hinterlegt. */
    public static function kontaktBestaetigen(int $rid, string $feld, string $wert, string $wer): void {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient' || !in_array($feld, ['handy', 'email'], true)) throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        if ($wert === '' || (string)$e[$feld] !== $wert) throw new \InvalidArgumentException('Beim Patienten steht inzwischen etwas anderes. Bitte noch einmal ansehen.');
        if (self::kontaktGeprueft($e, $feld)) return;
        $h = self::herkunft($e);
        $h[$feld] = [$h[$feld][0], $h[$feld][1] ?? 0, 'bestaetigt'];
        $db = self::schreiben();
        $db->beginTransaction();
        $db->prepare('UPDATE patienten SET herkunft = ?, geaendert = ? WHERE rid = ?')->execute([(string)json_encode($h), time(), $rid]);
        self::vermerk($db, $rid, $wer, ($feld === 'handy' ? 'Handynummer' : 'E-Mail-Adresse') . ' bestätigt');
        $db->commit();
    }

    /**
     * Handynummern, die früher von selbst aus einem Anliegen kamen und die seither niemand bestätigt hat (nur zum Nachsehen). Bis Dezember 2026 trug das Telefon sie
     * ohne Rückfrage ein; eine frühere Nummer an derselben Stelle ist nicht mehr bekannt. @return list<array{rid:int, name:string, geburt:string, handy:string, zeit:int}>
     */
    public static function vonSelbst(int $max = 300): array {
        $db = self::db();
        if (!$db) return [];
        $o = [];
        foreach ($db->query("SELECT rid FROM patienten WHERE art = 'patient' AND handy <> '' AND instr(herkunft, '\"handy\":[\"telefon\"') > 0 ORDER BY nachname COLLATE NOCASE, vorname COLLATE NOCASE")->fetchAll(\PDO::FETCH_COLUMN) as $rid) {
            $e = self::eintrag((int)$rid);
            if (!$e || self::kontaktGeprueft($e, 'handy') || self::seineNummer($e, (string)$e['handy'])) continue;
            $o[] = ['rid' => (int)$rid, 'name' => self::name($e), 'geburt' => (string)$e['geburt'], 'handy' => (string)$e['handy'], 'zeit' => (int)(self::herkunft($e)['handy'][1] ?? 0)];
            if (count($o) >= $max) break;
        }
        return $o;
    }

    /** Herkunft je Feld (email, handy, wunsch, einw): [Quelle, Zeit], bei Kontakten aus Anliegen und Fragebogen dazu 'bestaetigt' (vom Team) oder 't2med' (steht so in T2med). */
    public static function herkunft(array $e): array {
        $h = json_decode((string)($e['herkunft'] ?? ''), true);
        return is_array($h) ? $h : [];
    }

    private static function vermerk(\PDO $db, int $rid, string $wer, string $text, ?int $zeit = null): void {
        $db->prepare('INSERT INTO verlauf (rid, zeit, wer, text) VALUES (?, ?, ?, ?)')->execute([$rid, $zeit ?? time(), mb_substr($wer, 0, 80), mb_substr($text, 0, 200)]);
    }

    /** Verlauf eines Eintrags (neueste zuerst): zeit, wer, text – ohne die geänderten Werte. */
    public static function verlauf(int $rid, int $max = 30): array {
        $db = self::db();
        if (!$db) return [];
        $st = $db->prepare('SELECT zeit, wer, text FROM verlauf WHERE rid = ? ORDER BY zeit DESC, rowid DESC LIMIT ' . max(1, min(200, $max)));
        $st->execute([$rid]);
        return $st->fetchAll();
    }

    /** Ein Feld des Formulars aus einer festen Auswahl (sonst Fehler). */
    private static function wahl(array $p, string $feld, array $erlaubt, string $alt): string {
        if (!array_key_exists($feld, $p)) return $alt;
        $w = is_scalar($p[$feld]) ? (string)$p[$feld] : '';
        if (!array_key_exists($w, $erlaubt)) throw new \InvalidArgumentException('Ungültige Auswahl.');
        return $w;
    }

    /**
     * Eintrag anlegen ($rid = 0) oder ändern. Feste Nummer: name, kurz, symbol (Art), fach, aerzte (je Zeile einer), gruppe, notiz, telefon, fax, email_fest, kim, anschrift. Patient: vorname, nachname, geburt (TT.MM.JJJJ),
     * nummer, geschlecht, versicherung, tel[], email, handy, rechnung, dokumente, passwort, anschrift und mit heim_da = 1 auch heimpatient, heim, heim_bereich, zimmer. Die Patientennummer eines Patienten aus T2med ändert nur, wer die Warnung
     * bestätigt hat (nummer_aendern = 1); sie entscheidet über den Abgleich mit der Liste aus T2med. Ein Patient aus T2med gilt danach als
     * „von Hand geändert“. $wer steht im Verlauf (ohne Werte).
     */
    public static function speichern(int $rid, array $p, string $art, string $wer = ''): int {
        $art = $art === 'fest' ? 'fest' : 'patient';
        $alt = $rid > 0 ? self::eintrag($rid) : null;
        if ($rid > 0 && (!$alt || $alt['art'] !== $art)) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        if (isset($p['wohnform'])) $p['heimpatient'] = $p['wohnform'] === 'heim' ? '1' : '';          // Wohnform der Seite (Besuchsdaten); hier zählt nur, ob ein Heim gilt
        $nummern = self::nummernPruefen($p);
        $notiz = self::text($p['notiz'] ?? '', 200);
        // Nur, was auf der Seite geändert wurde: Die KIM-Adresse kann seit dem Öffnen aus dem KIM-Verzeichnis gekommen sein
        if ($alt && $art === 'fest') {
            if (isset($p['vorher_antwortweg']) && ($p['antwortweg'] ?? null) === $p['vorher_antwortweg']) unset($p['antwortweg']);
            foreach (['fach', 'aerzte'] as $f) if (is_string($p['vorher_' . $f] ?? null) && is_string($p[$f] ?? null) && str_replace("\r", '', $p[$f]) === str_replace("\r", '', $p['vorher_' . $f])) unset($p[$f]);
            if (isset($p['vorher_kim']) && ($p['kim'] ?? null) === $p['vorher_kim']) $p['kim'] = (string)($alt['wege']['kim'] ?? '');
        }
        [$handy, $rechnung, $dokumente, $passwort, $geschlecht, $versicherung] = ['', '', '', '', '', ''];
        if ($art === 'fest') {
            [$vor, $nach, $geb, $nr, $gruppe, $mail] = ['', self::text($p['name'] ?? '', 80), '', '', self::text($p['gruppe'] ?? '', 40), ''];
            if ($nach === '') throw new \InvalidArgumentException('Bitte einen Namen eintragen.');
            // Wege der Einrichtung (telefon, fax, email_fest, kim); ihre Bereiche bleiben erhalten.
            $wege = [self::wegePruefen($p, false), ...($alt['bereiche'] ?? [])];
            if (isset($alt['wege']['bid'])) $wege[0]['bid'] = $alt['wege']['bid'];
            $hat = false;
            foreach ($wege as $b) if ($b['telefon'] !== '' || $b['fax'] !== '' || $b['email'] !== '' || $b['kim'] !== '') $hat = true;
            if (!$hat) throw new \InvalidArgumentException('Bitte mindestens eine Telefonnummer, Faxnummer, E-Mail- oder KIM-Adresse eintragen.');
            $kurz = self::text($p['kurz'] ?? ($alt['kurz'] ?? ''), 40);
            $symbol = array_key_exists('symbol', $p) ? self::symbol($p['symbol']) : (string)($alt['symbol'] ?? '');
            $fach = array_key_exists('fach', $p) ? self::text($p['fach'], 80) : (string)($alt['fach'] ?? '');
            $aerzte = array_key_exists('aerzte', $p) ? self::aerzte($p['aerzte']) : (string)($alt['aerzte'] ?? '');
        } else {
            [$vor, $nach, $gruppe] = [self::text($p['vorname'] ?? '', 80), self::text($p['nachname'] ?? '', 80), ''];
            if ($nach === '') throw new \InvalidArgumentException('Bitte den Nachnamen eintragen.');
            $roh = self::text($p['geburt'] ?? '', 20);
            $geb = $roh === '' ? '' : self::datum($roh);
            if ($roh !== '' && $geb === '') throw new \InvalidArgumentException('Geburtsdatum bitte als TT.MM.JJJJ.');
            $nr = self::text($p['nummer'] ?? ($alt['nummer'] ?? ''), 12);
            if ($alt && $alt['quelle'] === 't2med' && $nr !== (string)$alt['nummer'] && ($p['nummer_aendern'] ?? '') !== '1') {
                throw new \InvalidArgumentException('Die Patientennummer kommt aus T2med. Ändern Sie sie nur, wenn sie in T2med auch so lautet – bitte die Warnung bestätigen.');
            }
            if ($nr !== '' && !ctype_digit($nr)) throw new \InvalidArgumentException('Patientennummer: nur Ziffern.');
            $roh = self::text($p['email'] ?? ($alt['email'] ?? ''), self::EMAIL_MAX);
            $mail = self::email($roh);
            if ($roh !== '' && $mail === '') throw new \InvalidArgumentException('Die E-Mail-Adresse sieht nicht gültig aus.');
            $roh = self::text($p['handy'] ?? ($alt['handy'] ?? ''), 40);
            $handy = $roh === '' ? '' : self::handy($roh);
            if ($roh !== '' && $handy === '') throw new \InvalidArgumentException('Das ist keine Handynummer (z. B. 0170 1234567).');
            // Nur, was auf der Seite geändert wurde: Die Antwort des Patienten kann seit dem Öffnen gekommen sein
            if ($alt) foreach (['rechnung', 'dokumente', 'passwort', 'antwortweg'] as $f) if (isset($p['vorher_' . $f]) && ($p[$f] ?? null) === $p['vorher_' . $f]) unset($p[$f]);
            $rechnung = self::wahl($p, 'rechnung', self::RECHNUNG, (string)($alt['rechnung'] ?? ''));
            $dokumente = self::wahl($p, 'dokumente', self::DOKUMENTE, (string)($alt['dokumente'] ?? ''));
            $passwort = self::wahl($p, 'passwort', self::PASSWORT, (string)($alt['passwort'] ?? ''));
            $geschlecht = self::wahl($p, 'geschlecht', self::GESCHLECHT, (string)($alt['geschlecht'] ?? ''));
            $versicherung = self::wahl($p, 'versicherung', self::VERSICHERUNG, (string)($alt['versicherung'] ?? ''));
        }
        $antwortweg = self::wahl($p, 'antwortweg', self::ANTWORTWEG[$art], (string)($alt['antwortweg'] ?? ''));
        $wohnt = [(int)($alt['heim'] ?? 0), (int)($alt['heim_bereich'] ?? 0), (string)($alt['zimmer'] ?? '')];
        // Wie bei den Wünschen: auf der Seite nichts geändert ⇒ es gilt, was inzwischen eingetragen (oder mit dem Heim gelöscht) wurde
        if (isset($p['vorher_heim']) && $p['vorher_heim'] === (empty($p['heimpatient']) ? '0|0|' : (int)($p['heim'] ?? 0) . '|' . (int)($p['heim_bereich'] ?? 0) . '|' . self::text($p['zimmer'] ?? '', self::ZIMMER_MAX))) unset($p['heim_da']);
        $wohntNeu = $art === 'patient' && !empty($p['heim_da']) ? (empty($p['heimpatient']) ? [0, 0, ''] : self::heimPruefen($p['heim'] ?? 0, $p['heim_bereich'] ?? 0, $p['zimmer'] ?? '')) : $wohnt;
        $anschrift = array_key_exists('anschrift', $p) ? self::anschrift($p['anschrift']) : (string)($alt['anschrift'] ?? '');
        $gestorben = (string)($alt['gestorben'] ?? '');
        if ($art === 'patient' && array_key_exists('gestorben', $p) && !(isset($p['vorher_gestorben']) && $p['vorher_gestorben'] === $p['gestorben'])) {
            $roh = self::text($p['gestorben'], 20);
            $gestorben = $roh === '' ? '' : self::datum($roh);
            if ($roh !== '' && ($gestorben === '' || $gestorben > date('Y-m-d') || $gestorben < $geb)) throw new \InvalidArgumentException('Sterbedatum bitte als TT.MM.JJJJ, nicht in der Zukunft und nicht vor dem Geburtsdatum.');
        }
        // Kästchen „nicht mehr bei uns“; ein Pin aus T2med bleibt davon unberührt
        $weg = $art === 'patient' && !empty($p['weg_da']) ? self::wegMit((string)($alt['weg'] ?? ''), !empty($p['weg']), null) : (string)($alt['weg'] ?? '');
        $db = self::schreiben();
        if ($art === 'patient' && $nr !== '') {
            $st = $db->prepare("SELECT rid FROM patienten WHERE art = 'patient' AND nummer = ? AND rid <> ?");
            $st->execute([$nr, $rid]);
            if ($st->fetchColumn() !== false) throw new \InvalidArgumentException('Die Patientennummer ' . $nr . ' gibt es schon im Verzeichnis.');
        }
        $vorwahl = self::einstellungen()['ortsvorwahl'];
        $jetzt = time();
        $herkunft = $alt ? self::herkunft($alt) : [];
        $was = [];
        foreach (['email' => [$mail, 'E-Mail'], 'handy' => [$handy, 'Handy'], 'wunsch' => [$rechnung . '|' . $dokumente . '|' . $passwort, 'Wünsche']] as $feld => [$wert, $text]) {
            $vorher = $feld === 'wunsch' ? ($alt ? $alt['rechnung'] . '|' . $alt['dokumente'] . '|' . $alt['passwort'] : '||') : (string)($alt[$feld] ?? '');
            if ($wert !== $vorher) { $herkunft[$feld] = ['hand', $jetzt]; $was[] = $text; }
        }
        if ($geschlecht !== (string)($alt['geschlecht'] ?? '')) {
            // Von Hand gewählt: bleibt auch beim Einlesen. Zurück auf „Unbekannt“: Die nächste Liste aus T2med darf es wieder füllen.
            if ($geschlecht === '') unset($herkunft['geschlecht']); else $herkunft['geschlecht'] = ['hand', $jetzt];
            $was[] = 'Geschlecht';
        }
        if ($versicherung !== (string)($alt['versicherung'] ?? '')) { $herkunft['versicherung'] = ['hand', $jetzt]; $was[] = self::versText($versicherung); }
        if ($anschrift !== (string)($alt['anschrift'] ?? '')) { $herkunft['anschrift'] = ['hand', $jetzt]; $was[] = 'Anschrift'; }
        if ($gestorben !== (string)($alt['gestorben'] ?? '')) { $herkunft['gestorben'] = ['hand', $jetzt]; $was[] = 'Sterbedatum'; }
        if ($weg !== (string)($alt['weg'] ?? '')) $was[] = '„Nicht mehr bei uns“';
        if ($wohntNeu !== $wohnt) $was[] = 'Heim';
        if ($antwortweg !== (string)($alt['antwortweg'] ?? '')) $was[] = 'Weg für Antworten';
        $db->beginTransaction();
        if ($alt) {
            if ($nr !== (string)$alt['nummer']) $was[] = 'Patientennummer';
            if ([$vor, $nach, $geb] !== [(string)$alt['vorname'], (string)$alt['nachname'], (string)$alt['geburt']]) $was[] = 'Name/Geburtsdatum';
            $db->prepare('UPDATE patienten SET nummer = ?, vorname = ?, nachname = ?, geburt = ?, suchname = ?, gruppe = ?, notiz = ?, email = ?, hand = ?, handy = ?, rechnung = ?, dokumente = ?, passwort = ?, geschlecht = ?, versicherung = ?, herkunft = ?, geaendert = ? WHERE rid = ?')
                ->execute([$nr, $vor, $nach, $geb, self::suchname($vor, $nach), $gruppe, $notiz, $mail, $alt['quelle'] === 't2med' ? 1 : (int)$alt['hand'], $handy, $rechnung, $dokumente, $passwort,
                    $geschlecht, $versicherung, (string)json_encode((object)$herkunft), $jetzt, $rid]);
        } else {
            $db->prepare("INSERT INTO patienten (rid, id, nummer, vorname, nachname, geburt, suchname, art, quelle, hand, gruppe, notiz, email, handy, rechnung, dokumente, passwort, geschlecht, versicherung, herkunft, geaendert) VALUES (" . self::RID_NEU . ", ?, ?, ?, ?, ?, ?, ?, 'hand', 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute(['h:' . bin2hex(random_bytes(8)), $nr, $vor, $nach, $geb, self::suchname($vor, $nach), $art, $gruppe, $notiz, $mail, $handy, $rechnung, $dokumente, $passwort, $geschlecht, $versicherung, (string)json_encode((object)$herkunft), $jetzt]);
            $rid = (int)$db->lastInsertId();
            $was = ['Angelegt'];
        }
        if ($art === 'fest') {
            $db->prepare('UPDATE patienten SET kurz = ?, symbol = ?, fach = ?, aerzte = ?, suchname = ? WHERE rid = ?')->execute([$kurz, $symbol, $fach, $aerzte, self::festSuchname($nach, $symbol, $fach, $aerzte), $rid]);
            self::bereicheSchreiben($db, $rid, $wege, $vorwahl);
            foreach (array_diff(array_column($alt['bereiche'] ?? [], 'bid'), array_column($wege, 'bid')) as $weg) self::bewohnerLoesen($db, 'heim_bereich', (int)$weg, $wer);
        } else {
            self::nummernSchreiben($db, $rid, $nummern, $vorwahl);
        }
        $db->prepare('UPDATE patienten SET anschrift = ?, heim = ?, heim_bereich = ?, zimmer = ?, gestorben = ?, weg = ?, antwortweg = ? WHERE rid = ?')->execute([$anschrift, ...$wohntNeu, $gestorben, $weg, $antwortweg, $rid]);
        if ($wer !== '' && $was) self::vermerk($db, $rid, $wer, implode(', ', array_unique($was)) . ($alt ? ' geändert' : ''), $jetzt);
        // Für T2med zählt die Handynummer, die gilt – auch eine unter „Telefon“ eingetragene
        if ($art === 'patient') foreach (['email' => [$mail, (string)($alt['email'] ?? '')], 'handy' => [self::handyVon(['handy' => $handy, 'telefone' => array_column($nummern, 'original')]), $alt ? self::handyVon($alt) : '']] as $feld => [$wert, $davor]) if ($wert !== $davor) self::t2Merken($db, $rid, $feld, $wert, $wer, $jetzt, $alt);
        $db->commit();
        self::vorschauVerwerfen();
        return $rid;
    }

    /** Wege aus dem Formular prüfen (telefon, fax, email, kim, notiz; bei Bereichen name, kurz, symbol). */
    private static function wegePruefen(array $p, bool $bereich): array {
        $o = self::LEER;
        foreach (['telefon' => 'Telefonnummer', 'fax' => 'Faxnummer'] as $f => $wort) {
            $n = self::text($p[$f] ?? '', 40);
            if ($n !== '' && (!preg_match('/^\+?[0-9 ()\/.-]{3,40}$/D', $n) || strlen(preg_replace('/\D/', '', $n) ?? '') < 3)) throw new \InvalidArgumentException($wort . ' „' . $n . '“: nur Ziffern, Leerzeichen, + ( ) / . und -.');
            $o[$f] = $n;
        }
        if ($o['telefon'] !== '' && preg_replace('/\D/', '', $o['telefon']) === preg_replace('/\D/', '', $o['fax'])) throw new \InvalidArgumentException('Telefonnummer und Faxnummer sind gleich. Bitte bei „Telefon“ die Nummer eintragen, unter der jemand abnimmt.');
        foreach (['email' => 'E-Mail-Adresse', 'kim' => 'KIM-Adresse'] as $f => $wort) {
            $roh = self::text($p[$f === 'email' && !$bereich ? 'email_fest' : $f] ?? ($p[$f] ?? ''), self::EMAIL_MAX);
            $o[$f] = self::email($roh);
            if ($roh !== '' && $o[$f] === '') throw new \InvalidArgumentException('Die ' . $wort . ' sieht nicht gültig aus.');
        }
        if ($bereich) {
            $o['name'] = self::text($p['name'] ?? '', 60);
            $o['kurz'] = self::text($p['kurz'] ?? '', 30);
            $o['notiz'] = self::text($p['notiz'] ?? '', 200);
            $o['symbol'] = self::symbol($p['symbol'] ?? '');
            if ($o['name'] === '' && $o['kurz'] !== '') $o['name'] = $o['kurz'];
            if ($o['name'] === '') throw new \InvalidArgumentException('Bitte einen Namen für den Bereich eintragen (z. B. „Wohnbereich 1“).');
        }
        return $o;
    }

    /** Bereich einer Einrichtung anlegen ($bid = 0) oder ändern; liefert die Kennung des Bereichs. */
    public static function bereichSpeichern(int $rid, int $bid, array $p, string $wer = ''): int {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'fest') throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        $alt = null;
        foreach ($e['bereiche'] as $x) if ((int)$x['bid'] === $bid) $alt = $x;
        if ($alt && isset($p['vorher_kim']) && ($p['kim'] ?? null) === $p['vorher_kim']) $p['kim'] = (string)$alt['kim'];
        $b = self::wegePruefen($p, true);
        $db = self::schreiben();
        if ($bid > 0 && !$alt) throw new \InvalidArgumentException('Diesen Bereich gibt es nicht mehr.');
        if (!$alt && count($e['bereiche']) >= self::MAX_BEREICHE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_BEREICHE . ' Bereiche je Eintrag.');
        $db->beginTransaction();
        if ($alt) {
            $db->prepare('UPDATE bereiche SET name = ?, kurz = ?, telefon = ?, fax = ?, email = ?, kim = ?, notiz = ?, symbol = ? WHERE bid = ?')
                ->execute([$b['name'], $b['kurz'], $b['telefon'], $b['fax'], $b['email'], $b['kim'], $b['notiz'], $b['symbol'], $bid]);
        } else {
            $pos = (int)$db->query('SELECT COALESCE(MAX(pos), 0) + 1 FROM bereiche WHERE rid = ' . $rid)->fetchColumn();
            $db->prepare('INSERT INTO bereiche (rid, pos, name, kurz, telefon, fax, email, kim, notiz, symbol) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$rid, max(1, $pos), $b['name'], $b['kurz'], $b['telefon'], $b['fax'], $b['email'], $b['kim'], $b['notiz'], $b['symbol']]);
            $bid = (int)$db->lastInsertId();
        }
        self::registerSchreiben($db, $rid);
        $db->prepare('UPDATE patienten SET geaendert = ? WHERE rid = ?')->execute([time(), $rid]);
        if ($wer !== '') self::vermerk($db, $rid, $wer, $alt ? 'Bereich geändert' : 'Bereich angelegt');
        $db->commit();
        return $bid;
    }

    public static function bereichLoeschen(int $rid, int $bid, string $wer = ''): void {
        $db = self::schreiben();
        $db->beginTransaction();
        $st = $db->prepare('DELETE FROM bereiche WHERE bid = ? AND rid = ? AND pos > 0');
        $st->execute([$bid, $rid]);
        if ($st->rowCount() > 0) {
            self::registerSchreiben($db, $rid);
            self::bewohnerLoesen($db, 'heim_bereich', $bid, $wer);
            if ($wer !== '') self::vermerk($db, $rid, $wer, 'Bereich gelöscht');
        }
        $db->commit();
    }

    // ---- Heim am Patienten -------------------------------------------------------------------------------------------
    public const ZIMMER_MAX = 20;
    public const ANSCHRIFT_MAX = 200;

    /** Anschrift: höchstens fünf Zeilen, ohne leere Zeilen. */
    private static function anschrift(mixed $v): string {
        $z = array_filter(array_map(static fn(string $t): string => self::text($t, self::ANSCHRIFT_MAX), preg_split('/\R/u', is_scalar($v) ? (string)$v : '') ?: []), 'strlen');
        return trim(mb_substr(implode("\n", array_slice($z, 0, 5)), 0, self::ANSCHRIFT_MAX));
    }

    /** Heim, Wohnbereich und Zimmer aus einem Formular prüfen: [rid, bid, Zimmer]. Der Bereich muss zu diesem Heim gehören. */
    private static function heimPruefen(mixed $heim, mixed $bereich, mixed $zimmer): array {
        $zahl = static fn(mixed $v): int => is_scalar($v) && ctype_digit((string)$v) ? (int)$v : 0;
        $h = $zahl($heim) > 0 ? self::eintrag($zahl($heim)) : null;
        if (!$h || $h['art'] !== 'fest') throw new \InvalidArgumentException('Bitte das Heim wählen, in dem der Patient wohnt, oder eine andere Wohnform.');
        $b = $zahl($bereich);
        if ($b > 0 && !in_array($b, array_map('intval', array_column($h['bereiche'], 'bid')), true)) throw new \InvalidArgumentException('Dieser Wohnbereich gehört nicht zum gewählten Heim. Bitte den Wohnbereich neu wählen.');
        return [(int)$h['rid'], $b, self::text($zimmer, self::ZIMMER_MAX)];
    }

    /** Feste Einträge zur Auswahl als Heim, Pflegeheime zuerst: rid, name, pflegeheim (bool), bereiche [[bid, name]]. @return list<array> */
    public static function heime(): array {
        $db = self::db();
        if (!$db) return [];
        $z = $db->query("SELECT rid, nachname, symbol FROM patienten WHERE art = 'fest' ORDER BY symbol = 'pflegeheim' DESC, nachname COLLATE NOCASE, rid LIMIT 2000")->fetchAll();
        $b = self::bereicheVon(array_column($z, 'rid'));
        return array_map(static fn(array $e): array => ['rid' => (int)$e['rid'], 'name' => (string)$e['nachname'], 'pflegeheim' => $e['symbol'] === 'pflegeheim',
            'bereiche' => array_values(array_map(static fn(array $x): array => ['bid' => (int)$x['bid'], 'name' => (string)$x['name']], array_filter($b[(int)$e['rid']] ?? [], static fn(array $x): bool => (int)$x['pos'] > 0)))], $z);
    }

    /**
     * Wo wohnt der Patient? null = kein Heimpatient. Alles frisch vom Eintrag des Heims (umbenannt = hier sofort richtig): rid, bid (0 = ohne Wohnbereich), heim, bereich
     * (volle Namen), zimmer, text („Seniorenheim Beispiel · Wohnbereich 1 · Zi. 214“, Kurznamen), anschrift, rufe [[nummer, art]] und fax ['nummer', 'bid'] – jeweils
     * der Wohnbereich vor dem Heim; fax['bid'] ist die Kennung aus festWege(), nummer '' = keine Faxnummer eingetragen.
     */
    public static function heimVon(array $e): ?array {
        $h = (int)($e['heim'] ?? 0) > 0 ? self::eintrag((int)$e['heim']) : null;
        if (!$h || $h['art'] !== 'fest') return null;
        $b = null;
        foreach ($h['bereiche'] as $x) if ((int)$x['bid'] === (int)$e['heim_bereich']) $b = $x;
        $zi = (string)$e['zimmer'];
        [$rufe, $fax] = [[], ['nummer' => '', 'bid' => 0]];
        foreach (array_filter([[$b, 'Wohnbereich'], [$h['wege'], 'Heim']], static fn(array $w): bool => $w[0] !== null) as [$w, $art]) {
            if ($w['telefon'] !== '') $rufe[] = ['nummer' => (string)$w['telefon'], 'art' => $art];
            if ($w['fax'] !== '' && $fax['nummer'] === '') $fax = ['nummer' => (string)$w['fax'], 'bid' => (int)($w['bid'] ?? 0)];
        }
        return ['rid' => (int)$h['rid'], 'bid' => (int)($b['bid'] ?? 0), 'heim' => (string)$h['nachname'], 'bereich' => (string)($b['name'] ?? ''), 'zimmer' => $zi,
            'text' => implode(' · ', array_filter([self::benennung($h), $b ? self::benennung([], $b) : '', $zi === '' ? '' : (preg_match('/^zi/i', $zi) ? $zi : 'Zi. ' . $zi)], 'strlen')),
            'anschrift' => (string)$h['anschrift'], 'rufe' => $rufe, 'fax' => $fax];
    }

    /** Anschrift, unter der man den Patienten antrifft: im Heim die des Heims (nie die alte eigene), sonst die eigene; '' = keine eingetragen. */
    public static function anschriftVon(array $e): string { return (string)(self::heimVon($e) ?? $e)['anschrift']; }

    /** Welche dieser Kennungen es noch gibt ($art patient | fest | bereich): für Angaben, die außerhalb des Verzeichnisses dazu stehen. Verzeichnis nicht bereit oder ohne Patienten: alle. @param list<int> $k @return list<int> */
    public static function nochDa(array $k, string $art): array {
        $db = self::db();
        if (!$db || (self::stand()['patienten'] ?? 0) === 0) return $k;
        $o = [];
        foreach (array_chunk(array_map('intval', $k), 500) as $t)
            $o = [...$o, ...$db->query(($art === 'bereich' ? 'SELECT bid FROM bereiche WHERE pos > 0 AND bid IN (' : "SELECT rid FROM patienten WHERE art = '" . ($art === 'fest' ? 'fest' : 'patient') . "' AND rid IN (") . implode(',', $t) . ')')->fetchAll(\PDO::FETCH_COLUMN)];
        return array_map('intval', $o);
    }

    /** Bewohner eines Heims, nach Wohnbereich (Reihenfolge des Eintrags, ohne Bereich zuletzt), Zimmer (2 vor 10) und Namen: rid, vorname, nachname, geburt, bid, bereich, zimmer. */
    public static function bewohner(int $heim): array {
        $db = self::db();
        if (!$db) return [];
        $folge = []; $namen = [];
        foreach (self::bereicheVon([$heim])[$heim] ?? [] as $i => $b) if ((int)$b['pos'] > 0) { $folge[(int)$b['bid']] = $i; $namen[(int)$b['bid']] = (string)$b['name']; }
        $st = $db->prepare("SELECT rid, vorname, nachname, geburt, heim_bereich AS bid, zimmer FROM patienten WHERE heim = ? AND heim > 0 AND art = 'patient' LIMIT 2000");
        $st->execute([$heim]);
        $o = array_map(static fn(array $z): array => $z + ['bereich' => $namen[(int)$z['bid']] ?? ''], $st->fetchAll());
        usort($o, static fn(array $a, array $b): int => ($folge[(int)$a['bid']] ?? 999) <=> ($folge[(int)$b['bid']] ?? 999) ?: ($a['zimmer'] === '') <=> ($b['zimmer'] === '')
            ?: strnatcasecmp($a['zimmer'], $b['zimmer']) ?: strcasecmp(self::suchname($a['vorname'], $a['nachname']), self::suchname($b['vorname'], $b['nachname'])));
        return $o;
    }

    /** Als Bewohner eintragen (Eintrag des Heims, Vorschlag an der Patientenkarte). Wohnt der Patient laut Verzeichnis schon woanders, geschieht nichts. */
    public static function heimSetzen(int $rid, int $heim, int $bereich, string $zimmer, string $wer): void {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Bitte den Patienten aus der Liste wählen.');
        $neu = self::heimPruefen($heim, $bereich, $zimmer);
        if ((int)$e['heim'] > 0 && (int)$e['heim'] !== $heim) throw new \InvalidArgumentException('Der Patient ist schon in einem anderen Heim eingetragen. Ist er umgezogen, bitte an seinem Eintrag ändern.');
        if ((int)$e['heim'] === $heim) throw new \InvalidArgumentException('Der Patient ist hier schon eingetragen.');
        $db = self::schreiben();
        $jetzt = time();
        $db->beginTransaction();
        $db->prepare('UPDATE patienten SET heim = ?, heim_bereich = ?, zimmer = ?, geaendert = ? WHERE rid = ?')->execute([...$neu, $jetzt, $rid]);
        self::vermerk($db, $rid, $wer, 'Heim geändert', $jetzt);
        $db->commit();
    }

    /** Fehlende Anschrift eines Patienten nachtragen (Hausbesuch). Steht inzwischen eine da, bleibt sie; geändert wird sie nur am Eintrag selbst. */
    public static function anschriftSetzen(int $rid, string $anschrift, string $wer): void {
        $e = self::eintrag($rid);
        $neu = self::anschrift(preg_replace('/\s*,\s*(?=(D-)?\d{5}\s)/u', "\n", $anschrift));
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es im Verzeichnis nicht mehr.');
        if ($neu === '') throw new \InvalidArgumentException('Bitte eine Anschrift eintragen.');
        if ((string)$e['anschrift'] !== '') throw new \InvalidArgumentException('Inzwischen ist eine Anschrift eingetragen. Bitte dort ändern.');
        $db = self::schreiben();
        $jetzt = time();
        $db->beginTransaction();
        $db->prepare('UPDATE patienten SET anschrift = ?, herkunft = ?, geaendert = ? WHERE rid = ?')->execute([$neu, (string)json_encode(['anschrift' => ['hand', $jetzt]] + self::herkunft($e)), $jetzt, $rid]);
        self::vermerk($db, $rid, $wer, 'Anschrift eingetragen', $jetzt);
        $db->commit();
    }

    /** Heim ($feld heim) oder Wohnbereich (heim_bereich) gibt es nicht mehr: nur der Verweis verschwindet, nie der Patient. */
    private static function bewohnerLoesen(\PDO $db, string $feld, int $id, string $wer): void {
        if ($id <= 0) return;
        $st = $db->prepare("SELECT rid FROM patienten WHERE $feld = ?");
        $st->execute([$id]);
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $rid) self::vermerk($db, (int)$rid, $wer !== '' ? $wer : 'Verzeichnis', $feld === 'heim' ? 'Heim entfernt (sein Eintrag wurde gelöscht)' : 'Wohnbereich entfernt (er wurde beim Heim gelöscht)');
        $db->prepare('UPDATE patienten SET ' . ($feld === 'heim' ? "heim = 0, heim_bereich = 0, zimmer = ''" : 'heim_bereich = 0') . " WHERE $feld = ?")->execute([$id]);
    }

    /**
     * Festen Eintrag aus einem Modul übernehmen (Meldung mit `fest`: name, kurz, symbol, gruppe, notiz, telefon, fax, email, kim; mindestens ein Weg). Nie doppelt und
     * nie überschreibend: Steht einer der Wege schon da (Fax, KIM, E-Mail, sonst Telefon) oder gibt es genau einen Eintrag mit demselben Namen, werden dort höchstens
     * leere Felder gefüllt. Adressen und Nummern von Patienten werden nie zu einer Einrichtung.
     */
    private static function festMelden(array $f, string $modul): string {
        $name = self::text($f['name'] ?? '', 80);
        if ($name === '') return 'format';
        try {
            $w = self::wegePruefen(['telefon' => $f['telefon'] ?? '', 'fax' => $f['fax'] ?? '', 'email' => $f['email'] ?? '', 'kim' => $f['kim'] ?? ''], false);
        } catch (\InvalidArgumentException) {
            return 'format';
        }
        if (implode('', $w) === '') return 'format';
        if ($w['email'] !== '' && self::nachEmail($w['email'], 1)) return 'patient';
        foreach (['fax', 'telefon'] as $feld) if ($w[$feld] !== '' && array_filter(self::alleNachNummer($w[$feld]), static fn(array $x): bool => $x['art'] === 'patient')) return 'patient';
        $wege = self::festWege();
        $da = $w['fax'] !== '' ? self::festZurNummer($w['fax'], 'fax') : null;
        foreach (['kim', 'email'] as $feld) if (!$da && $w[$feld] !== '') foreach ($wege as $x) if (mb_strtolower((string)$x[$feld]) === mb_strtolower($w[$feld])) { $da = $x; break; }
        if (!$da && $w['telefon'] !== '') $da = self::festZurNummer($w['telefon'], 'telefon');
        // Kein Weg bekannt, aber genau eine Einrichtung mit diesem Namen: fehlende Wege dort ergänzen, wenn keiner einem vorhandenen widerspricht
        if (!$da) {
            $rids = [];
            foreach (self::db()?->query("SELECT rid, nachname FROM patienten WHERE art = 'fest'")->fetchAll() ?? [] as $x) if (mb_strtolower((string)$x['nachname']) === mb_strtolower($name)) $rids[] = (int)$x['rid'];
            $gleich = count($rids) === 1 ? array_values(array_filter(self::bereicheVon($rids)[$rids[0]] ?? [], static fn(array $x): bool => (int)$x['pos'] === 0)) : [];
            if (count($gleich) === 1 && !array_filter($w, static fn(string $v, string $feld): bool => $v !== '' && (string)$gleich[0][$feld] !== '', ARRAY_FILTER_USE_BOTH)) $da = $gleich[0];
        }
        if ($da) {
            $neu = array_filter($w, static fn(string $v, string $feld): bool => $v !== '' && (string)$da[$feld] === '', ARRAY_FILTER_USE_BOTH);
            if (!$neu) return 'gleich';
            $db = self::schreiben();
            $db->beginTransaction();
            foreach ($neu as $feld => $v) $db->prepare("UPDATE bereiche SET $feld = ? WHERE bid = ?")->execute([$v, (int)$da['bid']]);
            self::registerSchreiben($db, (int)$da['rid']);
            self::vermerk($db, (int)$da['rid'], 'Modul ' . $modul, implode(', ', array_map(static fn(string $x): string => ['telefon' => 'Telefonnummer', 'fax' => 'Faxnummer', 'email' => 'E-Mail-Adresse', 'kim' => 'KIM-Adresse'][$x], array_keys($neu))) . ' ergänzt');
            $db->commit();
            return 'ok';
        }
        try {
            self::speichern(0, ['name' => $name, 'kurz' => $f['kurz'] ?? '', 'symbol' => $f['symbol'] ?? '', 'gruppe' => $f['gruppe'] ?? '', 'notiz' => $f['notiz'] ?? '',
                'telefon' => $w['telefon'], 'fax' => $w['fax'], 'email' => $w['email'], 'kim' => $w['kim']], 'fest', 'Modul ' . $modul);
        } catch (\InvalidArgumentException) {
            return 'format';
        }
        return 'neu';
    }

    /**
     * Eine Einwilligung von Hand setzen (ja | nein | '' = zurücksetzen), z. B. nach mündlicher Zustimmung (quelle muendlich) oder einem Papierformular
     * (hand). $art = email | sms | erinnerung | abrechnung (EINW_ARTEN). Fragebogen und Signatur melden sie selbst (meldungen()). Eine schriftliche Zustimmung wird
     * nie durch eine mündliche ersetzt; für die Abrechnung über die PVS reicht eine mündliche nie (von Hand nur mit unterschriebenem Papier).
     */
    public static function einwilligungSetzen(int $rid, string $stand, string $quelle, string $wer, ?int $zeit = null, string $art = 'email'): void {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        if (!isset(self::EINW_ARTEN[$art]) || !array_key_exists($stand, self::EINW) || ($stand === 'geschickt' && $art !== 'email') || ($stand !== '' && !isset(self::EINW_QUELLE[$quelle]))) throw new \InvalidArgumentException('Ungültige Auswahl.');
        if ($art === 'abrechnung' && $stand === 'ja' && $quelle === 'muendlich') throw new \InvalidArgumentException('Für die Abrechnung über die PVS reicht eine mündliche Zustimmung nicht.');
        if ($stand === 'ja' && !in_array($quelle, self::EINW_MODULE, true) && self::einwilligungen($e)[$art]['schriftlich']) throw new \InvalidArgumentException('Der Patient hat schon schriftlich eingewilligt.');
        $zeit ??= time();
        $sp = self::EINW_ARTEN[$art][0];
        $db = self::schreiben();
        $h = self::herkunft($e);
        $h[$sp] = [$stand === '' ? 'hand' : $quelle, $zeit];
        $db->beginTransaction();
        $db->prepare("UPDATE patienten SET $sp = ?, {$sp}_quelle = ?, {$sp}_zeit = ?, {$sp}_wer = ?, herkunft = ?, geaendert = ? WHERE rid = ?")
            ->execute([$stand, $stand === '' ? '' : $quelle, $stand === '' ? 0 : $zeit, $stand === '' ? '' : mb_substr($wer, 0, 80), (string)json_encode($h), $zeit, $rid]);
        // Wer ablehnt oder widerruft, bekommt auch keine schon angeforderte Bitte um Einwilligung mehr.
        if ($stand === 'nein' && $art === 'email') $db->prepare("UPDATE patienten SET anfrage = 0, anfrage_stand = '' WHERE rid = ?")->execute([$rid]);
        self::vermerk($db, $rid, $wer, self::einwText($art, $stand, $quelle), $zeit);
        $db->commit();
    }

    /**
     * „Allem mündlich zugestimmt“ (Wunsch des Nutzers 23.12.2026): was dabei gesetzt wird – nur Offenes, nie ein „Nein“ oder eine getroffene Wahl.
     * Ohne Adresse bzw. Handynummer bleibt der Weg offen. Die Abrechnung über die PVS gehört nie dazu (nur mit Unterschrift).
     * @return array<string,string> email | sms | erinnerung => 'ja', dazu rechnung | dokumente | passwort => neuer Wert
     */
    public static function allesMuendlichFelder(array $e): array {
        $ew = self::einwilligungen($e);
        $mail = (string)$e['email'] !== '';
        $handy = self::handyVon($e) !== '';
        $offen = static fn(string $a): bool => !in_array($ew[$a]['stand'], ['ja', 'nein'], true);
        $o = [];
        if ($mail && $offen('email')) $o['email'] = 'ja';
        if ($handy && $offen('sms')) $o['sms'] = 'ja';
        if (($mail || $handy) && $offen('erinnerung')) $o['erinnerung'] = 'ja';
        if ($mail && ($ew['email']['stand'] === 'ja' || isset($o['email']))) {
            foreach (['rechnung' => 'mail', 'dokumente' => 'mail'] as $f => $w) if ((string)$e[$f] === '') $o[$f] = $w;
            if ($handy && (string)$e['passwort'] === '') $o['passwort'] = 'sms';
        }
        return $o;
    }

    /** Setzt allesMuendlichFelder() und sagt, was fehlt. Vor dem Versand per E-Mail kommt bis zur Unterschrift weiter eine Rückfrage. */
    public static function allesMuendlich(int $rid, string $wer): string {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        $f = self::allesMuendlichFelder($e);
        $fehlt = implode(' und ', array_filter([(string)$e['email'] === '' ? 'E-Mail-Adresse' : '', self::handyVon($e) === '' ? 'Handynummer' : '']));
        if (!$f) throw new \InvalidArgumentException($fehlt !== '' ? 'Nichts zu setzen: ' . $fehlt . ' fehlt.' : 'Hier ist nichts mehr offen.');
        foreach (['email', 'sms', 'erinnerung'] as $art) if (isset($f[$art])) self::einwilligungSetzen($rid, 'ja', 'muendlich', $wer, null, $art);
        self::wuenscheSetzen($rid, array_intersect_key($f, ['rechnung' => 1, 'dokumente' => 1, 'passwort' => 1]), $wer);
        return 'Mündliche Zustimmung zu allem Offenen vermerkt.' . ($fehlt !== '' ? ' Noch offen: ' . $fehlt . ' fehlt.' : '');
    }

    /** Wünsche (rechnung, dokumente, passwort) setzen; geprüft hat sie der Aufrufer (allesMuendlichFelder). */
    private static function wuenscheSetzen(int $rid, array $w, string $wer): void {
        if (!$w) return;
        $e = self::eintrag($rid);
        $jetzt = time();
        $h = ['wunsch' => ['hand', $jetzt]] + self::herkunft($e);
        $db = self::schreiben();
        $db->beginTransaction();
        $db->prepare('UPDATE patienten SET rechnung = ?, dokumente = ?, passwort = ?, herkunft = ?, geaendert = ? WHERE rid = ?')
            ->execute([$w['rechnung'] ?? $e['rechnung'], $w['dokumente'] ?? $e['dokumente'], $w['passwort'] ?? $e['passwort'], (string)json_encode($h), $jetzt, $rid]);
        self::vermerk($db, $rid, $wer, 'Wünsche geändert', $jetzt);
        $db->commit();
    }

    /**
     * Karte „Wünsche und Einwilligungen“ im Formular des Patienten: SMS und Erinnerungen (Offen | Ja | Nein). Es zählt nur, was jemand geändert hat
     * (vorher_…): Eine Antwort des Patienten, die inzwischen kam, überschreibt eine ältere Seite nie. „Ja“ von Hand gilt als mündlich; wer Rechnungen
     * oder Dokumente neu auf E-Mail stellt, vermerkt damit auch die mündliche Zustimmung zum Versand per E-Mail.
     */
    public static function einwilligungenAusFormular(int $rid, array $p, string $wer): void {
        foreach (['sms', 'erinnerung'] as $art) {
            $w = $p['einw_' . $art] ?? null;
            if (!in_array($w, ['', 'ja', 'nein'], true) || $w === ($p['vorher_einw_' . $art] ?? '')) continue;
            $da = self::einwilligungen((array)self::eintrag($rid))[$art];
            if ($w !== $da['stand']) self::einwilligungSetzen($rid, $w, $w === 'ja' ? 'muendlich' : 'hand', $wer, null, $art);
        }
        $neu = false;
        foreach (['rechnung', 'dokumente'] as $f) if (($p[$f] ?? '') === 'mail' && isset($p['vorher_' . $f]) && $p['vorher_' . $f] !== 'mail') $neu = true;
        if ($neu && self::einwilligungen((array)self::eintrag($rid))['email']['stand'] !== 'ja') self::einwilligungSetzen($rid, 'ja', 'muendlich', $wer);
    }

    /** Wortlaut für den Verlauf. */
    private static function einwText(string $art, string $stand, string $quelle): string {
        $was = $art === 'email' ? 'Einwilligung' : 'Einwilligung ' . self::EINW_ARTEN[$art][1];
        if ($art === 'abrechnung' && $stand === 'ja' && $quelle === 'hand') return $was . ' (liegt unterschrieben vor)';
        return match ($stand) { '' => $was . ' zurückgesetzt', 'nein' => $was . ' abgelehnt (' . self::EINW_QUELLE[$quelle] . ')',
            'geschickt' => 'Fragebogen zur Einwilligung geschickt', default => $was . ' (' . self::EINW_QUELLE[$quelle] . ')' };
    }

    /**
     * Die Einwilligungen eines Eintrags: email | sms | erinnerung | abrechnung => [stand '' | geschickt (nur email) | ja | nein, quelle, zeit, wer, schriftlich].
     * schriftlich = „ja“ aus Fragebogen oder Signatur (der Patient hat selbst gewählt und unterschrieben).
     * @return array<string, array{stand:string, quelle:string, zeit:int, wer:string, schriftlich:bool}>
     */
    public static function einwilligungen(array $e): array {
        $o = [];
        foreach (self::EINW_ARTEN as $art => [$sp]) {
            $stand = (string)($e[$sp] ?? ''); $quelle = (string)($e[$sp . '_quelle'] ?? '');
            $o[$art] = ['stand' => $stand, 'quelle' => $quelle, 'zeit' => (int)($e[$sp . '_zeit'] ?? 0), 'wer' => (string)($e[$sp . '_wer'] ?? ''),
                'schriftlich' => $stand === 'ja' && in_array($quelle, self::EINW_MODULE, true)];
        }
        return $o;
    }

    /** Nach der Abrechnung über die PVS wird nur bei Privatversicherten gefragt; sonst zeigt sie niemand an (ein vorhandener Stand bleibt gespeichert). */
    public static function abrechnungGefragt(array $e): bool {
        return (string)($e['versicherung'] ?? '') === 'privat';
    }

    /** Versicherung setzen (privat | gesetzlich | '' = Marke entfernen). */
    public static function versicherungSetzen(int $rid, string $wert, string $wer): void {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        if (!isset(self::VERSICHERUNG[$wert])) throw new \InvalidArgumentException('Ungültige Auswahl.');
        if ($wert === (string)$e['versicherung']) return;
        $db = self::schreiben();
        $jetzt = time();
        $h = ['versicherung' => ['hand', $jetzt]] + self::herkunft($e);
        $db->beginTransaction();
        $db->prepare('UPDATE patienten SET versicherung = ?, herkunft = ?, geaendert = ? WHERE rid = ?')->execute([$wert, (string)json_encode($h), $jetzt, $rid]);
        self::vermerk($db, $rid, $wer, self::versText($wert), $jetzt);
        $db->commit();
    }

    private static function versText(string $wert): string {
        return ['' => 'Versicherung wieder offen', 'privat' => 'Als privat versichert markiert', 'hzv' => 'Als HZV-Patient markiert'][$wert] ?? 'Als gesetzlich versichert vermerkt';
    }

    // ---- Daten prüfen ------------------------------------------------------------------------------------------------
    /** Patientendaten erneut prüfen nach so vielen Monaten (Praxis → Verzeichnis → Einstellungen); 0 = nie. */
    public static function pruefMonate(): int {
        $w = ($db = self::db()) ? $db->query("SELECT v FROM meta WHERE k = 'pruefung'")->fetchColumn() : false;
        return is_string($w) && ctype_digit($w) ? min(self::PRUEFUNG_MAX, (int)$w) : self::PRUEFUNG_VORGABE;
    }

    /** Formular: Zahl und Einheit (monate | jahre | nie). */
    public static function pruefungSpeichern(string $zahl, string $einheit): void {
        if (!in_array($einheit, ['monate', 'jahre', 'nie'], true) || ($einheit !== 'nie' && !preg_match('/^\d{1,2}$/D', trim($zahl)))) throw new \InvalidArgumentException('Bitte eine ganze Zahl eintragen.');
        $m = $einheit === 'nie' ? 0 : (int)trim($zahl) * ($einheit === 'jahre' ? 12 : 1);
        if ($m > self::PRUEFUNG_MAX) throw new \InvalidArgumentException('Höchstens ' . self::PRUEFUNG_MAX . ' Monate (5 Jahre).');
        self::schreiben()->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['pruefung', (string)$m]);
    }

    /** Sollen die Daten dieses Patienten (wieder) geprüft werden? Nie geprüft oder zu lange her; bei „nie“ immer false. */
    public static function pruefungFaellig(array $e, ?int $jetzt = null): bool {
        if (self::gestorben($e) !== '') return false;
        $m = self::pruefMonate();
        return $m > 0 && (int)($e['geprueft'] ?? 0) <= (int)strtotime("-$m months", $jetzt ?? time());
    }

    /** Von Hand vermerken, dass die Daten mit dem Patienten geprüft sind. */
    public static function geprueftSetzen(int $rid, string $wer, ?int $zeit = null): void {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        $zeit ??= time();
        $db = self::schreiben();
        $db->beginTransaction();
        $db->prepare("UPDATE patienten SET geprueft = ?, geprueft_quelle = 'hand', geaendert = ? WHERE rid = ?")->execute([$zeit, $zeit, $rid]);
        self::vermerk($db, $rid, $wer, 'Daten geprüft (Von Hand)', $zeit);
        $db->commit();
    }

    /** Darf ohne Rückfrage per E-Mail versendet werden? Nur mit Einwilligung aus Fragebogen oder Signatur. */
    public static function ohneRueckfrage(array $e): bool {
        return ($e['einw'] ?? '') === 'ja' && in_array($e['einw_quelle'] ?? '', ['fragebogen', 'signatur'], true);
    }

    /**
     * Fragebogen zur Einwilligung (Versand und Einwilligung) anfordern: Das Modul Fragebogen schickt ihn beim nächsten Abgleich (jede Minute)
     * per E-Mail, sonst per SMS, und meldet zurück. Nie bei schon schriftlicher Einwilligung.
     */
    public static function anfordern(int $rid, string $wer, ?int $zeit = null): void {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        if (self::gestorben($e) !== '') throw new \InvalidArgumentException('Der Patient ist verstorben.');
        if (self::ohneRueckfrage($e)) throw new \InvalidArgumentException('Der Patient hat schon schriftlich eingewilligt.');
        if ((string)$e['email'] === '' && self::handyVon($e) === '') throw new \InvalidArgumentException('Für den Fragebogen fehlt eine E-Mail-Adresse oder Handynummer.');
        if (self::eigenerKontakt($e) === ['email' => '', 'handy' => '']) throw new \InvalidArgumentException(implode(' ', array_column(self::fremdeKontakte($e), 'satz')) . ' Für den Fragebogen bitte seine eigene Adresse oder Handynummer eintragen.');
        $zeit ??= time();
        $db = self::schreiben();
        $db->beginTransaction();
        $db->prepare("UPDATE patienten SET anfrage = ?, anfrage_stand = '', geaendert = ? WHERE rid = ?")->execute([$zeit, $zeit, $rid]);
        self::vermerk($db, $rid, $wer, 'Fragebogen zur Einwilligung angefordert', $zeit);
        $db->commit();
    }

    /** Sekunden, die „Rückgängig“ nach einer Anforderung dasteht (Praxis → Texte und Signatur; 0 = aus). */
    public static function rueckSekunden(): int {
        $w = ($db = self::db()) ? $db->query("SELECT v FROM meta WHERE k = 'rueck'")->fetchColumn() : false;
        return is_string($w) && ctype_digit($w) ? min(30, (int)$w) : 10;   // = Texte::RUECK_VORGABE (die Klasse fehlt, wenn ein Modul das Verzeichnis liest)
    }

    public static function rueckMerken(int $sekunden): void {
        self::schreiben()->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['rueck', (string)$sekunden]);
    }

    /** So lange sieht das Modul Fragebogen eine neue Anforderung noch nicht: länger, als der Knopf dasteht, damit ein Klick sicher ankommt. */
    private static function anfrageWarten(): int { return ($s = self::rueckSekunden()) > 0 ? $s + 7 : 0; }

    /** Sekunden, die „Rückgängig“ nach einer Anforderung noch gezeigt wird (0 = nicht mehr). */
    public static function anfrageRest(array $e, ?int $jetzt = null): int {
        $a = (int)($e['anfrage'] ?? 0);
        $s = self::rueckSekunden();
        return $a > 0 ? max(0, min($s, $a + $s - ($jetzt ?? time()))) : 0;
    }

    /** Anforderung zurücknehmen, solange das Modul Fragebogen sie noch nicht sehen kann. false = zu spät. */
    public static function anfordernZurueck(int $rid, string $wer, ?int $jetzt = null): bool {
        $jetzt ??= time();
        $db = self::schreiben();
        $db->beginTransaction();
        $st = $db->prepare('UPDATE patienten SET anfrage = 0, geaendert = ? WHERE rid = ? AND anfrage > 0 AND anfrage > CAST(? AS INTEGER)');
        $st->execute([$jetzt, $rid, $jetzt - self::anfrageWarten() + 2]);
        $ok = $st->rowCount() === 1;
        if ($ok) self::vermerk($db, $rid, $wer, 'Fragebogen zur Einwilligung zurückgenommen, nicht verschickt', $jetzt);
        $db->commit();
        return $ok;
    }

    /** Angeforderte Fragebögen zur Einwilligung (für das Modul Fragebogen, nur lesend), älteste zuerst; ganz neue erst nach anfrageWarten(). */
    public static function anfragen(int $max = 20, ?int $jetzt = null): array {
        $db = self::db();
        if (!$db) return [];
        $st = $db->prepare("SELECT rid FROM patienten WHERE art = 'patient' AND anfrage > 0 AND gestorben = '' AND (anfrage <= ? OR anfrage > ?) ORDER BY anfrage LIMIT ?");
        $jetzt ??= time();
        $st->bindValue(1, $jetzt - self::anfrageWarten(), \PDO::PARAM_INT);
        $st->bindValue(2, $jetzt + 3600, \PDO::PARAM_INT);          // Uhr war verstellt: nicht ewig liegen lassen
        $st->bindValue(3, $max, \PDO::PARAM_INT);
        $st->execute();
        return array_values(array_filter(array_map(fn($z) => self::eintrag((int)$z['rid']), $st->fetchAll())));
    }

    // ---- Meldungen der Module --------------------------------------------------------------------------------------
    private const TITEL = ['dr', 'med', 'prof', 'dent', 'herr', 'frau', 'dipl', 'ing'];

    /** Namensvorsätze, die beim Vergleich fehlen dürfen („Jonas Muster“ = „Jonas von Muster“). */
    private const VORSATZ = ['von', 'van', 'de', 'der', 'den', 'zu', 'zur', 'vom', 'di', 'da', 'del', 'le', 'la', 'ten', 'ter'];

    /** Buchstaben mit Akzent, die je nach Programm auch ohne ihn dastehen (nur für anderePerson; suchname() kennt die häufigsten). */
    private const AKZENTE = ['â' => 'a', 'ã' => 'a', 'å' => 'a', 'ă' => 'a', 'ą' => 'a', 'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'ď' => 'd', 'đ' => 'd', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e', 'ě' => 'e', 'ğ' => 'g', 'í' => 'i', 'ì' => 'i',
        'î' => 'i', 'ï' => 'i', 'ı' => 'i', 'ł' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ň' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ő' => 'o', 'ø' => 'o', 'ř' => 'r', 'ś' => 's', 'š' => 's', 'ş' => 's', 'ș' => 's', 'ť' => 't',
        'ţ' => 't', 'ț' => 't', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ů' => 'u', 'ű' => 'u', 'ý' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z'];

    /** Wörter eines Namensteils in ihrer Reihenfolge, ohne Titel (erster Vorname = [0]). */
    private static function woerter(string $s): array {
        return array_values(array_diff(array_filter(preg_split('/[^a-z0-9]+/', self::suchname('', $s)) ?: [], fn($t) => $t !== ''), self::TITEL));
    }

    /** Namensteile ohne Titel, sortiert: „Mustermann, Dr. Max“ und „Max Mustermann“ ergeben dasselbe. */
    public static function namensTeile(string $vorname, string $nachname): array {
        $teile = preg_split('/[^a-z0-9]+/', self::suchname($vorname, $nachname)) ?: [];
        $teile = array_values(array_diff(array_filter($teile, fn($t) => $t !== ''), self::TITEL));
        sort($teile, SORT_STRING);
        return $teile;
    }

    /**
     * Patienten zu Angaben eines Moduls: Patientennummer (mit oder ohne führende Nullen) genau ein Treffer, sonst gleiches Geburtsdatum und
     * gleiche Namensteile (ohne Titel, Reihenfolge egal; zur Not nur erster und letzter Teil). null = keiner oder nicht eindeutig.
     */
    public static function finden(string $nummer, string $vorname, string $nachname, string $geburt): ?array {
        $db = self::db();
        if (!$db) return null;
        // Steht hinter der Nummer inzwischen jemand anderes (neu vergeben), ist der Gesuchte nicht dabei: Kontakt und Einwilligungen gehören einem Fremden.
        if ($nummer !== '' && ($e = self::nachPatientennummer($nummer))) return self::anderePerson(['vorname' => $vorname, 'nachname' => $nachname, 'geburt' => $geburt], $e) ? null : $e;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geburt) || trim($vorname . $nachname) === '') return null;
        $st = $db->prepare("SELECT rid, vorname, nachname FROM patienten WHERE art = 'patient' AND geburt = ? LIMIT 200");
        $st->execute([$geburt]);
        $zeilen = $st->fetchAll();
        $ich = self::namensTeile($vorname, $nachname);
        $treffer = array_values(array_filter($zeilen, fn($z) => self::namensTeile((string)$z['vorname'], (string)$z['nachname']) === $ich));
        if (count($treffer) === 1) return self::eintrag((int)$treffer[0]['rid']);
        if (count($treffer) > 1) return null;
        // Zweiter Vorname oder Namensvorsatz („von“) nur auf einer Seite: erster Vorname und Nachname (ohne Titel und Vorsatz) müssen passen.
        $ohne = static fn(array $t): array => array_values(array_diff($t, self::VORSATZ));
        $wv = self::woerter($vorname); $wn = $ohne(self::namensTeile('', $nachname));
        if (!$wv || !$wn) return null;
        $treffer = array_values(array_filter($zeilen, function ($z) use ($wv, $wn, $ohne) {
            $v = self::woerter((string)$z['vorname']);
            return $v && $v[0] === $wv[0] && $ohne(self::namensTeile('', (string)$z['nachname'])) === $wn;
        }));
        return count($treffer) === 1 ? self::eintrag((int)$treffer[0]['rid']) : null;
    }

    /** Angaben zu einem Patienten bereinigt: nummer ohne führende Nullen, vorname, nachname, geburtsdatum JJJJ-MM-TT, geschlecht ('' = nicht bekannt). */
    public static function angaben(array $p): array {
        $t = static fn(string $k): string => self::text(is_scalar($p[$k] ?? null) ? (string)$p[$k] : '', 80);
        $nr = ltrim($t('nummer'), '0');
        return ['nummer' => preg_match('/^[1-9][0-9]{0,11}$/D', $nr) ? $nr : '', 'vorname' => $t('vorname'), 'nachname' => $t('nachname'), 'geburtsdatum' => self::datum($t('geburtsdatum')), 'geschlecht' => self::geschlecht($t('geschlecht'))];
    }

    /** Eintrag des Verzeichnisses in der Form von angaben(). */
    private static function alsAngaben(array $e): array {
        return self::angaben(['nummer' => $e['nummer'], 'vorname' => $e['vorname'], 'nachname' => $e['nachname'], 'geburtsdatum' => $e['geburt'], 'geschlecht' => (string)($e['geschlecht'] ?? '')]);
    }

    /**
     * Patient der Patientenkarte: nur sicher, sonst null. Mit Nummer auf beiden Seiten muss sie gleich sein und das Geburtsdatum passen (Zahlendreher
     * in der Nummer); fehlt das Geburtsdatum, muss ein angegebener Name passen. Fehlt eine Nummer, zählt nur dieselbePerson() – finden() ist dafür zu großzügig.
     */
    public static function sicher(array $p): ?array {
        $a = self::angaben($p);
        $e = self::finden($a['nummer'], $a['vorname'], $a['nachname'], $a['geburtsdatum']);
        if (!$e || $e['art'] !== 'patient') return null;
        $b = self::alsAngaben($e);
        if ($a['nummer'] === '' || $b['nummer'] === '') return self::dieselbePerson($a, $b) ? $e : null;
        if ($a['nummer'] !== $b['nummer']) return null;
        if ($a['geburtsdatum'] !== '' && $b['geburtsdatum'] !== '') return $a['geburtsdatum'] === $b['geburtsdatum'] ? $e : null;
        $ich = self::namensTeile($a['vorname'], $a['nachname']); $er = self::namensTeile($b['vorname'], $b['nachname']);
        return !$ich || !array_diff($ich, $er) || !array_diff($er, $ich) ? $e : null;
    }

    /** Gibt es im Verzeichnis noch jemanden mit diesem Namen und Geburtsdatum? Dann darf nur die Patientennummer zuordnen. */
    public static function mehrdeutig(array $p): bool {
        $a = self::angaben($p);
        $db = self::db();
        $ich = self::namensTeile($a['vorname'], $a['nachname']);
        if (!$db || $a['geburtsdatum'] === '' || count($ich) < 2) return false;
        $st = $db->prepare("SELECT nummer, vorname, nachname FROM patienten WHERE art = 'patient' AND geburt = ? LIMIT 500");
        $st->execute([$a['geburtsdatum']]);
        $n = 0;
        foreach ($st->fetchAll() as $z) {
            if (self::namensTeile((string)$z['vorname'], (string)$z['nachname']) === $ich && ($a['nummer'] === '' || ltrim((string)$z['nummer'], '0') !== $a['nummer'])) $n++;
        }
        return $n > ($a['nummer'] === '' ? 1 : 0);
    }

    /**
     * Dieselbe Person? Zwei Patientennummern entscheiden allein (außer die Nummer gehört inzwischen klar jemand anderem, anderePerson); fehlt eine, müssen alle Namensteile UND das Geburtsdatum gleich sein. Nie raten:
     * nur Name, nur Geburtsdatum oder ein ähnlicher Name genügen nicht.
     */
    public static function dieselbePerson(array $a, array $b): bool {
        $a = self::angaben($a); $b = self::angaben($b);
        if ($a['nummer'] !== '' && $b['nummer'] !== '') return $a['nummer'] === $b['nummer'] && !self::anderePerson($a, $b);
        if ($a['geburtsdatum'] === '' || $a['geburtsdatum'] !== $b['geburtsdatum']) return false;
        $t = self::namensTeile($a['vorname'], $a['nachname']);
        return count($t) > 1 && $t === self::namensTeile($b['vorname'], $b['nachname']);
    }

    /** So lange lässt sich eine Änderung des Rechnungswegs an der Patientenkarte zurücknehmen (samt Quelle und Zeit). */
    public const RUECKWEG_FRIST = 900;

    /** Bisheriger Rechnungsweg, solange „Rückgängig“ gilt: [Wunsch, Quelle, Zeit] oder null. */
    public static function rechnungVorher(array $e, ?int $jetzt = null): ?array {
        $h = self::herkunft($e);
        $v = $h['wunsch_vorher'] ?? null;
        // Viertes Feld = Zeit der Änderung an der Karte: Kam danach ein neuer Wunsch (z. B. aus dem Fragebogen), gibt es nichts zurückzunehmen.
        return is_array($v) && count($v) === 4 && isset(self::RECHNUNG[$v[0]]) && ($h['wunsch'] ?? null) === ['hand', $v[3]] && $v[3] > ($jetzt ?? time()) - self::RUECKWEG_FRIST ? $v : null;
    }

    /** Wunsch, wie Rechnungen kommen (Patientenkarte): post, postdup oder mail; '' = nicht festgelegt. $zurueck = letzte Änderung zurücknehmen. */
    public static function rechnungSetzen(int $rid, string $wunsch, string $wer, ?int $zeit = null, bool $zurueck = false): void {
        $e = self::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es nicht mehr.');
        $zeit ??= time();
        $vorher = $zurueck ? self::rechnungVorher($e, $zeit) : null;
        if ($zurueck && !$vorher) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
        if ($vorher) $wunsch = (string)$vorher[0];
        if (!array_key_exists($wunsch, self::RECHNUNG)) throw new \InvalidArgumentException('Ungültige Auswahl.');
        $db = self::schreiben();
        $h = self::herkunft($e);
        unset($h['wunsch_vorher']);
        if ($vorher) $h['wunsch'] = [$vorher[1], $vorher[2]];
        else {
            if ((string)$e['rechnung'] !== '' && $wunsch !== '') $h['wunsch_vorher'] = [(string)$e['rechnung'], (string)($h['wunsch'][0] ?? 'hand'), (int)($h['wunsch'][1] ?? 0), $zeit];
            $h['wunsch'] = ['hand', $zeit];
        }
        $db->beginTransaction();
        $db->prepare('UPDATE patienten SET rechnung = ?, herkunft = ?, geaendert = ? WHERE rid = ?')->execute([$wunsch, (string)json_encode($h), $zeit, $rid]);
        self::vermerk($db, $rid, $wer, 'Rechnungsversand geändert', $zeit);
        $db->commit();
    }

    /** Module, die Einwilligungen ohne Rückfrage melden dürfen (der Patient hat dort selbst gewählt und unterschrieben). */
    public const EINW_MODULE = ['fragebogen', 'signatur'];

    /**
     * Eine Meldung eines Moduls übernehmen (Format in docs/MODUL-SCHNITTSTELLE.md, „Verzeichnis“). Liefert 'ok', 'neu' oder den
     * Grund, warum nichts geschah (ohne Patientendaten, fürs Protokoll).
     */
    public static function melden(array $m, string $modul, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (($m['format'] ?? null) === 1 && is_array($m['fest'] ?? null)) return self::festMelden($m['fest'], $modul);
        if (($m['format'] ?? null) !== 1 || !is_array($m['patient'] ?? null)) return 'format';
        $p = $m['patient'];
        $t = static fn(string $k, int $max = 80): string => self::text($p[$k] ?? '', $max);
        [$nr, $vor, $nach] = [ltrim($t('nummer', 12), '0'), $t('vorname'), $t('nachname')];
        $geb = self::datum($t('geburtsdatum', 20));
        if ($nr !== '' && !ctype_digit($nr)) return 'nummer';
        // nur_nummer (Aufruf aus T2med): Es zählt allein die Patientennummer. Wer nur Name und Geburtsdatum gemeinsam hat, ist jemand anderes.
        $nurNummer = ($m['nur_nummer'] ?? false) === true;
        $e = $nurNummer ? self::nachPatientennummer($nr) : self::finden($nr, $vor, $nach, $geb);
        if ($nurNummer && ($nr === '' || ($e && $e['geburt'] !== '' && $geb !== $e['geburt']))) return 'nummer';
        // Verspätete Meldung (z. B. eine Antwort auf einen Fragebogen) zu einer Nummer, die inzwischen jemand anderem gehört (finden)
        if (!$e && $nr !== '' && self::nachPatientennummer($nr)) return 'nummer';
        // Vertretungspatient (Auswertung): eine eigene Meldung, nur nach Nummer und Geburtsdatum; legt nie jemanden an
        if (array_key_exists('vertretung', $m)) {
            if ($modul !== 'auswertung' || !is_bool($m['vertretung']) || !$nurNummer) return 'format';
            if (!$e) return 'unbekannt';
            return self::vertretungSetzen((int)$e['rid'], $m['vertretung'], (self::text($m['wer'] ?? '', 80) !== '' ? self::text($m['wer'], 80) . ' (' : 'Modul (') . $modul . ')') ? 'ok' : 'gleich';
        }
        // Dazu, ob und in welchem Vertrag er bei einem anderen Arzt in der HZV ist
        if (array_key_exists('vertretung_hzv', $m)) {
            if ($modul !== 'auswertung' || !is_string($m['vertretung_hzv']) || !self::hzvGueltig($m['vertretung_hzv']) || !$nurNummer) return 'format';
            if (!$e || !self::vertretung($e)) return 'unbekannt';
            $ab = $m['vertretung_hzv_ab'] ?? self::quartal(); if (!self::quartalGueltig($ab)) return 'format';
            return self::vertretungHzvSetzen((int)$e['rid'], $m['vertretung_hzv'], (self::text($m['wer'] ?? '', 80) !== '' ? self::text($m['wer'], 80) . ' (' : 'Modul (') . $modul . ')', $ab) ? 'ok' : 'gleich';
        }
        $db = self::schreiben();
        $neu = false;
        // nur_neu (Eingabe von Hand mit Patientennummer oder GDT-Auftrag, Wunsch des Nutzers 23.12.2026): legt nur Fehlendes an, ändert sonst nichts
        $hand = ($m['hand'] ?? false) === true;
        if (($m['nur_neu'] ?? false) === true) {
            if ($e) {
                // ergaenzen (Telefon und E-Mail aus einem GDT-Auftrag): füllt nur leere Felder; was jemand von Hand geleert hat, bleibt leer
                if (!$nurNummer || ($m['ergaenzen'] ?? false) !== true) return 'gleich';
                $her = self::herkunft($e);
                $leer = static fn(string $f): bool => (string)$e[$f] === '' && ($her[$f][0] ?? '') !== 'hand';
                $m = array_intersect_key($m, ['format' => 1, 'patient' => 1, 'wer' => 1] + ($leer('email') ? ['email' => 1] : []) + ($leer('handy') ? ['handy' => 1] : []) + (!$e['telefone'] ? ['telefon' => 1] : []));
            }
            if (!$nurNummer) return 'format';
            $a = ['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb];
            $b = $e ? null : self::finden('', $vor, $nach, $geb);
            if ($b && self::dieselbePerson(['nummer' => ''] + $a, self::alsAngaben($b))) {
                if (ltrim((string)$b['nummer'], '0') === '') {
                    // Eintrag ohne Nummer: Wer sie von Hand dazu eingibt, ergänzt sie; ein GDT-Auftrag ordnet nie von selbst zu und legt auch nichts doppelt an
                    if (!$hand) return 'ohne-nummer';
                    $db->prepare("UPDATE patienten SET nummer = ?, geaendert = ? WHERE rid = ? AND ltrim(nummer, '0') = ''")->execute([$nr, $jetzt, (int)$b['rid']]);
                    self::vermerk($db, (int)$b['rid'], self::text($m['wer'] ?? '', 80) !== '' ? self::text($m['wer'], 80) : 'Modul ' . $modul, 'Patientennummer ergänzt', $jetzt);
                    return 'ergaenzt';
                }
                if ($hand) return 'andere';        // derselbe Name und dasselbe Geburtsdatum mit anderer Nummer: vermutlich vertippt
            }
        }
        if (!$e) {
            if (($m['anlegen'] ?? false) !== true || $nach === '' || $geb === '') return 'unbekannt';
            if ($nr !== '' && self::nachPatientennummer($nr)) return 'nummer';
            if ($nurNummer) {        // mehrere Einträge mit dieser Nummer (führende Nullen) findet nachPatientennummer() nicht
                $st = $db->prepare("SELECT 1 FROM patienten WHERE art = 'patient' AND ltrim(nummer, '0') = ?");
                $st->execute([$nr]);
                if ($st->fetchColumn() !== false) return 'nummer';
            }
            // Das Geschlecht zählt nur hier: beim Anlegen mit den Angaben aus T2med. An einem vorhandenen Eintrag ändert es keine Meldung.
            $db->prepare("INSERT INTO patienten (rid, id, nummer, vorname, nachname, geburt, suchname, art, quelle, hand, geschlecht, herkunft, geaendert) VALUES (" . self::RID_NEU . ", ?, ?, ?, ?, ?, ?, 'patient', 'hand', 0, ?, ?, ?)")
                ->execute(['m:' . bin2hex(random_bytes(8)), $nr, $vor, $nach, $geb, self::suchname($vor, $nach), $nurNummer ? self::geschlecht($t('geschlecht', 20)) : '', (string)json_encode(['angelegt' => [$modul, $jetzt]]), $jetzt]);
            $e = self::eintrag((int)$db->lastInsertId());
            $neu = true;
        }
        $rid = (int)$e['rid'];
        $felder = []; $was = $neu && $nurNummer ? [$hand ? 'Von Hand angelegt' : 'Angelegt mit den Angaben aus T2med'] : [];
        $h = self::herkunft($e);
        // Hat jemand vom Team Nummer oder Adresse angesehen und bestätigt (Klick am Anliegen), oder kommen die Angaben aus T2med?
        $marke = ($m['kontakt_bestaetigt'] ?? false) === true ? ['bestaetigt'] : ($nurNummer && !$hand ? ['t2med'] : []);
        $gesehen = false;
        $mail = self::email(self::text($m['email'] ?? '', self::EMAIL_MAX));
        // Was in Kasse oder Dokumente von Hand als Ziel eingetippt wurde und einem Heim gehört, wird nie die Angabe des Patienten.
        $heim = static fn(string $n): bool => $n !== '' && in_array($modul, ['telefon', 'kasse', 'dokumente'], true) && (self::fremderKontakt(['rid' => 0], $n)['fest'] ?? false);
        if ($mail !== '' && !$heim($mail) && $mail !== $e['email']) { $felder['email'] = $mail; $h['email'] = [$modul, $jetzt, ...$marke]; $was[] = 'E-Mail'; }
        elseif ($mail !== '' && $mail === $e['email'] && $marke && !self::kontaktGeprueft($e, 'email')) { $h['email'] = [$h['email'][0], $h['email'][1] ?? $jetzt, ...$marke]; $was[] = 'E-Mail-Adresse bestätigt'; $gesehen = true; }
        // Aus dem Telefon (Rückrufnummer eines Anliegens): Gehört die Nummer einer Auskunftsperson des Patienten oder einem Heim, wird sie nie seine eigene.
        $fremd = static fn(string $n): bool => $n !== '' && $modul === 'telefon' && self::fremderKontakt(['rid' => $rid], $n) !== null;
        $handy = self::handy(self::text($m['handy'] ?? '', 40));
        // Sperre: Eine Handynummer aus einem Anliegen ersetzt nie von selbst eine andere und kommt nur dazu, wenn dieselbe Nummer schon seine Telefonnummer ist (oder eben von
        // Hand als solche gemeldet wird). Sonst trüge jeder, der Name und Geburtsdatum kennt, seine eigene Nummer hier ein.
        $gesperrt = false;
        if (!$marke && $handy !== '' && $handy !== $e['handy'] && in_array($modul, ['telefon', 'homepage', 'kalender'], true)) {
            $vw = self::einstellungen()['ortsvorwahl'];
            $seine = array_map(static fn($n): string => (string)self::schluessel((string)$n, $vw), [...(array)($e['telefone'] ?? []), ...(is_string($m['telefon'] ?? null) ? [$m['telefon']] : [])]);
            $gesperrt = (string)$e['handy'] !== '' || !in_array((string)self::schluessel($handy, $vw), $seine, true);
        }
        if ($handy !== '' && !$gesperrt && !$fremd($handy) && !$heim($handy) && $handy !== $e['handy']) { $felder['handy'] = $handy; $h['handy'] = [$modul, $jetzt, ...$marke]; $was[] = 'Handy'; }
        elseif ($handy !== '' && $handy === $e['handy'] && $marke && !self::kontaktGeprueft($e, 'handy')) { $h['handy'] = [$h['handy'][0], $h['handy'][1] ?? $jetzt, ...$marke]; $was[] = 'Handynummer bestätigt'; $gesehen = true; }
        // weitere Telefonnummer des Patienten (z. B. die Rückrufnummer aus einem Anliegen): kommt nur dazu, ersetzt nie eine vorhandene
        $tel = self::text($m['telefon'] ?? '', 40);
        $telSchluessel = preg_match('/^\+?[0-9][0-9 \/()-]{4,30}$/D', $tel) ? (string)(self::schluessel($tel, self::einstellungen()['ortsvorwahl']) ?? '') : '';
        if ($fremd($tel) || $heim($tel)) $telSchluessel = '';
        if ($telSchluessel !== '') {
            $st = $db->prepare('SELECT 1 FROM telefone WHERE rid = ? AND schluessel = ?');
            $st->execute([$rid, $telSchluessel]);
            if ($st->fetchColumn() !== false) $telSchluessel = '';
            else $was[] = 'Telefonnummer';
        }
        $wunsch = false;
        foreach (['rechnung' => self::RECHNUNG, 'dokumente' => self::DOKUMENTE, 'passwort' => self::PASSWORT] as $f => $erlaubt) {
            $w = is_string($m[$f] ?? null) ? $m[$f] : '';
            if ($w !== '' && array_key_exists($w, $erlaubt) && $w !== $e[$f]) { $felder[$f] = $w; $wunsch = true; }
        }
        if ($wunsch) { $h['wunsch'] = [$modul, $jetzt]; $was[] = 'Wünsche'; }
        $alle = self::einwilligungen($e);
        // Wann der Patient geantwortet hat (freiwillig): Die Meldung kann verspätet kommen, z. B. weil der Briefkasten nicht erreichbar war.
        $mitZeit = is_int($m['zeit'] ?? null) && $m['zeit'] > 0;
        $seit = $mitZeit ? min($jetzt, $m['zeit']) : $jetzt;
        $spaet = false;
        foreach (self::EINW_ARTEN as $art => [$sp, , $feld]) {
            $einw = is_string($m[$feld] ?? null) ? $m[$feld] : '';
            if ($einw === '' || !isset(self::EINW[$einw]) || ($einw === 'geschickt' && $art !== 'email')) continue;
            // „ja“ schriftlich nur aus Fragebogen und Signatur, sonst nur ausdrücklich mündlich; ein „nein“ des Patienten gilt immer
            // (der Fragebogen meldet „mündlich“, wenn der Kontakt eines festen Links nicht belegt ist)
            $quelle = in_array($modul, self::EINW_MODULE, true) && !($einw === 'ja' && ($m['einw_quelle'] ?? '') === 'muendlich') ? $modul : (($m['einw_quelle'] ?? '') === 'muendlich' || $einw === 'nein' ? 'muendlich' : '');
            if ($art === 'abrechnung') {
                // Verrechnungsstelle: „ja“ nur mit Unterschrift aus Fragebogen oder Signatur (die melden es nur dann; ein nicht belegter Kontakt ändert daran nichts).
                if ($einw === 'ja' && !in_array($modul, self::EINW_MODULE, true)) continue;
                if (in_array($modul, self::EINW_MODULE, true)) $quelle = $modul;
                // Nie über einen neueren Stand, auch nicht mit „nein“ (Nachtrag alter Bögen); derselbe Stand noch einmal ist nichts Neues.
                $da = max($alle[$art]['zeit'], (int)($h[$sp][1] ?? 0));
                if ($mitZeit && ($da > $seit || ($da === $seit && $alle[$art]['stand'] === $einw))) continue;
            }
            // „geschickt“ überschreibt keine erteilte Einwilligung; mündlich keine schriftliche
            if ($quelle === '' || ($einw === 'geschickt' && $alle[$art]['stand'] === 'ja') || ($einw === 'ja' && $quelle === 'muendlich' && $alle[$art]['schriftlich'])) continue;
            // Nur bestätigt (der Patient sah den gespeicherten Stand und hat ihn nicht geändert): gilt nur, solange hier noch „ja“ steht
            if ($einw === 'ja' && $alle[$art]['stand'] !== 'ja' && is_array($m['bestaetigt'] ?? null) && in_array($feld, $m['bestaetigt'], true)) {
                $was[] = self::EINW_ARTEN[$art][1] . ': „Ja“ nur bestätigt, nicht übernommen, inzwischen geändert';
                $spaet = true;
                continue;
            }
            // Ein älteres „Ja“ hebt nie einen Widerruf auf, der danach vermerkt wurde (auch nicht „zurückgesetzt“); ein „Nein“ gilt immer.
            if ($einw === 'ja' && $mitZeit && in_array($alle[$art]['stand'], ['nein', ''], true) && max($alle[$art]['zeit'], (int)($h[$sp][1] ?? 0)) >= $seit) {
                $was[] = self::EINW_ARTEN[$art][1] . ': „Ja“ vom ' . date('d.m.Y H:i', $seit) . ' nicht übernommen, danach geändert';
                $spaet = true;
                continue;
            }
            $felder += [$sp => $einw, $sp . '_quelle' => $quelle, $sp . '_zeit' => $seit, $sp . '_wer' => self::text($m['wer'] ?? '', 80)];
            if ($art === 'email' && $einw !== 'geschickt' && (int)$e['anfrage'] > 0) $felder += ['anfrage' => 0, 'anfrage_stand' => ''];   // beantwortet: nichts mehr zu schicken
            $h[$sp] = [$modul, $seit];
            $was[] = self::einwText($art, $einw, $quelle);
        }
        $vers = is_string($m['versicherung'] ?? null) ? $m['versicherung'] : '';
        // „privat“ setzt die Marke; „gesetzlich“ (nur aus einem Bogen) füllt sie, solange nichts vermerkt ist – „privat“ nimmt nur jemand von Hand weg
        if ($vers !== '' && isset(self::VERSICHERUNG[$vers]) && $vers !== $e['versicherung'] && ($vers === 'privat' || (string)$e['versicherung'] === '')) { $felder['versicherung'] = $vers; $h['versicherung'] = [$modul, $jetzt]; $was[] = self::versText($vers); }
        // „Daten prüfen“: Der Patient hat seine Angaben am Tablet oder Pad bestätigt.
        if (($m['geprueft'] ?? false) === true && in_array($modul, self::EINW_MODULE, true)) {
            if ($seit >= (int)$e['geprueft']) $felder += ['geprueft' => $seit, 'geprueft_quelle' => $modul];
            $was[] = 'Daten geprüft (' . self::EINW_QUELLE[$modul] . ')';
        }
        // Fragebogen zur Einwilligung anfordern (jedes Modul, z. B. Dokumente mit einem Klick) bzw. Rückmeldung des Fragebogens dazu
        if (($m['anfordern'] ?? false) === true && !self::ohneRueckfrage($e) && ((int)$e['anfrage'] === 0 || (string)$e['anfrage_stand'] !== '')) {
            $felder += ['anfrage' => $jetzt, 'anfrage_stand' => ''];
            $was[] = 'Fragebogen zur Einwilligung angefordert';
        } elseif (($m['anfordern'] ?? null) === false && (int)$e['anfrage'] > $jetzt - self::anfrageWarten() + 2) {     // „Rückgängig“ im Modul
            $felder['anfrage'] = 0;
            $was[] = 'Fragebogen zur Einwilligung zurückgenommen, nicht verschickt';
        }
        $antwort = is_string($m['anfrage'] ?? null) ? $m['anfrage'] : '';
        if ($modul === 'fragebogen' && (int)$e['anfrage'] > 0 && ($antwort === 'erledigt' || ($antwort === 'fehler' && isset(self::ANFRAGE_GRUND[(string)($m['anfrage_grund'] ?? '')])))) {
            $felder['anfrage'] = 0;
            $felder['anfrage_stand'] = $antwort === 'fehler' ? (string)$m['anfrage_grund'] : '';
            if ($antwort === 'fehler') $was[] = 'Fragebogen zur Einwilligung nicht geschickt: ' . self::ANFRAGE_GRUND[(string)$m['anfrage_grund']];
        }
        // Neue Handynummer oder E-Mail: an der Patientenkarte „in T2med übernehmen?“ – außer die Angabe kommt gerade selbst aus T2med
        $ausT2med = $nurNummer && !$hand;
        $t2 = static function () use ($db, $rid, $e, $felder, $m, $modul, $jetzt, $ausT2med): void { self::t2Meldung($db, $rid, $e, $felder, $m, 'Modul ' . $modul, $jetzt, $ausT2med); };
        if (!$felder && $telSchluessel === '' && !$gesehen) {
            $t2();
            if ($spaet) self::vermerk($db, $rid, 'Modul ' . $modul, implode(', ', $was), $jetzt);      // nur im Verlauf: warum das „Ja“ nicht gilt
            elseif ($neu && $was) self::vermerk($db, $rid, (self::text($m['wer'] ?? '', 80) !== '' ? self::text($m['wer'], 80) . ' (' . $modul . ')' : 'Modul ' . $modul), implode(', ', $was), $jetzt);
            return $neu ? 'neu' : ($gesperrt ? 'ungeprueft' : 'gleich');
        }
        $felder['herkunft'] = (string)json_encode($h);
        $felder['geaendert'] = $jetzt;
        $db->beginTransaction();
        $db->prepare('UPDATE patienten SET ' . implode(', ', array_map(fn($f) => "$f = ?", array_keys($felder))) . ' WHERE rid = ?')->execute([...array_values($felder), $rid]);
        if ($telSchluessel !== '') $db->prepare("INSERT INTO telefone (rid, original, schluessel, art) VALUES (?, ?, ?, '')")->execute([$rid, $tel, $telSchluessel]);
        self::vermerk($db, $rid, self::text($m['wer'] ?? '', 80) !== '' ? self::text($m['wer'], 80) . ' (' . $modul . ')' : 'Modul ' . $modul, implode(', ', $was), $jetzt);
        $t2();
        $db->commit();
        return $neu ? 'neu' : 'ok';
    }

    // ---- Handynummer und E-Mail, die in T2med noch fehlen (gemeinsamer Merker aller Module, Patientenkarte) ------------------------
    /** Felder des Merkers und ihr Name in der Frage; Festnetznummern gehören bewusst nicht dazu. */
    public const T2MED_FELDER = ['handy' => 'Handynummer', 'email' => 'E-Mail-Adresse'];

    /** Kennung eines offenen Werts für die Schritte an der Karte: So zählt ein Klick nur für den Wert, den die Person gesehen hat. */
    public static function t2Kennung(string $feld, string $wert): string { return substr(hash('sha256', $feld . '|' . $wert), 0, 16); }

    /**
     * Was für diesen Patienten in T2med noch fehlt, höchstens ein Wert je Feld: feld, wert, kennung, zeit. Nur mit Patientennummer und Geburtsdatum (ohne sie
     * lässt sich in T2med nichts sicher zuordnen) und nur, was so auch im Verzeichnis gilt. Nie die Nummer einer Auskunftsperson oder eines Heims, auch wenn sie als
     * Handynummer des Patienten eingetragen ist. Schon gemeldet, aber noch nicht übernommen: zählt als erledigt.
     * @return list<array{feld:string,wert:string,kennung:string,zeit:int}>
     */
    public static function t2medOffen(array $e): array {
        $db = self::db();
        if (!$db || ($e['art'] ?? '') !== 'patient' || ltrim((string)$e['nummer'], '0') === '' || (string)$e['geburt'] === '') return [];
        $st = $db->prepare("SELECT feld, wert, zeit FROM t2med_offen WHERE rid = ? AND stand = '' ORDER BY feld DESC");
        $st->execute([(int)$e['rid']]);
        $o = array_values(array_filter($st->fetchAll(), static fn(array $z): bool => isset(self::T2MED_FELDER[$z['feld']]) && self::t2Gilt($e, (string)$z['feld']) === $z['wert']
            && self::fremderKontakt($e, (string)$z['wert']) === null));          // die Nummer der Tochter oder des Heims ist nie die des Patienten
        if (!$o) return [];
        $weg = [];
        foreach (array_slice(@glob(self::$meldungen . '/*.json') ?: [], 0, 200) as $datei) {
            $m = is_link($datei) ? null : json_decode((string)@file_get_contents($datei, false, null, 0, 16384), true);
            if (!is_array($m['t2med'] ?? null) || !is_array($m['patient'] ?? null) || !self::dieselbePerson(self::angaben($m['patient']), self::alsAngaben($e))) continue;
            foreach (self::T2MED_FELDER as $feld => $_) foreach (self::t2Werte($feld, [...(array)($m['t2med']['steht'][$feld] ?? []), $m['t2med']['nein'][$feld] ?? '']) as $w) $weg[$feld . '|' . $w] = true;
        }
        return array_values(array_map(static fn(array $z): array => ['feld' => $z['feld'], 'wert' => $z['wert'], 'kennung' => self::t2Kennung($z['feld'], $z['wert']), 'zeit' => (int)$z['zeit']],
            array_filter($o, static fn(array $z): bool => !isset($weg[$z['feld'] . '|' . $z['wert']]))));
    }

    /** Hat jemand an der Karte entschieden, dass genau dieser Wert nicht in T2med kommt? (Auch, wenn die Meldung noch auf den Dienst wartet.) */
    public static function t2medNein(array $e, string $feld, string $wert): bool {
        $db = self::db();
        $w = isset(self::T2MED_FELDER[$feld]) ? (self::t2Werte($feld, [$wert])[0] ?? '') : '';
        if (!$db || $w === '') return false;
        $st = $db->prepare("SELECT 1 FROM t2med_offen WHERE rid = ? AND feld = ? AND wert = ? AND stand = 'nein'");
        $st->execute([(int)$e['rid'], $feld, $w]);
        return (bool)$st->fetchColumn();
    }

    /** Schritt an der Karte: nein | erledigt | '' (Rückgängig). Liefert false, wenn es diesen Wert dort nicht (mehr) gibt. „Nein“ gilt für genau diesen Wert dauerhaft. */
    public static function t2medSetzen(int $rid, string $feld, string $kennung, string $stand, string $wer): bool {
        if (!isset(self::T2MED_FELDER[$feld]) || !in_array($stand, ['', 'nein', 'erledigt'], true)) throw new \InvalidArgumentException('Unbekannter Schritt.');
        $db = self::schreiben();
        $st = $db->prepare('SELECT wert, stand FROM t2med_offen WHERE rid = ? AND feld = ?');
        $st->execute([$rid, $feld]);
        foreach ($st->fetchAll() as $z) {
            if (!hash_equals(self::t2Kennung($feld, (string)$z['wert']), $kennung)) continue;
            if ($z['stand'] === $stand) return true;
            $db->beginTransaction();
            $db->prepare('UPDATE t2med_offen SET stand = ?, zeit = ?, wer = ? WHERE rid = ? AND feld = ? AND wert = ?')->execute([$stand, time(), mb_substr($wer, 0, 80), $rid, $feld, $z['wert']]);
            self::vermerk($db, $rid, $wer, ['' => 'Zurückgenommen: ' . self::T2MED_FELDER[$feld] . ' für T2med wieder offen', 'nein' => self::T2MED_FELDER[$feld] . ' nicht in T2med übernehmen',
                'erledigt' => self::T2MED_FELDER[$feld] . ' in T2med eingetragen'][$stand]);
            $db->commit();
            return true;
        }
        return false;
    }

    /** Der Wert, der für den Patienten gerade gilt (Handynummer notfalls aus seinen Telefonnummern). */
    private static function t2Gilt(array $e, string $feld): string { return $feld === 'handy' ? self::handyVon($e) : (string)$e['email']; }

    /** Werte eines Felds in der Schreibweise des Verzeichnisses, ohne Ungültiges. @return list<string> */
    private static function t2Werte(string $feld, array $roh): array {
        $o = [];
        foreach (array_slice($roh, 0, 20) as $w) if (is_string($w) && ($x = $feld === 'handy' ? self::handy($w) : self::email($w)) !== '') $o[] = $x;
        return $o;
    }

    /** Ein Feld hat jetzt diesen Wert ('' = geleert): Der frühere offene Wert ist hinfällig, der neue offen – außer jemand hat ihn schon mit „Nein“ oder „Erledigt“ beantwortet. */
    private static function t2Merken(\PDO $db, int $rid, string $feld, string $wert, string $wer, int $jetzt, ?array $alt = null): void {
        $db->prepare("DELETE FROM t2med_offen WHERE rid = ? AND feld = ? AND stand = '' AND wert <> ?")->execute([$rid, $feld, $wert]);
        if ($wert === '') return;
        // Unverändert aus der Liste von T2med, und dort steht die Nummer schon unter den Telefonnummern
        if ($feld === 'handy' && $alt && $alt['quelle'] === 't2med' && (int)$alt['hand'] === 0 && in_array($wert, self::t2Werte('handy', (array)($alt['telefone'] ?? [])), true)) return;
        $db->prepare("INSERT OR IGNORE INTO t2med_offen (rid, feld, wert, stand, zeit, wer) VALUES (?, ?, ?, '', ?, ?)")->execute([$rid, $feld, $wert, $jetzt, mb_substr($wer, 0, 80)]);
    }

    /**
     * Angaben einer Meldung zu T2med: t2med.steht = {handy: [], email: []} steht dort schon (Frage verschwindet), t2med.offen = {handy, email} fehlt dort nachweislich
     * (nur, wenn der Wert auch im Verzeichnis gilt), t2med.nein = {handy, email} für diesen Wert nie fragen. Ein geänderter Wert ist auch ohne Angabe offen.
     */
    private static function t2Meldung(\PDO $db, int $rid, array $alt, array $felder, array $m, string $wer, int $jetzt, bool $ausT2med): void {
        $t = is_array($m['t2med'] ?? null) ? $m['t2med'] : [];
        foreach (self::T2MED_FELDER as $feld => $_) {
            if (isset($felder[$feld]) && !$ausT2med) self::t2Merken($db, $rid, $feld, $felder[$feld], $wer, $jetzt, $alt);
            foreach (self::t2Werte($feld, [$t['offen'][$feld] ?? null]) as $w) if ($w === self::t2Gilt($felder + $alt, $feld)) self::t2Merken($db, $rid, $feld, $w, $wer, $jetzt, $alt);
            foreach (self::t2Werte($feld, [$t['nein'][$feld] ?? null]) as $w)
                $db->prepare("INSERT INTO t2med_offen (rid, feld, wert, stand, zeit, wer) VALUES (?, ?, ?, 'nein', ?, ?) ON CONFLICT(rid, feld, wert) DO UPDATE SET stand = 'nein', zeit = excluded.zeit, wer = excluded.wer WHERE stand = ''")->execute([$rid, $feld, $w, $jetzt, $wer]);
            foreach (self::t2Werte($feld, is_array($t['steht'][$feld] ?? null) ? $t['steht'][$feld] : []) as $w) {
                $weg = $db->prepare("DELETE FROM t2med_offen WHERE rid = ? AND feld = ? AND wert = ? AND stand = ''");
                $weg->execute([$rid, $feld, $w]);
                if ($weg->rowCount() > 0 && !isset($felder[$feld])) self::vermerk($db, $rid, $wer, self::T2MED_FELDER[$feld] . ' steht in T2med', $jetzt);
                self::t2Steht($db, $rid, $feld, $w);
            }
        }
    }

    /** Dieser Wert steht nachweislich in T2med: Kam er hier nur aus einem Anliegen oder Fragebogen, gilt er damit als hinterlegt (seineNummer). */
    private static function t2Steht(\PDO $db, int $rid, string $feld, string $wert): void {
        $st = $db->prepare('SELECT herkunft FROM patienten WHERE rid = ? AND ' . ($feld === 'handy' ? 'handy' : 'email') . ' = ?');
        $st->execute([$rid, $wert]);
        $h = self::herkunft(['herkunft' => (string)$st->fetchColumn()]);
        if (!in_array($h[$feld][0] ?? '', self::UNGEPRUEFT, true) || isset($h[$feld][2])) return;
        $h[$feld][2] = 't2med';
        $db->prepare('UPDATE patienten SET herkunft = ? WHERE rid = ?')->execute([(string)json_encode($h), $rid]);
    }

    /** Nach dem Einlesen der Liste aus T2med: Was dort jetzt steht oder im Verzeichnis nicht mehr gilt, ist nicht mehr offen. */
    private static function t2Abgleich(\PDO $db): void {
        $weg = $db->prepare("DELETE FROM t2med_offen WHERE rid = ? AND feld = ? AND wert = ? AND stand = ''");
        $zeilen = $db->query("SELECT o.rid, o.feld, o.wert, p.email AS p_email, i.email, i.nummern FROM t2med_offen o JOIN patienten p ON p.rid = o.rid LEFT JOIN imp i ON i.nummer = p.nummer AND i.nummer <> '' WHERE o.stand = ''")->fetchAll();
        foreach ($zeilen as $z) {
            $da = $z['feld'] === 'email' ? [(string)$z['email']] : array_column((array)json_decode((string)$z['nummern'], true), 'original');
            if (in_array($z['wert'], self::t2Werte((string)$z['feld'], $da), true) || ($z['feld'] === 'email' && $z['wert'] !== $z['p_email'])) $weg->execute([$z['rid'], $z['feld'], $z['wert']]);
            if (in_array($z['wert'], self::t2Werte((string)$z['feld'], $da), true)) self::t2Steht($db, (int)$z['rid'], (string)$z['feld'], (string)$z['wert']);
        }
    }

    /**
     * Meldungen der Module aus dem Ordner übernehmen (Dienst praxisherz-patienten, als ph-core). Das Modul ergibt sich aus dem Besitzer der
     * Datei (ph-<modul>), nie aus dem Inhalt; nur Module aus $erlaubt (Verbindung „patienten“). Jede Datei wird danach gelöscht.
     * @param list<string> $erlaubt
     * @return array<string,int> Zahl je Ergebnis
     */
    public static ?\Closure $besitzerVon = null;       // Tests: Datei → Modul

    public static function meldungen(array $erlaubt, int $max = 500): array {
        $o = [];
        foreach (array_slice(glob(self::$meldungen . '/*.json') ?: [], 0, $max) as $datei) {
            $erg = 'datei';
            $pdf = substr($datei, 0, -5) . '.pdf';       // nur bei unterschriebenen Dokumenten (auskunft); wird vor der Meldung geschrieben
            try {
                if (is_link($datei) || !is_file($datei) || !preg_match('/^[a-z0-9-]{1,40}\.json$/D', basename($datei)) || (int)filesize($datei) > 16384) continue;
                $modul = self::$besitzerVon ? (self::$besitzerVon)($datei) : self::besitzer($datei);
                if ($modul === '' || !in_array($modul, $erlaubt, true)) { $erg = 'fremd'; continue; }
                $m = json_decode((string)file_get_contents($datei), true);
                $erg = !is_array($m) ? 'format' : (is_array($m['auskunft'] ?? null) ? self::auskunftVomPad($m, $modul, $pdf) : self::melden($m, $modul));
            } catch (\Throwable) {
                $erg = 'fehler';
            } finally {
                @unlink($datei);
                @unlink($pdf);
                $o[$erg] = ($o[$erg] ?? 0) + 1;
            }
        }
        foreach (glob(self::$meldungen . '/*.pdf') ?: [] as $datei) if ((int)@filemtime($datei) < time() - 3600) @unlink($datei);      // zu keiner Meldung gehörig
        foreach (glob(self::auskunftOrdner() . '/*.teil') ?: [] as $teil) if ((int)@filemtime($teil) < time() - 3600) @unlink($teil);        // abgebrochenes Hochladen
        return $o;
    }

    private static function besitzer(string $datei): string {
        $uid = @fileowner($datei);
        $n = $uid !== false && function_exists('posix_getpwuid') ? (posix_getpwuid($uid)['name'] ?? '') : '';
        return preg_match('/^ph-([a-z][a-z0-9_]{1,31})$/D', $n, $x) ? $x[1] : '';
    }

    public static function entfernen(int $rid, string $wer = ''): void {
        $db = self::db();
        if (!$db) return;
        $db->beginTransaction();
        $db->prepare('DELETE FROM telefone WHERE rid = ?')->execute([$rid]);
        $db->prepare('DELETE FROM bereiche WHERE rid = ?')->execute([$rid]);
        self::bewohnerLoesen($db, 'heim', $rid, $wer);
        $db->prepare('DELETE FROM verlauf WHERE rid = ?')->execute([$rid]);
        $db->prepare('DELETE FROM patienten WHERE rid = ?')->execute([$rid]);
        $db->commit();
        self::auskunftAufraeumen();
        self::vorschauVerwerfen();
    }

    // ---- Notizzettel am Patienten (Übersicht des Patienten, klein an der Patientenkarte) ------------------------------------
    public const NOTIZ_MAX = 200;
    public const NOTIZEN_MAX = 10;

    /** Notizzettel eines Patienten, neueste zuerst: nid, zeit, wer, text. @return list<array> */
    public static function notizen(int $rid): array {
        $db = self::db();
        if (!$db) return [];
        $st = $db->prepare('SELECT nid, zeit, wer, text FROM notizen WHERE rid = ? ORDER BY zeit DESC, nid DESC LIMIT ' . self::NOTIZEN_MAX);
        $st->execute([$rid]);
        return $st->fetchAll();
    }

    /** Notizzettel schreiben. $sendung = Zufallskennung des Formulars: Kommt sie noch einmal (Doppelklick), bleibt es bei einem Zettel. Liefert seine Kennung. */
    public static function notizSpeichern(int $rid, string $text, string $wer, string $sendung = '', ?int $zeit = null): int {
        $text = self::text($text, 2000);
        if ($text === '') throw new \InvalidArgumentException('Bitte erst etwas aufschreiben.');
        if (mb_strlen($text) > self::NOTIZ_MAX) throw new \InvalidArgumentException('Ein Notizzettel hat höchstens ' . self::NOTIZ_MAX . ' Zeichen.');
        $sendung = preg_match('/^[a-f0-9]{32}$/D', $sendung) ? $sendung : '';
        $db = self::schreiben();
        $db->exec('BEGIN IMMEDIATE');
        try {
            $st = $db->prepare('SELECT nid FROM notizen WHERE rid = ? AND sendung = ?');
            $st->execute([$rid, $sendung]);
            $nid = $sendung !== '' ? (int)$st->fetchColumn() : 0;
            if ($nid === 0) {
                $st = $db->prepare("SELECT (SELECT COUNT(*) FROM patienten WHERE rid = ? AND art = 'patient') AS da, (SELECT COUNT(*) FROM notizen WHERE rid = ?) AS n");
                $st->execute([$rid, $rid]);
                $z = $st->fetch();
                if ((int)$z['da'] !== 1) throw new \InvalidArgumentException('Diesen Patienten gibt es im Verzeichnis nicht mehr.');
                if ((int)$z['n'] >= self::NOTIZEN_MAX) throw new \InvalidArgumentException('Höchstens ' . self::NOTIZEN_MAX . ' Notizzettel je Patient. Bitte erst einen entfernen.');
                $db->prepare('INSERT INTO notizen (rid, zeit, wer, text, sendung) VALUES (?, ?, ?, ?, ?)')->execute([$rid, $zeit ?? time(), mb_substr($wer, 0, 80), $text, $sendung]);
                $nid = (int)$db->lastInsertId();
                self::vermerk($db, $rid, $wer, 'Notizzettel geschrieben', $zeit);
            }
            $db->exec('COMMIT');
        } catch (\Throwable $e) {
            $db->exec('ROLLBACK');
            throw $e;
        }
        return $nid;
    }

    /** Notizzettel entfernen; false = war schon weg. */
    public static function notizEntfernen(int $rid, int $nid, string $wer): bool {
        $db = self::schreiben();
        $db->exec('BEGIN IMMEDIATE');
        $st = $db->prepare('DELETE FROM notizen WHERE rid = ? AND nid = ?');
        $st->execute([$rid, $nid]);
        $da = $st->rowCount() > 0;
        if ($da) self::vermerk($db, $rid, $wer, 'Notizzettel entfernt');
        $db->exec('COMMIT');
        return $da;
    }

    // ---- Auskunftspersonen („Wer darf Auskunft bekommen?“) --------------------------------------------------------------------
    public const AUSKUNFT_MAX = 10;
    /** Verhältnis zum Patienten; art_text = eigenes Wort dafür („Ehefrau“), bei „andere“ Pflicht. */
    public const AUSKUNFT_ARTEN = ['ehe' => 'Ehepartner/in', 'kind' => 'Kind', 'eltern' => 'Elternteil', 'betreuer' => 'Betreuer/in', 'bevollmaechtigt' => 'Bevollmächtigte/r', 'pflegedienst' => 'Pflegedienst', 'andere' => 'Andere'];
    public const AUSKUNFT_UMFANG = ['alles' => 'Alles', 'termine' => 'Nur Termine und Rezepte'];
    public const AUSKUNFT_NACHWEIS = ['pad' => 'am Pad unterschrieben', 'pdf' => 'unterschrieben (PDF)'];
    public const AUSKUNFT_PDF_MAX = 10 * 1024 * 1024;
    /** So lange wartet ein Auftrag ans Unterschriftenpad auf die Unterschrift (Tage). */
    public const AUSKUNFT_WARTEN = 14;

    /** Einträge aus der Datenbank um die abgeleiteten Angaben ergänzen: wer (Verhältnis als Wort), stand gilt | kuenftig | abgelaufen | widerrufen, passt (Unterschrift gilt für die heutige Fassung), wartet (liegt am Pad). */
    private static function auskunftZeile(array $z, ?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $z['aid'] = (int)$z['aid'];
        $z['wer'] = $z['art_text'] !== '' ? (string)$z['art_text'] : (self::AUSKUNFT_ARTEN[$z['art']] ?? '');
        $z['stand'] = match (true) {
            $z['widerrufen'] !== '' => 'widerrufen',
            $z['bis'] !== '' && $z['bis'] < $heute => 'abgelaufen',
            $z['ab'] > $heute => 'kuenftig',
            default => 'gilt',
        };
        $z['passt'] = $z['nachweis'] !== '' && $z['nachweis_fuer'] === self::auskunftFuer($z);
        $z['wartet'] = $z['auftrag'] !== '' && (int)$z['auftrag_zeit'] > time() - self::AUSKUNFT_WARTEN * 86400;
        return $z;
    }

    /** Was unterschrieben wurde: Ändert sich danach Name, Umfang oder Ende, gilt die Unterschrift nicht mehr für diese Fassung. */
    private static function auskunftFuer(array $z): string { return substr(hash('sha256', json_encode([(string)$z['name'], (string)$z['umfang'], (string)$z['bis']], JSON_THROW_ON_ERROR)), 0, 32); }

    /** Auskunftspersonen eines Patienten: erst die gültigen, dann künftige, abgelaufene und widerrufene. Nie eine Aussage ohne Prüfung von `stand`. @return list<array> */
    public static function auskunftVon(int $rid, ?string $heute = null): array {
        $db = self::db();
        if (!$db) return [];
        $st = $db->prepare('SELECT * FROM auskunft WHERE rid = ? ORDER BY aid LIMIT 50');
        $st->execute([$rid]);
        $o = array_map(static fn(array $z): array => self::auskunftZeile($z, $heute), $st->fetchAll());
        $folge = array_flip(['gilt', 'kuenftig', 'abgelaufen', 'widerrufen']);
        usort($o, static fn(array $a, array $b): int => $folge[$a['stand']] <=> $folge[$b['stand']] ?: $a['aid'] <=> $b['aid']);
        return $o;
    }

    /**
     * Für welche Patienten darf, wer von dieser Nummer anruft, gerade Auskunft bekommen? Je Zeile aid, rid, name (Auskunftsperson), wer, umfang, patient (der Eintrag
     * mit seinen Nummern). Nur gültige. Eigene Funktion und nie Teil von nachNummer()/alleNachNummer(): Der Anrufer ist nicht der Patient, zugeordnet wird nur von Hand.
     * Die eigene Nummer eines Patienten geht vor – das entscheidet, wer fragt (erst alleNachNummer(), dann hier). Haben mehrere Auskunftspersonen eines Patienten
     * dieselbe Nummer, weiß niemand, wer anruft: name nennt dann alle („Anna Beispiel oder Tom Muster“), wer ist leer, umfang der engste. @return list<array>
     */
    public static function auskunftZurNummer(string $nummer, int $max = 10, ?string $heute = null): array {
        $db = self::db();
        $k = $db ? self::schluessel($nummer, self::einstellungen()['ortsvorwahl']) : null;
        if ($k === null) return [];
        $heute ??= date('Y-m-d');
        $st = $db->prepare("SELECT a.aid, a.rid, a.name, a.art, a.art_text, a.umfang FROM auskunft a JOIN patienten p ON p.rid = a.rid
            WHERE a.schluessel = ? AND a.widerrufen = '' AND a.ab <= ? AND (a.bis = '' OR a.bis >= ?) ORDER BY p.nachname, p.vorname, a.aid LIMIT " . max(1, min(50, $max)));
        $st->execute([$k, $heute, $heute]);
        $o = [];
        foreach ($st->fetchAll() as $z) {
            if (isset($o[$z['rid']])) {
                $da = &$o[$z['rid']];
                $da['name'] .= ' oder ' . $z['name'];
                $da['wer'] = '';
                if ($z['umfang'] !== 'alles') $da['umfang'] = (string)$z['umfang'];
                unset($da);
            } elseif ($p = self::eintrag((int)$z['rid'])) $o[$z['rid']] = ['aid' => (int)$z['aid'], 'rid' => (int)$z['rid'], 'name' => (string)$z['name'], 'wer' => $z['art_text'] !== '' ? (string)$z['art_text'] : (self::AUSKUNFT_ARTEN[$z['art']] ?? ''),
                'umfang' => (string)$z['umfang'], 'patient' => $p];
        }
        return array_values($o);
    }

    /** Gehört diese Nummer einer Auskunftsperson des Patienten (auch einer früheren)? Dann ist sie nicht seine eigene. */
    public static function auskunftNummer(int $rid, string $nummer): bool {
        $db = self::db();
        $k = $db ? self::schluessel($nummer, self::einstellungen()['ortsvorwahl']) : null;
        if ($k === null) return false;
        $st = $db->prepare('SELECT 1 FROM auskunft WHERE rid = ? AND schluessel = ?');
        $st->execute([$rid, $k]);
        return $st->fetchColumn() !== false;
    }

    /** Eine Änderung an den Auskunftspersonen: Patient muss da sein, alles in einer Schreibsperre, Verlauf ohne Namen und Nummern. */
    private static function auskunftAendern(int $rid, string $wer, callable $tun): mixed {
        $db = self::schreiben();
        $db->exec('BEGIN IMMEDIATE');
        try {
            $st = $db->prepare("SELECT 1 FROM patienten WHERE rid = ? AND art = 'patient'");
            $st->execute([$rid]);
            if ($st->fetchColumn() === false) throw new \InvalidArgumentException('Diesen Patienten gibt es im Verzeichnis nicht mehr.');
            [$erg, $was] = $tun($db);
            if ($was !== '') self::vermerk($db, $rid, $wer, $was);
            $db->exec('COMMIT');
        } catch (\Throwable $e) {
            $db->exec('ROLLBACK');
            throw $e;
        }
        return $erg;
    }

    private static function auskunftEine(\PDO $db, int $rid, int $aid): array {
        $st = $db->prepare('SELECT * FROM auskunft WHERE rid = ? AND aid = ?');
        $st->execute([$rid, $aid]);
        return $st->fetch() ?: throw new \InvalidArgumentException('Diese Auskunftsperson gibt es nicht mehr. Bitte die Seite neu laden.');
    }

    /** Auskunftsperson eintragen ($aid = 0) oder ändern: name, art, art_text, telefon, umfang, notiz, ab, bis (TT.MM.JJJJ); sendung gegen Doppelklick. Liefert ihre Kennung. */
    public static function auskunftSpeichern(int $rid, int $aid, array $p, string $wer): int {
        $name = self::text($p['name'] ?? '', 80);
        if ($name === '') throw new \InvalidArgumentException('Bitte den Namen der Auskunftsperson eintragen.');
        $art = is_string($p['art'] ?? null) ? $p['art'] : '';
        if (!isset(self::AUSKUNFT_ARTEN[$art])) throw new \InvalidArgumentException('Bitte das Verhältnis zum Patienten wählen.');
        $artText = self::text($p['art_text'] ?? '', 40);
        if ($art === 'andere' && $artText === '') throw new \InvalidArgumentException('Bei „Andere“ bitte eintragen, wer die Person ist (z. B. „Nachbarin“).');
        $umfang = is_string($p['umfang'] ?? null) ? $p['umfang'] : 'alles';
        if (!isset(self::AUSKUNFT_UMFANG[$umfang])) throw new \InvalidArgumentException('Ungültige Auswahl.');
        $tel = self::text($p['telefon'] ?? '', 40);
        if ($tel !== '' && (!preg_match('/^\+?[0-9 ()\/.-]{3,40}$/D', $tel) || strlen(preg_replace('/\D/', '', $tel) ?? '') < 3)) throw new \InvalidArgumentException('Telefonnummer der Auskunftsperson: nur Ziffern, Leerzeichen, + ( ) / . und -.');
        $tage = [];
        foreach (['ab' => 'Gültig ab', 'bis' => 'Gültig bis'] as $f => $wort) {
            $roh = self::text($p[$f] ?? '', 20);
            $tage[$f] = $roh === '' ? '' : self::datum($roh);
            if ($roh !== '' && $tage[$f] === '') throw new \InvalidArgumentException($wort . ': bitte als TT.MM.JJJJ.');
        }
        if ($tage['ab'] === '') $tage['ab'] = date('Y-m-d');
        if ($tage['bis'] !== '' && $tage['bis'] < $tage['ab']) throw new \InvalidArgumentException('„Gültig bis“ liegt vor „Gültig ab“.');
        $sendung = is_string($p['sendung'] ?? null) && preg_match('/^[a-f0-9]{32}$/D', $p['sendung']) ? $p['sendung'] : '';
        $werte = [$name, $art, $artText, $tel, self::schluessel($tel, self::einstellungen()['ortsvorwahl']) ?? '', $umfang, self::text($p['notiz'] ?? '', 120), $tage['ab'], $tage['bis'], time()];
        return self::auskunftAendern($rid, $wer, static function (\PDO $db) use ($rid, $aid, $werte, $sendung): array {
            if ($aid > 0) {
                self::auskunftEine($db, $rid, $aid);
                $db->prepare('UPDATE auskunft SET name = ?, art = ?, art_text = ?, telefon = ?, schluessel = ?, umfang = ?, notiz = ?, ab = ?, bis = ?, geaendert = ? WHERE aid = ?')->execute([...$werte, $aid]);
                return [$aid, 'Auskunftsperson geändert'];
            }
            $st = $db->prepare("SELECT COUNT(*) AS n, MAX(CASE WHEN sendung = ? AND sendung <> '' THEN aid END) AS da FROM auskunft WHERE rid = ?");
            $st->execute([$sendung, $rid]);
            $z = $st->fetch();
            if ((int)$z['da'] > 0) return [(int)$z['da'], ''];
            if ((int)$z['n'] >= self::AUSKUNFT_MAX) throw new \InvalidArgumentException('Höchstens ' . self::AUSKUNFT_MAX . ' Auskunftspersonen je Patient. Bitte erst einen alten Eintrag löschen.');
            $db->prepare('INSERT INTO auskunft (name, art, art_text, telefon, schluessel, umfang, notiz, ab, bis, geaendert, rid, sendung) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([...$werte, $rid, $sendung]);
            return [(int)$db->lastInsertId(), 'Auskunftsperson eingetragen'];
        });
    }

    /** Widerruf vermerken ($tag TT.MM.JJJJ, leer = heute): ab sofort keine Auskunft mehr, der Eintrag bleibt in der Liste. $zurueck = Versehen, wieder erlauben. */
    public static function auskunftWiderrufen(int $rid, int $aid, string $wer, string $tag = '', bool $zurueck = false): void {
        $d = trim($tag) === '' ? date('Y-m-d') : self::datum($tag);
        if ($d === '') throw new \InvalidArgumentException('Widerrufen am: bitte als TT.MM.JJJJ.');
        if ($d > date('Y-m-d')) throw new \InvalidArgumentException('Der Widerruf gilt sofort. Für ein späteres Ende bitte „Gültig bis“ eintragen.');
        self::auskunftAendern($rid, $wer, static function (\PDO $db) use ($rid, $aid, $d, $zurueck): array {
            $a = self::auskunftEine($db, $rid, $aid);
            if (($a['widerrufen'] === '') === $zurueck) return [null, ''];
            // Ein Auftrag am Pad gilt nach dem Widerruf nicht mehr: Sonst trüge eine alte Unterschrift sich danach wieder ein.
            $db->prepare("UPDATE auskunft SET widerrufen = ?, auftrag = '', geaendert = ? WHERE aid = ?")->execute([$zurueck ? '' : $d, time(), $aid]);
            return [null, $zurueck ? 'Widerruf der Auskunft zurückgenommen' : 'Auskunft widerrufen'];
        });
    }

    public static function auskunftLoeschen(int $rid, int $aid, string $wer): void {
        self::auskunftAendern($rid, $wer, static function (\PDO $db) use ($rid, $aid): array {
            $st = $db->prepare('DELETE FROM auskunft WHERE rid = ? AND aid = ?');
            $st->execute([$rid, $aid]);
            return [null, $st->rowCount() > 0 ? 'Auskunftsperson gelöscht' : ''];
        });
        self::auskunftAufraeumen();
    }

    /** Ordner der unterschriebenen PDFs: nur für die Basis (0700), die Module lesen ihn nie. */
    public static function auskunftOrdner(): string { return self::ordner() . '/auskunft'; }

    /** Prüfen, ob eine Datei wirklich ein PDF in erlaubter Größe ist (Kopf und Ende, nicht der Dateiname). */
    private static function auskunftIstPdf(string $datei): bool {
        $n = is_link($datei) || !is_file($datei) ? 0 : (int)filesize($datei);
        if ($n < 20 || $n > self::AUSKUNFT_PDF_MAX) return false;
        return (string)file_get_contents($datei, false, null, 0, 5) === '%PDF-' && str_contains((string)file_get_contents($datei, false, null, max(0, $n - 2048)), '%%EOF');
    }

    /** Unterschriebenes PDF an die Person hängen (ersetzt ein vorhandenes). $quelle wird kopiert, der Name hier ist zufällig. $art pad | pdf; $kennung = Auftrag ans Pad. */
    private static function auskunftAblegen(int $rid, int $aid, string $quelle, string $art, string $wer, string $kennung = ''): void {
        if (!self::auskunftIstPdf($quelle)) throw new \InvalidArgumentException('Das ist kein lesbares PDF (oder es ist größer als ' . (self::AUSKUNFT_PDF_MAX >> 20) . ' MB).');
        $ordner = self::auskunftOrdner();
        if (!is_dir($ordner) && !@mkdir($ordner, 0700) && !is_dir($ordner)) throw new \RuntimeException('Der Ordner für unterschriebene PDFs lässt sich nicht anlegen.');
        @chmod($ordner, 0700);
        $name = bin2hex(random_bytes(16));
        $ziel = "$ordner/$name.pdf";
        try {
            self::auskunftAendern($rid, $wer, static function (\PDO $db) use ($rid, $aid, $quelle, $art, $kennung, $name, $ziel): array {
                $a = self::auskunftEine($db, $rid, $aid);
                if ($kennung !== '' && !hash_equals((string)$a['auftrag'], $kennung)) throw new \InvalidArgumentException('Der Auftrag gilt nicht mehr.');
                $alt = umask(0077);
                $ok = copy($quelle, $ziel);
                umask($alt);
                if (!$ok || !chmod($ziel, 0600)) throw new \RuntimeException('Das PDF lässt sich nicht speichern.');
                $db->prepare("UPDATE auskunft SET nachweis = ?, datei = ?, nachweis_zeit = ?, nachweis_fuer = ?, auftrag = '', geaendert = ? WHERE aid = ?")
                    ->execute([$art, $name, time(), $kennung !== '' ? (string)$a['auftrag_fuer'] : self::auskunftFuer($a), time(), $aid]);
                return [null, $art === 'pad' ? 'Auskunft am Pad unterschrieben' : 'Unterschriebenes PDF zur Auskunft hinterlegt'];
            });
        } catch (\Throwable $e) {
            @unlink($ziel);
            throw $e;
        }
        self::auskunftAufraeumen();
    }

    /** Hochgeladenes PDF übernehmen (Auskunft::teil hat die Teile zusammengesetzt). */
    public static function auskunftPdf(int $rid, int $aid, string $quelle, string $wer): void { self::auskunftAblegen($rid, $aid, $quelle, 'pdf', $wer); }

    public static function auskunftPdfLoeschen(int $rid, int $aid, string $wer): void {
        self::auskunftAendern($rid, $wer, static function (\PDO $db) use ($rid, $aid): array {
            if (self::auskunftEine($db, $rid, $aid)['nachweis'] === '') return [null, ''];
            $db->prepare("UPDATE auskunft SET nachweis = '', datei = '', nachweis_zeit = 0, nachweis_fuer = '', geaendert = ? WHERE aid = ?")->execute([time(), $aid]);
            return [null, 'Unterschriebenes PDF zur Auskunft gelöscht'];
        });
        self::auskunftAufraeumen();
    }

    /** Pfad des unterschriebenen PDFs dieser Person; null = keins. */
    public static function auskunftDatei(int $rid, int $aid): ?string {
        foreach (self::auskunftVon($rid) as $a) if ($a['aid'] === $aid && preg_match('/^[0-9a-f]{32}$/D', (string)$a['datei'])) {
            $f = self::auskunftOrdner() . '/' . $a['datei'] . '.pdf';
            return is_file($f) && !is_link($f) ? $f : null;
        }
        return null;
    }

    /** Auftrag ans Unterschriftenpad vormerken und seine Angaben liefern; $kennung '' = Auftrag zurücknehmen. Ein neuer Auftrag löst einen früheren ab. */
    public static function auskunftAuftrag(int $rid, int $aid, string $kennung, string $wer): array {
        if ($kennung !== '' && !preg_match('/^[0-9a-f]{16}$/D', $kennung)) throw new \InvalidArgumentException('Ungültige Kennung.');
        return self::auskunftAendern($rid, $wer, static function (\PDO $db) use ($rid, $aid, $kennung): array {
            $a = self::auskunftZeile(self::auskunftEine($db, $rid, $aid));
            if ($kennung !== '' && in_array($a['stand'], ['widerrufen', 'abgelaufen'], true)) throw new \InvalidArgumentException('Diese Auskunft gilt nicht mehr. Bitte erst den Eintrag ändern.');
            $db->prepare('UPDATE auskunft SET auftrag = ?, auftrag_zeit = ?, auftrag_fuer = ? WHERE aid = ?')->execute([$kennung, $kennung === '' ? 0 : time(), $kennung === '' ? '' : self::auskunftFuer($a), $aid]);
            return [$a, $kennung !== '' ? 'Auskunft zur Unterschrift ans Pad gegeben' : ''];
        });
    }

    /** Meldung der Signatur: unterschriebenes PDF zu einem Auftrag (Kennung). Zu wem es gehört, weiß nur das Verzeichnis – die Meldung nennt niemanden. */
    private static function auskunftVomPad(array $m, string $modul, string $pdf): string {
        $k = is_string($m['auskunft']['kennung'] ?? null) ? $m['auskunft']['kennung'] : '';
        if (($m['format'] ?? null) !== 1 || !preg_match('/^[0-9a-f]{16}$/D', $k)) return 'format';
        if ($modul !== 'signatur' || !is_file($pdf) || is_link($pdf) || (self::$besitzerVon ? (self::$besitzerVon)($pdf) : self::besitzer($pdf)) !== $modul) return 'fremd';
        $st = self::schreiben()->prepare("SELECT rid, aid FROM auskunft WHERE auftrag = ? AND auftrag <> '' AND auftrag_zeit > CAST(? AS INTEGER)");
        $st->execute([$k, time() - self::AUSKUNFT_WARTEN * 86400]);
        $z = $st->fetch();
        if (!$z) return 'unbekannt';
        self::auskunftAblegen((int)$z['rid'], (int)$z['aid'], $pdf, 'pad', 'Unterschriftenpad', $k);
        return 'ok';
    }

    /** PDFs entfernen, zu denen es keine Auskunftsperson mehr gibt (Patient gelöscht, beim Einlesen entfernt oder ersetzt), dazu liegengebliebene Teile eines Uploads. */
    public static function auskunftAufraeumen(): void {
        $ordner = self::auskunftOrdner();
        if (self::$nurLesen || !is_dir($ordner) || is_link($ordner)) return;
        $db = self::db();
        if (!$db) return;
        $db->exec('BEGIN IMMEDIATE');         // solange legt niemand ein PDF ab, dessen Zeile hier noch fehlt
        try {
            $da = array_flip(array_map(static fn($d): string => $d . '.pdf', $db->query("SELECT datei FROM auskunft WHERE datei <> ''")->fetchAll(\PDO::FETCH_COLUMN)));
            foreach (scandir($ordner) ?: [] as $f) {
                if (preg_match('/^[0-9a-f]{32}\.pdf$/D', $f) ? !isset($da[$f]) : (str_ends_with($f, '.teil') && (int)@filemtime("$ordner/$f") < time() - 3600)) @unlink("$ordner/$f");
            }
        } finally { $db->exec('COMMIT'); }
    }

    /** Angaben aller Patienten zum Vergleichen (nummer, vorname, nachname, geburt), damit Module Aufbewahrtes zu gelöschten Patienten finden; null = Verzeichnis nicht bereit. */
    public static function allePatienten(): ?iterable {
        $db = self::db();
        return $db ? $db->query("SELECT nummer, vorname, nachname, geburt FROM patienten WHERE art = 'patient'") : null;
    }

    /** Alle eingetragenen Anschriften (Patienten und feste Einträge), damit gemerkte Lagen ohne Anschrift gelöscht werden (Entfernung); null = Verzeichnis nicht bereit oder leer. */
    public static function anschriften(): ?iterable {
        return (self::stand()['patienten'] ?? 0) > 0 ? self::db()?->query("SELECT DISTINCT anschrift FROM patienten WHERE anschrift <> ''") : null;
    }

    // ---- Liste aus T2med einlesen (CSV aus der Patientensuche) ------------------------------------------------------------
    // Ablauf für große Listen (bis 80 000 Patienten und mehr): Der Browser schickt die Datei in Teilen (importTeil), danach liest der
    // Server sie in kurzen Schritten in die Zwischentabelle „imp“ (importLesen, je Aufruf etwa 1,5 s – so kann die Seite den Fortschritt
    // zeigen und keine Anfrage läuft in eine Zeitgrenze), rechnet den Vergleich und hält ihn bis zur Entscheidung bereit (abgleich).
    private static function importDatei(): string { return self::ordner() . '/import.csv'; }
    private static function importStandDatei(): string { return self::ordner() . '/import.json'; }

    private static function importStand(): ?array {
        $s = json_decode((string)@file_get_contents(self::importStandDatei()), true);
        return is_array($s) && isset($s['phase']) ? $s : null;
    }

    private static function importStandSchreiben(array $s): void {
        $tmp = self::importStandDatei() . '.neu';
        file_put_contents($tmp, (string)json_encode($s, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        chmod($tmp, 0600);
        rename($tmp, self::importStandDatei());
    }

    private static function utf8(string $s): string { return mb_check_encoding($s, 'UTF-8') ? $s : (string)mb_convert_encoding($s, 'UTF-8', 'Windows-1252'); }

    /** Anfang der Datei prüfen: [Trennzeichen, Kopfzeile als Liste]. Wirft bei fremden Dateien eine verständliche Meldung. */
    private static function csvAnfang(string $anfang, bool $privat = false): array {
        if (str_starts_with($anfang, "\xEF\xBB\xBF")) $anfang = substr($anfang, 3);
        if (str_starts_with($anfang, "PK\x03\x04")) throw new \InvalidArgumentException('Das ist eine Excel-Datei (.xlsx). Bitte in T2med als CSV ausgeben oder in Excel als „CSV UTF-8“ speichern.');
        if (str_contains($anfang, "\0")) throw new \InvalidArgumentException('Die Datei ist keine CSV-Liste.');
        $erste = self::utf8((string)strtok($anfang, "\r\n"));
        $trenn = ';';
        foreach ([';', "\t", ','] as $t) if (substr_count($erste, $t) > substr_count($erste, $trenn)) $trenn = $t;
        $kopf = array_map(fn($x) => trim((string)$x), str_getcsv($erste, $trenn, '"', ''));
        self::csvSpalten($kopf, $privat);
        return [$trenn, $kopf];
    }

    /** Kopfzeile auswerten: [Spaltenname => Stelle, Stelle der Telefonspalte => Art]. $privat = Liste der Privatpatienten oder für den Recall: dort genügt die Patientennummer. */
    private static function csvSpalten(array $kopf, bool $privat = false): array {
        $spalte = array_flip($kopf);
        foreach ($privat ? ['Patientennummer'] : ['Patientennummer', 'Vorname', 'Nachname'] as $pflicht) {
            if (!isset($spalte[$pflicht])) throw new \InvalidArgumentException('In der Datei fehlt die Spalte „' . $pflicht . '“. Erwartet wird die Liste aus der Patientensuche von T2med (CSV).');
        }
        $tel = [];
        foreach ($kopf as $i => $name) if (preg_match('/^Telefon\s*\((.+)\)$/u', (string)$name, $m)) $tel[$i] = self::text($m[1], 30);
        if (!$tel && !$privat) throw new \InvalidArgumentException('In der Datei fehlen die Spalten mit den Telefonnummern („Telefon (Privat)“, „Telefon (Mobil)“ …).');
        $mail = [];
        // Jede Spalte mit „mail“ im Namen (E-Mail, Email, E-Mail-Adresse, Mailadresse, E-Mail (privat) …); die erste gültige Adresse gilt
        foreach ($kopf as $i => $name) if (!isset($tel[$i]) && preg_match('/mail/iu', (string)$name)) $mail[] = $i;
        $spalte["\0email"] = $mail;
        $spalte["\0geschlecht"] = self::geschlechtSpalte($kopf);
        return [$spalte, $tel];
    }

    /** Stelle der Spalte „Geschlecht“ in der Kopfzeile; null = die Liste enthält sie nicht. */
    private static function geschlechtSpalte(array $kopf): ?int {
        foreach ($kopf as $i => $name) if (preg_match('/^(geschlecht|gender)\b/iu', trim((string)$name))) return (int)$i;
        return null;
    }

    /** Geschlecht aus einer fremden Schreibweise: male | female | other, '' = nicht bekannt. Nur feste Wörter, nie geraten; X = unbestimmt (wie auf der Versichertenkarte, in FHIR „other“). */
    public static function geschlecht(string $roh): string {
        return match (mb_strtolower(trim($roh, " \t.\"'"))) {
            'm', 'männlich', 'maennlich', 'mann', 'male' => 'male',
            'w', 'f', 'weiblich', 'frau', 'female' => 'female',
            'd', 'x', 'divers', 'unbestimmt', 'other' => 'other',
            default => '',
        };
    }

    /** Eine Zeile der Liste: Patient als Array, sonst 'leer', 'ohne_nummer' oder 'verstorben'. */
    private static function csvZeile(array $z, array $spalte, array $tel): array|string {
        if ($z === [null] || $z === []) return 'leer';
        $feld = static fn(string $name): string => isset($spalte[$name]) ? self::text(self::utf8((string)($z[$spalte[$name]] ?? '')), 80) : '';
        $nr = $feld('Patientennummer');
        if (!preg_match('/^[0-9]{1,12}$/D', $nr)) return 'ohne_nummer';
        if ($feld('Sterbedatum') !== '' || in_array(mb_strtolower($feld('Verstorben')), ['ja', 'true', '1', 'x', 'j', 'verstorben'], true)) return 'verstorben';
        $nummern = [];
        foreach ($tel as $i => $art) {
            $n = self::text(self::utf8((string)($z[$i] ?? '')), 40);
            if ($n !== '' && preg_match('/[0-9]{3}/', $n)) $nummern[preg_replace('/\D/', '', $n)] ??= ['original' => $n, 'art' => $art];
        }
        $mail = '';
        foreach ((array)($spalte["\0email"] ?? []) as $i) if (($mail = self::emailAus(self::utf8((string)($z[$i] ?? '')))) !== '') break;
        $g = $spalte["\0geschlecht"] ?? null;
        return ['nummer' => $nr, 'vorname' => $feld('Vorname'), 'nachname' => trim($feld('Namensvorsatz') . ' ' . $feld('Nachname')),
            'geburt' => self::datum($feld('Geburtsdatum')), 'nummern' => array_slice(array_values($nummern), 0, self::MAX_TELEFONE), 'email' => $mail,
            'geschlecht' => $g === null ? '' : self::geschlecht(self::utf8((string)($z[$g] ?? '')))];
    }

    /**
     * CSV aus T2med lesen (Patientensuche → Export): Trennzeichen ; (auch , oder Tab), Textfelder in Anführungszeichen, UTF-8 mit oder
     * ohne BOM (sonst Windows-1252). Gebraucht werden die Spalten Patientennummer, Vorname, Nachname; dazu Geburtsdatum, Geschlecht, Namensvorsatz,
     * „E-Mail“ (erste gültige Adresse) und alle Spalten „Telefon (…)“. Die Nummern bleiben, wie sie in T2med stehen. Verstorbene und Zeilen ohne Patientennummer
     * fallen weg. Liefert zeilen (nach Patientennummer), verstorben, ohne_nummer, doppelt. Für kleine Listen und Tests; das Einlesen
     * selbst geht zeilenweise über importLesen.
     */
    public static function csvLesen(string $bytes): array {
        [$trenn, $kopf] = self::csvAnfang(substr($bytes, 0, 20000));
        [$spalte, $tel] = self::csvSpalten($kopf);
        $f = fopen('php://memory', 'w+');
        fwrite($f, str_starts_with($bytes, "\xEF\xBB\xBF") ? substr($bytes, 3) : $bytes);
        rewind($f);
        fgetcsv($f, null, $trenn, '"', '');
        $o = ['zeilen' => [], 'verstorben' => 0, 'ohne_nummer' => 0, 'doppelt' => 0];
        while (($z = fgetcsv($f, null, $trenn, '"', '')) !== false) {
            $p = self::csvZeile($z, $spalte, $tel);
            if (is_string($p)) { if ($p !== 'leer') $o[$p]++; continue; }
            if (isset($o['zeilen'][$p['nummer']])) $o['doppelt']++;
            $o['zeilen'][$p['nummer']] = $p;
        }
        fclose($f);
        if (!$o['zeilen']) throw new \InvalidArgumentException('Die Datei enthält keine Patienten mit Patientennummer.');
        return $o;
    }

    private const DURCHEINANDER = 'Das Hochladen ist durcheinandergeraten. Bitte die Datei noch einmal auswählen.';

    /**
     * Einen Teil der Datei annehmen ($von = Stelle in der Datei, $gesamt = Größe der ganzen Datei). Der erste Teil ($von = 0) beginnt
     * von vorn und wird gleich geprüft (Spalten). Liefert phase (hochladen | lesen) und die bisher angekommenen Bytes.
     */
    public static function importTeil(string $bytes, int $von, int $gesamt, ?int $jetzt = null, string $art = 'alle'): array {
        if ($gesamt < 1 || $bytes === '') throw new \InvalidArgumentException('Die Datei ist leer.');
        if ($gesamt > self::IMPORT_MAX) throw new \InvalidArgumentException('Die Datei ist zu groß (höchstens ' . intdiv(self::IMPORT_MAX, 1_000_000) . ' MB). Bitte die Suche in T2med in zwei Teilen ausgeben.');
        if (strlen($bytes) > self::TEIL_MAX || $von < 0 || $von + strlen($bytes) > $gesamt) throw new \InvalidArgumentException(self::DURCHEINANDER);
        if ($von === 0) {
            self::importAbbrechen();
            [$trenn, $kopf] = self::csvAnfang(substr($bytes, 0, 20000), $art !== 'alle');
            $s = ['art' => $art, 'phase' => 'hochladen', 'groesse' => $gesamt, 'zeit' => $jetzt ?? time(), 'trenn' => $trenn, 'kopf' => $kopf];
            file_put_contents(self::importDatei(), '');
            chmod(self::importDatei(), 0600);
        } else {
            $s = self::importStand();
            clearstatcache(true, self::importDatei());
            if (!$s || $s['phase'] !== 'hochladen' || self::artVon($s) !== $art || (int)$s['groesse'] !== $gesamt || @filesize(self::importDatei()) !== $von) throw new \InvalidArgumentException(self::DURCHEINANDER);
        }
        if (file_put_contents(self::importDatei(), $bytes, FILE_APPEND | LOCK_EX) !== strlen($bytes)) throw new \RuntimeException('Die Datei ließ sich nicht ablegen (Speicherplatz?).');
        $da = $von + strlen($bytes);
        if ($da === $gesamt) $s = ['phase' => 'lesen', 'stelle' => 0, 'gesehen' => 0, 'verstorben' => 0, 'ohne_nummer' => 0, 'doppelt' => 0] + $s;
        self::importStandSchreiben($s);
        return ['phase' => $s['phase'], 'da' => $da];
    }

    /**
     * Nächster Schritt nach dem Hochladen, höchstens etwa $dauer Sekunden: die Datei weiterlesen (phase lesen), danach den Vergleich
     * rechnen (phase vergleich); bei „bereit“ ist nichts mehr zu tun. Liefert phase, anteil (0–1 der Datei) und patienten (bisher gelesen).
     * Die Datei wird gelöscht, sobald sie gelesen ist; in der Zwischentabelle steht nur, was das Telefonbuch braucht.
     */
    public static function importLesen(float $dauer = 1.5): array {
        $s = self::importStand();
        if (!$s || $s['phase'] === 'hochladen') throw new \InvalidArgumentException('Es liegt keine Liste zum Einlesen bereit. Bitte die Datei noch einmal hochladen.');
        try {
            if ($s['phase'] === 'lesen') $s = self::importSchritt($s, $dauer);
            elseif ($s['phase'] === 'vergleich') {
                $s['vorschau'] = match (self::artVon($s)) { 'recall' => null, 'privat', 'hzv' => self::versRechnen($s, false, ''), default => self::abgleichRechnen($s, false, 't2med', false) };
                $s['phase'] = 'bereit';
            }
        } catch (\InvalidArgumentException $e) {
            self::importAbbrechen();
            throw $e;
        }
        self::importStandSchreiben($s);
        return ['phase' => $s['phase'], 'anteil' => $s['phase'] === 'lesen' ? round((int)$s['stelle'] / max(1, (int)$s['groesse']), 4) : 1, 'patienten' => (int)$s['gesehen']];
    }

    private static function importSchritt(array $s, float $dauer): array {
        $db = self::schreiben();
        [$spalte, $tel] = self::csvSpalten((array)$s['kopf'], self::artVon($s) !== 'alle');
        $trenn = (string)$s['trenn'];
        $f = @fopen(self::importDatei(), 'r');
        if (!$f) throw new \InvalidArgumentException('Es liegt keine Liste zum Einlesen bereit. Bitte die Datei noch einmal hochladen.');
        if ((int)$s['stelle'] === 0) {
            // Leeren statt verwerfen: DROP TABLE lehnt SQLite ab („table is locked“), solange auf der Verbindung noch eine Abfrage offen ist.
            $db->exec('CREATE TABLE IF NOT EXISTS imp (nummer TEXT PRIMARY KEY, vorname TEXT NOT NULL, nachname TEXT NOT NULL, geburt TEXT NOT NULL, nummern TEXT NOT NULL, stand TEXT NOT NULL, unklar INTEGER NOT NULL, email TEXT NOT NULL DEFAULT \'\', geschlecht TEXT NOT NULL DEFAULT \'\')');
            $db->exec('DELETE FROM imp');
            if (fread($f, 3) !== "\xEF\xBB\xBF") rewind($f);
            fgetcsv($f, null, $trenn, '"', '');                       // Kopfzeile, schon beim Hochladen geprüft
        } else fseek($f, (int)$s['stelle']);
        $vorwahl = self::einstellungen()['ortsvorwahl'];
        $neu = $db->prepare('INSERT OR IGNORE INTO imp (nummer, vorname, nachname, geburt, nummern, stand, unklar, email, geschlecht) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ers = $db->prepare('UPDATE imp SET vorname = ?, nachname = ?, geburt = ?, nummern = ?, stand = ?, unklar = ?, email = ?, geschlecht = ? WHERE nummer = ?');
        $ende = microtime(true) + $dauer;
        $fertig = true;
        $db->beginTransaction();
        for ($i = 1; ($z = fgetcsv($f, null, $trenn, '"', '')) !== false; $i++) {
            $p = self::csvZeile($z, $spalte, $tel);
            if (is_string($p)) { if ($p !== 'leer') $s[$p]++; }
            else {
                $unklar = 0;
                foreach ($p['nummern'] as $t) if (self::schluessel($t['original'], $vorwahl) === null) $unklar++;
                // Prüfsumme ohne E-Mail wie bisher, damit Listen ohne Adresse nicht als geändert gelten; das Geschlecht zählt nie dazu (geschlechtErgaenzen)
                $pruef = [$p['vorname'], $p['nachname'], $p['geburt'], $p['nummern']];
                if ($p['email'] !== '') $pruef[] = $p['email'];
                $werte = [$p['vorname'], $p['nachname'], $p['geburt'], (string)json_encode($p['nummern']), hash('sha256', (string)json_encode($pruef)), $unklar, $p['email'], $p['geschlecht']];
                $neu->execute([$p['nummer'], ...$werte]);
                if ($neu->rowCount() === 0) { $s['doppelt']++; $ers->execute([...$werte, $p['nummer']]); }      // die letzte Zeile gilt
                else $s['gesehen']++;
            }
            if ($i % 200 === 0 && microtime(true) > $ende) { $fertig = false; break; }
        }
        $s['stelle'] = (int)ftell($f);
        fclose($f);
        $db->commit();
        if ((int)$s['gesehen'] > self::MAX_PATIENTEN) throw new \InvalidArgumentException('Zu viele Patienten in der Datei.');
        if ($fertig) {
            @unlink(self::importDatei());
            if ((int)$s['gesehen'] === 0) throw new \InvalidArgumentException('Die Datei enthält keine Patienten mit Patientennummer.');
            $s['phase'] = 'vergleich';
        }
        return $s;
    }

    /** Ganze Liste auf einmal ablegen und lesen (kleine Listen, Tests). Liefert die Zahl der Patienten. */
    public static function importAblegen(string $bytes, string $art = 'alle'): int {
        $gesamt = strlen($bytes);
        for ($von = 0; $von < $gesamt || $von === 0; $von += self::TEIL_MAX) self::importTeil(substr($bytes, $von, self::TEIL_MAX), $von, $gesamt, null, $art);
        do { $r = self::importLesen(); } while ($r['phase'] !== 'bereit');
        return $r['patienten'];
    }

    public static function importAbbrechen(): void {
        @unlink(self::importDatei());
        @unlink(self::importStandDatei());
        try { self::db()?->exec('DELETE FROM imp'); } catch (\PDOException) { /* Tabelle gibt es noch nicht oder sie ist gerade gesperrt: das nächste Einlesen leert sie */ }
    }

    /** Liegt eine fertig gelesene Liste zur Entscheidung bereit? (Zu alte und liegengebliebene werden gelöscht.) */
    public static function importOffen(?int $jetzt = null): bool {
        $s = self::importStand();
        if (!$s) return false;
        if ((int)($s['zeit'] ?? 0) < ($jetzt ?? time()) - self::IMPORT_FRIST) { self::importAbbrechen(); return false; }
        return $s['phase'] === 'bereit';
    }

    /** Nach einer Änderung am Telefonbuch stimmt der vorgerechnete Vergleich nicht mehr: beim nächsten Ansehen neu rechnen. */
    private static function vorschauVerwerfen(): void {
        $s = self::importStand();
        if ($s && isset($s['vorschau'])) { unset($s['vorschau']); self::importStandSchreiben($s); }
    }

    private static function gleich(array $eintrag, array $csv): bool {
        $n = static function (array $l): array { $x = array_map(fn($t) => preg_replace('/\D/', '', $t['original']), $l); sort($x); return $x; };
        return [$eintrag['vorname'], $eintrag['nachname'], $eintrag['geburt'], $eintrag['email'] ?? ''] === [$csv['vorname'], $csv['nachname'], $csv['geburt'], $csv['email'] ?? ''] && $n($eintrag['nummern']) === $n($csv['nummern']);
    }

    /**
     * Die gelesene Liste mit dem Telefonbuch vergleichen und – mit $anwenden – einlesen. Je Patient (Schlüssel: Patientennummer):
     * neu → ergänzen; Fassung aus T2med seit dem letzten Einlesen gleich → nichts (eigene Änderungen bleiben); hier nicht von Hand
     * geändert → aus T2med übernehmen; von Hand geändert und in T2med anders → „abweichend“, es gilt $wahl für alle:
     * t2med = übernehmen, hand = verwerfen (eigene Fassung bleibt), beide = zusammenführen (Name, Geburtsdatum und E-Mail aus T2med –
     * ohne Adresse dort bleibt die eigene –, Nummern beider Seiten). Patienten aus T2med, die in der Liste fehlen, bleiben, außer $fehlendeEntfernen. Feste Nummern werden nie berührt.
     * Steht hinter der Nummer jemand anderes (anderePerson), wird nichts übernommen oder zusammengeführt: Der frühere Eintrag geht ganz, die neue Person
     * bekommt einen eigenen (nur bei „hand“ bleibt ein von Hand geänderter, wie er ist).
     * Nur beim Abgleich mit der Datensicherung (sicherungAbgleich): $wahl „offen“ = von Hand Geändertes bleibt unberührt und kommt beim nächsten Mal wieder zur Entscheidung; was die
     * Lieferung nicht nennt, gilt als unverändert.
     * Liefert Zahlen (neu, gleich, geaendert, abweichend, andere = ohne Rückfrage, andere_eigen = davon in abweichend, ersetzt = beim Einlesen ersetzte, fehlen, verstorben, ohne_nummer,
     * ohne_telefon, unklar) und Beispiele.
     */
    public static function abgleich(bool $anwenden = false, string $wahl = 't2med', bool $fehlendeEntfernen = false, string $wer = ''): array {
        if (!self::importOffen() || self::importArt() !== 'alle') throw new \InvalidArgumentException('Es liegt keine Liste zum Einlesen bereit. Bitte die Datei noch einmal hochladen.');
        if (!in_array($wahl, ['t2med', 'hand', 'beide'], true)) throw new \InvalidArgumentException('Bitte wählen, was mit den abweichenden Einträgen geschehen soll.');
        $s = (array)self::importStand();
        if (!$anwenden && is_array($s['vorschau'] ?? null)) return $s['vorschau'];
        $o = self::abgleichRechnen($s, $anwenden, $wahl, $fehlendeEntfernen, $wer);
        if ($anwenden) self::importAbbrechen();
        else self::importStandSchreiben(['vorschau' => $o] + $s);
        return $o;
    }

    // ---- Liste der Privatpatienten oder der HZV-Patienten (eigene Suche in T2med): setzt nur die Versicherung ---------------

    private static function artVon(array $s): string { return (string)($s['art'] ?? 'alle'); }

    /** Wofür die Liste ist, die gerade bereitliegt: alle (ganze Patientenliste) | privat | hzv | recall (Recall::ausListe). */
    public static function importArt(): string { return self::artVon((array)self::importStand()); }

    /** Beim Lesen ausgelassene Zeilen der Liste, die gerade bereitliegt. */
    public static function importZahlen(): array { $s = (array)self::importStand(); return ['verstorben' => (int)($s['verstorben'] ?? 0), 'ohne_nummer' => (int)($s['ohne_nummer'] ?? 0)]; }

    /**
     * Vorschau bzw. mit $anwenden das Markieren: Wer in der Liste steht, bekommt „Privat“ bzw. „HZV“ (importArt). Namen, Nummern, Kontaktdaten und alle, die
     * nicht in der Liste stehen, bleiben unberührt; neue Patienten legt sie nicht an. Steht hinter der Patientennummer ein anderes Geburtsdatum, wird nichts
     * gesetzt; „Privat“ überschreibt die HZV-Liste nie (privat Versicherte sind nie in der HZV: das prüft jemand von Hand).
     * Liefert Zahlen (zeilen, neu = bisher ohne Angabe, geaendert = [bisher => Zahl], schon, privat = ausgelassen, andere, fehlen, sonst = hier markiert,
     * aber nicht in der Liste, setzen = Summe der Änderungen) und bis zu 50 Beispiele zu geaendert, privat, andere und fehlen.
     */
    public static function versListe(bool $anwenden = false, string $wer = ''): array {
        if (!self::importOffen() || !isset(self::VERSLISTE[self::importArt()])) throw new \InvalidArgumentException('Es liegt keine Liste zum Markieren bereit. Bitte die Datei noch einmal hochladen.');
        $s = (array)self::importStand();
        if (!$anwenden && is_array($s['vorschau'] ?? null)) return $s['vorschau'];
        $o = self::versRechnen($s, $anwenden, $wer);
        if ($anwenden) self::importAbbrechen();
        else self::importStandSchreiben(['vorschau' => $o] + $s);
        return $o;
    }

    private static function versRechnen(array $s, bool $anwenden, string $wer): array {
        $db = self::schreiben();
        $ziel = self::artVon($s);       // privat | hzv: feste Werte aus VERSLISTE, nie aus einer Eingabe
        if (!isset(self::VERSLISTE[$ziel])) throw new \InvalidArgumentException('Unbekannte Liste.');
        $db->exec('CREATE INDEX IF NOT EXISTS patienten_nummer ON patienten(nummer)');
        $da = "FROM imp i JOIN patienten p ON p.art = 'patient' AND p.nummer = i.nummer";
        $passt = "(p.geburt = '' OR i.geburt = '' OR p.geburt = i.geburt)";
        $fehlt = "FROM imp i WHERE NOT EXISTS (SELECT 1 FROM patienten p WHERE p.art = 'patient' AND p.nummer = i.nummer)";
        $andereWerte = $ziel === 'privat' ? "('gesetzlich', 'hzv')" : "('gesetzlich')";
        $bleibt = $ziel === 'privat' ? '0' : "p.versicherung = 'privat'";
        $namen = "SELECT p.nummer, p.vorname, p.nachname $da WHERE $passt";
        $zahl = static fn(string $sql): int => (int)$db->query($sql)->fetchColumn();
        $liste = static fn(string $sql): array => $db->query($sql . ' COLLATE NOCASE LIMIT 50')->fetchAll();
        $geaendert = array_map(intval(...), $db->query("SELECT p.versicherung, COUNT(*) $da WHERE $passt AND p.versicherung IN $andereWerte GROUP BY p.versicherung")->fetchAll(\PDO::FETCH_KEY_PAIR));
        $o = ['ziel' => $ziel, 'zeilen' => $zahl('SELECT COUNT(*) FROM imp'), 'neu' => $zahl("SELECT COUNT(*) $da WHERE $passt AND p.versicherung = ''"), 'geaendert' => $geaendert,
            'schon' => $zahl("SELECT COUNT(*) $da WHERE $passt AND p.versicherung = '$ziel'"), 'privat' => $zahl("SELECT COUNT(*) $da WHERE $passt AND $bleibt"),
            'andere' => $zahl("SELECT COUNT(*) $da WHERE NOT $passt"), 'fehlen' => $zahl("SELECT COUNT(*) $fehlt"),
            'sonst' => $zahl("SELECT COUNT(*) FROM patienten p WHERE p.art = 'patient' AND p.versicherung = '$ziel' AND NOT EXISTS (SELECT 1 FROM imp i WHERE i.nummer = p.nummer)"),
            'verstorben' => (int)$s['verstorben'], 'ohne_nummer' => (int)$s['ohne_nummer'],
            'liste' => ['geaendert' => $liste("$namen AND p.versicherung IN $andereWerte ORDER BY p.nachname"), 'privat' => $liste("$namen AND $bleibt ORDER BY p.nachname"),
                'andere' => $liste("SELECT p.nummer, p.vorname, p.nachname $da WHERE NOT $passt ORDER BY p.nachname"), 'fehlen' => $liste("SELECT i.nummer, i.vorname, i.nachname $fehlt ORDER BY i.nachname")]];
        $o['setzen'] = $o['neu'] + array_sum($geaendert);
        if (!$anwenden) return $o;
        $jetzt = time();
        $db->beginTransaction();
        $setzen = $db->prepare('UPDATE patienten SET versicherung = ?, herkunft = ?, geaendert = ? WHERE rid = ?');
        foreach ($db->query("SELECT p.rid, p.herkunft $da WHERE $passt AND p.versicherung <> '$ziel' AND NOT ($bleibt)")->fetchAll() as $p) {
            $setzen->execute([$ziel, (string)json_encode(['versicherung' => ['t2med', $jetzt]] + self::herkunft($p)), $jetzt, (int)$p['rid']]);
            self::vermerk($db, (int)$p['rid'], $wer, self::versText($ziel) . ' (Liste der ' . self::VERSLISTE[$ziel] . ')', $jetzt);
        }
        $db->commit();
        return $o;
    }

    /**
     * Der Vergleich selbst, speicherschonend für große Listen: Unveränderte (Prüfsumme der T2med-Fassung gleich) zählt die Datenbank;
     * nur neue und geänderte Patienten laufen stapelweise durch PHP.
     */
    private static function abgleichRechnen(array $s, bool $anwenden, string $wahl, bool $fehlendeEntfernen, string $wer = ''): array {
        $db = self::schreiben();
        $vorwahl = self::einstellungen()['ortsvorwahl'];
        $db->exec('CREATE INDEX IF NOT EXISTS patienten_nummer ON patienten(nummer)');
        $zahl = static fn(string $sql): int => (int)$db->query($sql)->fetchColumn();
        // Zu einer Patientennummer gilt der älteste Eintrag (falls es aus früheren Fassungen doppelte gibt).
        $zu = "p.rid = (SELECT MIN(x.rid) FROM patienten x WHERE x.art = 'patient' AND x.nummer = i.nummer)";
        $o = ['zeilen' => $zahl('SELECT COUNT(*) FROM imp'), 'neu' => 0, 'gleich' => $zahl("SELECT COUNT(*) FROM imp i JOIN patienten p ON $zu WHERE p.t2stand = i.stand"),
            'geaendert' => 0, 'abweichend' => 0, 'andere' => 0, 'andere_eigen' => 0, 'ersetzt' => 0, 'andere_liste' => [], 'fehlen' => 0, 'verstorben' => (int)$s['verstorben'], 'ohne_nummer' => (int)$s['ohne_nummer'], 'doppelt' => (int)$s['doppelt'],
            'ohne_telefon' => $zahl("SELECT COUNT(*) FROM imp WHERE nummern = '[]'"), 'unklar' => $zahl('SELECT IFNULL(SUM(unklar), 0) FROM imp'), 'beispiele' => [], 'fehlende' => [],
            'mit_email' => $zahl("SELECT COUNT(*) FROM imp WHERE email <> ''"), 'email_spalten' => self::emailSpalten((array)($s['kopf'] ?? [])), 'kontakt_bleibt' => 0,
            'mit_geschlecht' => $zahl("SELECT COUNT(*) FROM imp WHERE geschlecht <> ''"), 'geschlecht_spalte' => self::geschlechtSpalte((array)($s['kopf'] ?? [])) !== null];
        $kontakt = self::regeln()['kontakt'];
        // E-Mail nach der Regel: in Praxisherz eingetragene (Herkunft vermerkt) bleibt bei „eigen“; eine leere Adresse aus T2med löscht sie nie.
        $mailWahl = static function (string $hier, array $h, string $t2) use ($kontakt): array {
            $eigen = $hier !== '' && isset($h['email']);
            if ($eigen && $hier !== $t2 && ($t2 === '' || $kontakt === 'eigen')) return [$hier, $h, $t2 !== ''];
            if ($t2 !== $hier) unset($h['email']);
            return [$t2, $h, false];
        };
        $fehlt = "FROM patienten p WHERE p.art = 'patient' AND p.quelle = 't2med' AND p.nummer <> '' AND p.vertretung = 0 AND NOT EXISTS (SELECT 1 FROM imp i WHERE i.nummer = p.nummer)";
        // Vor dem Einlesen bestimmen: von Hand angelegte Patienten bleiben immer, auch wenn sie gleich zu T2med-Einträgen werden. Wer als Vertretungspatient markiert ist, auch: Sonst wäre die Marke
        // weg, sobald er wieder in der Liste steht.
        $o['fehlen'] = $zahl("SELECT COUNT(*) $fehlt");
        $o['fehlende'] = $db->query("SELECT p.nummer, p.vorname, p.nachname $fehlt ORDER BY p.nachname COLLATE NOCASE, p.vorname COLLATE NOCASE LIMIT 50")->fetchAll();
        if ($anwenden) {
            if (!empty($s['sicherung']) && !$fehlendeEntfernen) $o['alt'] = $db->query("SELECT p.rid, p.nummer $fehlt")->fetchAll(\PDO::FETCH_KEY_PAIR);          // für Patientenauswahl
            $db->beginTransaction();
            if ($fehlendeEntfernen) {
                $db->exec("DELETE FROM telefone WHERE rid IN (SELECT p.rid $fehlt)");
                $db->exec("DELETE FROM patienten WHERE rid IN (SELECT p.rid $fehlt)");
            }
        }
        $neuP = $db->prepare("INSERT INTO patienten (rid, id, nummer, vorname, nachname, geburt, suchname, art, quelle, hand, t2stand, email, geschlecht, herkunft) VALUES (" . self::RID_NEU . ", ?, ?, ?, ?, ?, ?, 'patient', 't2med', 0, ?, ?, ?, ?)");
        $aendern = $db->prepare("UPDATE patienten SET vorname = ?, nachname = ?, geburt = ?, suchname = ?, quelle = 't2med', hand = ?, t2stand = ?, email = ?, herkunft = ? WHERE rid = ?");
        // $ersetzen: Hinter der Nummer steht jemand anderes – neuer Eintrag mit eigener Kennung statt des alten. So bleibt nichts zurück, auch was anderswo an der Kennung hängt (Recall, offene Seiten, Telefon).
        $idFrei = $db->prepare("UPDATE patienten SET id = 'h:' || lower(hex(randomblob(8))) WHERE id = ?");      // trägt noch jemand, dessen Patientennummer von Hand geändert wurde
        $anlegen = static function (string $nr, array $c, string $geschlecht, string $stand, array $herkunft = []) use ($db, $idFrei, $neuP, $vorwahl): int {
            $idFrei->execute(['nr:' . $nr]);
            $neuP->execute(['nr:' . $nr, $nr, $c['vorname'], $c['nachname'], $c['geburt'], self::suchname($c['vorname'], $c['nachname']), $stand, $c['email'], $geschlecht, $herkunft ? (string)json_encode($herkunft) : '']);
            $rid = (int)$db->lastInsertId();
            self::nummernSchreiben($db, $rid, $c['nummern'], $vorwahl, true);
            return $rid;
        };
        $wegT = $db->prepare('DELETE FROM telefone WHERE rid = ?');
        $wegP = $db->prepare('DELETE FROM patienten WHERE rid = ?');      // Notizzettel, Verlauf, Auskunftspersonen und t2med_offen nehmen die Auslöser mit
        $ersetzen = static function (int $rid, string $nr, array $c, string $geschlecht, string $stand) use ($db, $wegT, $wegP, $anlegen, $wer): void {
            $wegT->execute([$rid]); $wegP->execute([$rid]);
            self::vermerk($db, $anlegen($nr, $c, $geschlecht, $stand, ['nummer_seit' => ['t2med', time()]]), $wer !== '' ? $wer : 'Liste aus T2med', 'Andere Person hinter dieser Nummer, Angaben entfernt');
        };
        $merken = $db->prepare("UPDATE patienten SET quelle = 't2med', hand = ?, t2stand = ? WHERE rid = ?");
        $telefone = $db->prepare('SELECT original, art FROM telefone WHERE rid = ? ORDER BY rowid');
        $stapel = $db->prepare("SELECT i.rowid AS zeile, i.nummer, i.vorname, i.nachname, i.geburt, i.nummern, i.stand, i.email, i.geschlecht, p.rid, p.vorname AS p_vorname, p.nachname AS p_nachname, p.geburt AS p_geburt, p.email AS p_email, p.herkunft AS p_herkunft, p.quelle, p.hand, p.t2stand
            FROM imp i LEFT JOIN patienten p ON $zu WHERE i.rowid > CAST(? AS INTEGER) AND (p.rid IS NULL OR p.t2stand <> i.stand) ORDER BY i.rowid LIMIT 1000");
        for ($nach = 0; ; ) {
            $stapel->execute([$nach]);
            $zeilen = $stapel->fetchAll();
            if (!$zeilen) break;
            foreach ($zeilen as $z) {
                $nach = (int)$z['zeile'];
                $nr = (string)$z['nummer'];
                $stand = (string)$z['stand'];
                $c = ['vorname' => $z['vorname'], 'nachname' => $z['nachname'], 'geburt' => $z['geburt'], 'email' => (string)$z['email'], 'nummern' => (array)json_decode((string)$z['nummern'], true)];
                $sicherung = !empty($s['sicherung']);
                if ($z['rid'] === null) {
                    $o['neu']++;
                    if ($anwenden) $anlegen($nr, $c, (string)$z['geschlecht'], $stand);
                    continue;
                }
                $rid = (int)$z['rid'];
                $telefone->execute([$rid]);
                $a = ['vorname' => $z['p_vorname'], 'nachname' => $z['p_nachname'], 'geburt' => $z['p_geburt'], 'email' => (string)$z['p_email'], 'nummern' => $telefone->fetchAll()];
                $eigen = (int)$z['hand'] === 1 || $z['quelle'] === 'hand';
                $beispiel = static fn(): array => ['rid' => $rid, 'nummer' => $nr, 'hier' => ['vorname' => $a['vorname'], 'nachname' => $a['nachname'], 'geburt' => $a['geburt'], 'email' => $a['email'], 'telefone' => array_column($a['nummern'], 'original')],
                    't2med' => ['vorname' => $c['vorname'], 'nachname' => $c['nachname'], 'geburt' => $c['geburt'], 'email' => $c['email'], 'telefone' => array_column($c['nummern'], 'original')]];
                if (self::anderePerson($a, $c)) {
                    $o[$eigen ? 'abweichend' : 'andere']++;
                    if ($eigen) $o['andere_eigen']++;
                    if (count($o['andere_liste']) < 50) $o['andere_liste'][] = $beispiel();
                    if (!$anwenden) continue;
                    if ($eigen && $wahl === 'offen') continue;
                    if ($eigen && $wahl === 'hand') $merken->execute([1, $stand, $rid]);
                    else { $ersetzen($rid, $nr, $c, (string)$z['geschlecht'], $stand); $o['ersetzt']++; }
                    continue;
                }
                $herkunft = self::herkunft(['herkunft' => $z['p_herkunft']]);
                $luecke = false;
                if ($sicherung) {
                    foreach (['vorname', 'geburt', 'email'] as $f) if ($c[$f] === '' && $a[$f] !== '') { $c[$f] = $a[$f]; $luecke = true; }
                    if ($z['nummern'] === 'null' && $a['nummern']) { $c['nummern'] = $a['nummern']; $luecke = true; }
                }
                // Bleibt die eigene Adresse nach der Regel, zählt sie beim Vergleich nicht als Unterschied
                [$mailRegel, , $bleibt] = $mailWahl($a['email'], $herkunft, $c['email']);
                if ($bleibt) $o['kontakt_bleibt']++;
                $c['email'] = $mailRegel;
                if (self::gleich($a, $c)) {
                    $o['gleich']++;
                    if ($anwenden) $merken->execute([$luecke && $eigen ? 1 : 0, $stand, $rid]);
                    continue;
                }
                if (!$eigen) {
                    $o['geaendert']++;
                    [$mail, $h] = $mailWahl($a['email'], $herkunft, $c['email']);
                    if ($anwenden) {
                        $aendern->execute([$c['vorname'], $c['nachname'], $c['geburt'], self::suchname($c['vorname'], $c['nachname']), 0, $stand, $mail, (string)json_encode((object)$h), $rid]);
                        self::nummernSchreiben($db, $rid, $c['nummern'], $vorwahl);
                    }
                    continue;
                }
                $o['abweichend']++;
                if (count($o['beispiele']) < 50) $o['beispiele'][] = $beispiel();
                if (!$anwenden || $wahl === 'offen') continue;
                if ($wahl === 'hand') { $merken->execute([1, $stand, $rid]); continue; }
                $nummern = $c['nummern'];
                if ($wahl === 'beide') {
                    $da = array_map(fn($t) => preg_replace('/\D/', '', $t['original']), $nummern);
                    foreach ($a['nummern'] as $t) if (!in_array(preg_replace('/\D/', '', $t['original']), $da, true)) $nummern[] = $t;
                    $nummern = array_slice($nummern, 0, self::MAX_TELEFONE);
                }
                // E-Mail nach der Regel; beim Zusammenführen bleibt die eigene auch ohne vermerkte Herkunft, wenn T2med keine hat
                [$mail, $h] = $mailWahl($a['email'], $herkunft, $c['email']);
                if ($wahl === 'beide' && $c['email'] === '' && $a['email'] !== '') $mail = $a['email'];
                $aendern->execute([$c['vorname'], $c['nachname'], $c['geburt'], self::suchname($c['vorname'], $c['nachname']), $wahl === 'beide' && (count($nummern) > count($c['nummern']) || $mail !== $c['email']) || $luecke ? 1 : 0, $stand, $mail, (string)json_encode((object)$h), $rid]);
                self::nummernSchreiben($db, $rid, $nummern, $vorwahl);
            }
        }
        if ($anwenden) {
            self::geschlechtErgaenzen($db, $zu);
            self::t2Abgleich($db);
            // „stand_datei“ = wann zuletzt eine Liste eingelesen wurde; der Abgleich aus der T2med-Sicherung lässt es stehen
            if (empty($s['sicherung'])) $db->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['stand_datei', (string)time()]);
            else $db->exec("INSERT OR IGNORE INTO meta (k, v) SELECT 'stand_datei', IFNULL((SELECT v FROM meta WHERE k = 'stand'), '0')");
            $db->prepare('INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')->execute(['stand', (string)time()]);
            $db->commit();
            self::auskunftAufraeumen();        // entfernte Patienten, andere Person hinter der Nummer: auch die unterschriebenen PDFs
        }
        return $o;
    }

    // ---- Abgleich mit der Datensicherung von T2med (VerzeichnisAbgleich) ---------------------------------------------------------
    private const SICHERUNG_TEL = ['privat' => 'Privat', 'mobil' => 'Mobil', 'dienstlich' => 'Arbeit', 'fax' => 'Fax'];

    /**
     * Stammdaten aus der Datensicherung wie eine gelesene Liste vergleichen und – mit $anwenden – übernehmen; Regeln und Zahlen wie abgleich(). Die Lieferung steht dabei nur im
     * Arbeitsspeicher (eigene Tabelle dieser Verbindung), ein gerade laufendes Einlesen einer Liste bleibt unberührt. Verstorbene kommen nicht neu dazu.
     * @param iterable<list<array<string,mixed>>> $teile Patienten je Teil (VerzeichnisLieferung) @param string $wahl offen | t2med | hand | beide
     */
    public static function sicherungAbgleich(iterable $teile, bool $anwenden, string $wahl, bool $fehlendeEntfernen, string $wer): array {
        if (!in_array($wahl, ['offen', 't2med', 'hand', 'beide'], true)) throw new \InvalidArgumentException('Bitte wählen, was mit den abweichenden Einträgen geschehen soll.');
        $db = self::schreiben();
        try {
            $db->exec('PRAGMA temp_store = MEMORY');
            $db->exec("CREATE TEMP TABLE imp (nummer TEXT PRIMARY KEY, vorname TEXT NOT NULL, nachname TEXT NOT NULL, geburt TEXT NOT NULL, nummern TEXT NOT NULL, stand TEXT NOT NULL, unklar INTEGER NOT NULL, email TEXT NOT NULL, geschlecht TEXT NOT NULL)");
            $neu = $db->prepare('INSERT INTO temp.imp VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)');
            $da = $db->prepare("SELECT 1 FROM patienten WHERE art = 'patient' AND nummer = ?");
            $tote = 0;
            foreach ($teile as $patienten) foreach ($patienten as $p) {
                if (isset($p['gestorben'])) { $da->execute([$p['nr']]); if ($da->fetchColumn() === false) { $tote++; continue; } }
                $nummern = null;
                foreach ($p['telefon'] ?? [] as $t) if (preg_match('/[0-9]{3}/', $t['nummer'])) $nummern[preg_replace('/\D/', '', $t['nummer'])] ??= ['original' => self::text($t['nummer'], 40), 'art' => self::SICHERUNG_TEL[$t['art'] ?? ''] ?? ''];
                if ($nummern) $nummern = array_slice(array_values($nummern), 0, self::MAX_TELEFONE);
                $mail = ''; foreach ($p['email'] ?? [] as $m) if (($mail = self::email($m)) !== '') break;
                [$vor, $nach, $geb] = [self::text($p['vorname'] ?? '', 80), self::text(trim(($p['vorsatz'] ?? '') . ' ' . $p['nachname']), 80), $p['geburt'] ?? ''];
                $pruef = [$vor, $nach, $geb, $nummern]; if ($mail !== '') $pruef[] = $mail;
                $neu->execute([$p['nr'], $vor, $nach, $geb, (string)json_encode($nummern), hash('sha256', (string)json_encode($pruef)), $mail, ['m' => 'male', 'w' => 'female', 'd' => 'other'][$p['geschlecht'] ?? ''] ?? '']);
            }
            return self::abgleichRechnen(['verstorben' => $tote, 'ohne_nummer' => 0, 'doppelt' => 0, 'kopf' => [], 'sicherung' => true], $anwenden, $wahl, $fehlendeEntfernen, $wer);
        } finally {
            if ($db->inTransaction()) $db->rollBack();
            unset($neu, $da, $db);
            self::zuruecksetzen();          // schließt die Verbindung und damit die Tabelle im Arbeitsspeicher
            if ($anwenden) self::vorschauVerwerfen();
        }
    }

    /** Nichts von Hand, kein Wunsch, keine Einwilligung, kein Heim: Das könnte alles wieder aus T2med kommen. */
    private const UNBERUEHRT = "p.hand = 0 AND p.handy = '' AND p.notiz = '' AND p.gruppe = '' AND p.rechnung = '' AND p.dokumente = '' AND p.passwort = '' AND p.einw = '' AND p.einw_sms = '' AND p.einw_erinnerung = '' AND p.einw_abrechnung = ''
        AND p.geprueft = 0 AND p.anfrage = 0 AND p.heim = 0 AND p.zimmer = '' AND p.weg NOT IN ('hand', 'beide') AND p.vertretung = 0 AND NOT EXISTS (SELECT 1 FROM notizen x WHERE x.rid = p.rid) AND NOT EXISTS (SELECT 1 FROM auskunft x WHERE x.rid = p.rid)
        AND NOT EXISTS (SELECT 1 FROM t2med_offen x WHERE x.rid = p.rid) AND NOT EXISTS (SELECT 1 FROM verlauf x WHERE x.rid = p.rid AND x.text NOT LIKE '%aus T2med übernommen' AND x.text NOT LIKE '%(Liste der %' AND x.text NOT LIKE '%(Pin in T2med) aufgehoben' AND x.text NOT LIKE 'Andere Person hinter %')";

    /** Altpatienten (Patientenauswahl): wer noch genau so aus T2med da ist und woran im Verzeichnis nichts hängt. @param array<int,string> $alt rid => Patientennummer @return array{alle:list<int>, frei:list<int>} */
    public static function altDa(array $alt, ?\PDO $db = null): array {
        $o = ['alle' => [], 'frei' => []];
        foreach (($db ??= self::db()) ? array_chunk($alt, 400, true) : [] as $teil) {
            $st = $db->prepare("SELECT p.rid, p.nummer, p.herkunft, (" . self::UNBERUEHRT . ") AS frei FROM patienten p WHERE p.art = 'patient' AND p.quelle = 't2med' AND p.rid IN (" . implode(',', array_map(intval(...), array_keys($teil))) . ')');
            $st->execute();
            foreach ($st->fetchAll() as $z) {
                if ((string)$z['nummer'] !== $teil[(int)$z['rid']]) continue;
                $o['alle'][] = (int)$z['rid'];
                if ((int)$z['frei'] === 1 && !array_filter(self::herkunft($z), static fn(mixed $h): bool => ($h[0] ?? '') !== 't2med')) $o['frei'][] = (int)$z['rid'];
            }
        }
        return $o;
    }

    /** Entfernt sie in einem Zug; was inzwischen jemand angefasst hat, bleibt. @param array<int,string> $alt @return list<int> entfernte */
    public static function altEntfernen(array $alt): array {
        if (!$alt || !self::db()) return [];
        $db = self::schreiben(); $db->exec('BEGIN IMMEDIATE');
        try {
            $weg = self::altDa($alt, $db)['frei'];
            foreach (array_chunk($weg, 400) as $teil) foreach (['telefone', 'patienten'] as $t) $db->exec("DELETE FROM $t WHERE rid IN (" . implode(',', $teil) . ')');
            $db->exec('COMMIT');
        } catch (\Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
        if ($weg) { self::auskunftAufraeumen(); self::vorschauVerwerfen(); }
        return $weg;
    }

    /** Einträge zu Patientennummern, für die weiteren Angaben aus der Datensicherung; je Nummer der älteste, wie beim Einlesen. @param list<string> $nummern @return array<string,array> */
    public static function zuNummern(array $nummern): array {
        $o = [];
        foreach (($db = self::db()) ? array_chunk($nummern, 400) : [] as $teil) {
            $st = $db->prepare("SELECT rid, nummer, vorname, nachname, geburt, versicherung, anschrift, herkunft, gestorben, weg FROM patienten WHERE art = 'patient' AND nummer IN (" . implode(',', array_fill(0, count($teil), '?')) . ') ORDER BY rid DESC');
            $st->execute($teil);
            foreach ($st->fetchAll() as $z) $o[(string)$z['nummer']] = $z;
        }
        return $o;
    }

    /** Versicherung, Anschrift, Sterbedatum und den Pin „nicht mehr bei uns“ aus der Datensicherung eintragen; im Verlauf ohne Werte. @param list<array{rid:int, werte:array<string,string>, herkunft:array, was:list<string>}> $liste */
    public static function sicherungSetzen(array $liste, string $wer): void {
        if (!$liste) return;
        $db = self::schreiben();
        $jetzt = time();
        $db->beginTransaction();
        foreach ($liste as $x) {
            $w = array_intersect_key($x['werte'], ['versicherung' => 1, 'anschrift' => 1, 'gestorben' => 1, 'weg' => 1]);
            $db->prepare('UPDATE patienten SET ' . implode('', array_map(static fn(string $k): string => "$k = ?, ", array_keys($w))) . 'herkunft = ?, geaendert = ? WHERE rid = ?')->execute([...array_values($w), (string)json_encode((object)$x['herkunft']), $jetzt, $x['rid']]);
            if ($x['was']) self::vermerk($db, $x['rid'], $wer, implode(', ', $x['was']) . ' aus T2med übernommen', $jetzt);
        }
        $db->commit();
        self::vorschauVerwerfen();
    }

    /** Anschrift aus einzelnen Feldern der Datensicherung, in derselben Schreibweise wie von Hand. */
    public static function anschriftAus(array $a): string {
        return self::anschrift(implode("\n", array_filter([trim(($a['strasse'] ?? '') . ' ' . ($a['hausnummer'] ?? '')), $a['zusatz'] ?? '', trim(($a['plz'] ?? '') . ' ' . ($a['ort'] ?? '')), preg_match('/^(d|de|deu|deutschland)$/iD', $a['land'] ?? '') ? '' : $a['land'] ?? ''], 'strlen')));
    }

    /**
     * Geschlecht aus der gelesenen Liste still übernehmen, auch bei Unveränderten und von Hand Geänderten – es ist nie ein Konflikt. Von Hand
     * gewähltes bleibt, ein leeres in T2med löscht nichts. Nur bei derselben Person: gleiches Geburtsdatum oder (hier berichtigt) gleicher Vor- und
     * Nachname; fehlt das Geburtsdatum, gleicher Nachname (Einträge, bei denen die eigene Fassung gegen T2med behalten wurde).
     */
    private static function geschlechtErgaenzen(\PDO $db, string $zu): void {
        $db->exec("UPDATE patienten AS p SET geschlecht = i.geschlecht FROM imp i WHERE i.geschlecht <> '' AND $zu AND p.geschlecht <> i.geschlecht
            AND instr(p.herkunft, '\"geschlecht\":[\"hand\"') = 0 AND CASE WHEN p.geburt <> '' AND i.geburt <> '' THEN p.geburt = i.geburt OR (p.vorname = i.vorname AND p.nachname = i.nachname) ELSE p.nachname = i.nachname END");
    }

    /**
     * Seit wann gehört diese Patientennummer der Person im Verzeichnis (0 = schon immer)? Beim Einlesen gesetzt, wenn die Nummer an jemand anderen ging. Was
     * Module unter der Nummer allein gemerkt haben (Unterschriften, gewählter Patient), gilt nur ab dann.
     */
    public static function nummerSeit(string $nummer): int {
        $e = self::nachPatientennummer($nummer);
        $s = $e ? self::herkunft($e)['nummer_seit'] ?? null : null;
        return is_array($s) && is_int($s[1] ?? null) ? $s[1] : 0;
    }

    /**
     * Gehört dieselbe Patientennummer hier und dort klar zu zwei Menschen? Nur, wenn Name UND Geburtsdatum anders sind (fehlt ein Geburtsdatum: Vor- und Nachname).
     * Im Zweifel dieselbe Person, denn danach werden ihre Angaben gelöscht. Nie anders sind: Heirat, Doppelname, zweiter oder nur noch einer von mehreren
     * Vornamen, vertauschte Felder, Titel, Umlaute, ein Tippfehler – und ein berichtigtes Geburtsdatum (Tag, Monat oder Jahr anders, Tag und Monat vertauscht)
     * auch nicht zusammen mit einem neuen Vor- oder Nachnamen. $a, $b: vorname, nachname (auch ganzer Name in einem Feld), geburt oder geburtsdatum.
     */
    public static function anderePerson(array $a, array $b): bool {
        [$ga, $gb] = [(string)($a['geburt'] ?? $a['geburtsdatum'] ?? ''), (string)($b['geburt'] ?? $b['geburtsdatum'] ?? '')];
        $datum = $ga !== '' && $gb !== '';
        if ($datum && $ga === $gb) return false;
        // Eigene Zerlegung statt woerter(): Die lässt fremde Buchstaben weg, zwei verschiedene Namen sähen dann gleich aus.
        $teile = static function (string $s): array {
            // Zusammengesetzte Zeichen (u + ¨) und Akzente ohne die Erweiterung intl: einmal steht „Şahin“, einmal „Sahin“ da
            $s = strtr(mb_strtolower($s), self::AKZENTE + ["a\u{308}" => 'ä', "o\u{308}" => 'ö', "u\u{308}" => 'ü']);
            $t = preg_split('/[^\p{L}\p{N}]+/u', self::suchname('', (string)preg_replace('/\p{M}+/u', '', $s)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $t = array_diff($t, self::TITEL);
            $t = array_diff($t, self::VORSATZ) ?: $t;
            return array_values(array_map(static fn(string $x): string => strtr($x, ['ae' => 'a', 'oe' => 'o', 'ue' => 'u']), $t));       // „Müller“, „Mueller“ und „Muller“
        };
        $gleich = static fn(string $x, string $y): bool => $x === $y || (min(strlen($x), strlen($y)) >= 4 && levenshtein($x, $y) <= 1);
        $passt = static function (array $x, array $y) use ($gleich): bool {
            if (!$x || !$y || $gleich(implode('', $x), implode('', $y))) return true;       // „Anna-Lena“ und „Annalena“; fehlt eine Seite, spricht nichts dagegen
            foreach ($x as $p) foreach ($y as $q) if (mb_strlen($p) > 1 && $gleich($p, $q)) return true;       // nicht am Anfangsbuchstaben eines zweiten Vornamens
            return false;
        };
        [$va, $na, $vb, $nb] = array_map($teile, [(string)$a['vorname'], (string)$a['nachname'], (string)$b['vorname'], (string)$b['nachname']]);
        if (!$datum && min(count($va) + count($na), count($vb) + count($nb)) < 2) return false;       // ein einzelnes Wort ohne Geburtsdatum beweist nichts
        if (!$va || !$na || !$vb || !$nb) $vor = $nach = $passt([...$va, ...$na], [...$vb, ...$nb]);       // ganzer Name in einem Feld
        else {
            if ($passt($va, $nb) && $passt($na, $vb)) return false;                        // Vor- und Nachname vertauscht
            [$vor, $nach] = [$passt($va, $vb), $passt($na, $nb)];
        }
        if (!$vor && !$nach) return true;
        if (!$datum || ($vor && $nach)) return false;
        [$x, $y] = [explode('-', $ga), explode('-', $gb)];
        return count(array_diff_assoc($x, $y)) > 1 && !($x[0] === $y[0] && ($x[1] ?? '') === ($y[2] ?? '') && ($x[2] ?? '') === ($y[1] ?? ''));
    }


    /** Namen der Spalten, aus denen die E-Mail-Adresse gelesen wird (für die Anzeige beim Prüfen). */
    public static function emailSpalten(array $kopf): array {
        $o = [];
        foreach ($kopf as $name) if (!preg_match('/^Telefon\s*\(/u', (string)$name) && preg_match('/mail/iu', (string)$name)) $o[] = self::text($name, 40);
        return $o;
    }

    /** Anzeigename „Nachname, Vorname“. */
    public static function name(array $p): string {
        return trim($p['nachname'] . ($p['vorname'] !== '' ? ', ' . $p['vorname'] : ''), ', ') ?: 'Patient';
    }
}
