<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Fachlogik des Moduls signatur: Vorlagen mit Platzhaltern, Vorgänge mit Status. Die Seite selbst (Ansicht, index.php)
 * ruft nur diese Funktionen. Alle Eingaben werden hier geprüft; Fehler als InvalidArgumentException mit lesbarem Text.
 */
final class Seite {
    public const ARTEN = ['igel' => 'IGeL-Vertrag', 'aufklaerung' => 'Patientenaufklärung', 'datenschutz' => 'Datenschutzerklärung', 'sonstige' => 'Sonstiges Dokument', 'team' => 'Team und Praktikum (Erklärung)', 'auskunft' => 'Auskunft an Angehörige'];
    /** Nur über einen Auftrag (Modul Personal, Verzeichnis der Basis), nie in der Auswahl für Patienten. */
    public const NUR_AUFTRAG = ['team', 'auskunft'];
    public const STATI = ['wartet' => 'Wartet auf Unterschrift', 'am_pad' => 'Wird am Pad unterschrieben', 'unterschrieben' => 'Unterschrieben', 'uebertragen' => 'In T2med abgelegt', 'fehler' => 'Fehler', 'abgebrochen' => 'Abgebrochen', 'bestaetigt' => 'Bestätigt'];
    /** Platzhalter in Vertragstexten: {{name}} wird beim Anlegen des Vorgangs eingesetzt. */
    public const PLATZHALTER = ['patient' => 'Name des Patienten', 'datum' => 'Heutiges Datum', 'praxis' => 'Name der Praxis', 'leistung' => 'Leistung oder Thema', 'vorname' => 'Vorname des Patienten', 'nachname' => 'Nachname des Patienten', 'anrede' => 'Anrede: Herr oder Frau (nur wenn T2med das Geschlecht kennt)', 'briefanrede' => 'Briefanrede, z. B. Sehr geehrter Herr Mustermann', 'geburtsdatum' => 'Geburtsdatum des Patienten', 'telefon' => 'Telefonnummer des Patienten', 'email' => 'E-Mail-Adresse des Patienten', 'adresse' => 'Anschrift des Patienten', 'leistungen' => 'Liste der Leistungen mit Preisen (aus der Kasse, sonst die Leistung)', 'betrag' => 'Betrag in Euro', 'laborwerte' => 'Zusätzliche Laborwerte mit Rechnung vom Labor (aus der Kasse, Blutabnahme)', 'gilt_bis' => 'Vertrag gilt für alle Behandlungen bis (letzter Tag, siehe „Gilt für“)',
        'auskunftsperson' => 'Auskunft: Name der Person', 'verhaeltnis' => 'Auskunft: Verhältnis zum Patienten', 'umfang' => 'Auskunft: Umfang', 'gueltig' => 'Auskunft: Gültigkeit'];
    /** So viele Zeilen aus der Kasse höchstens; app.js und Laborauftraege::ZEILEN_MAX in der Kasse gleich halten */
    public const MAX_LEISTUNGEN = 60;
    public const MAX_TEXT = 20000;
    /** So lange bleiben lesbare Stiftdaten abgeschlossener Vorgänge höchstens, in Tagen (fest; gleich wie „stiftdaten“ in fristen.json) */
    public const STIFT_TAGE = 30;

    /** Mustertexte beim ersten Start. Nur Beispiele: vor Gebrauch von der Praxis (ggf. juristisch) prüfen lassen. */
    public static function muster(): array {
        return [
            ['igel', 'IGeL-Vertrag (Muster)', "Individuelle Gesundheitsleistung\n\nPatient/in: {{patient}}\nDatum: {{datum}}\nLeistungen:\n{{leistungen}}\nVoraussichtliche Kosten insgesamt: {{betrag}} Euro\n\nIch wünsche die genannte Leistung, die nicht zum Leistungsumfang der gesetzlichen Krankenversicherung gehört. Ich wurde darüber informiert, dass ich die Kosten selbst trage und dass ich die Leistung auch ablehnen kann.\n\n{{praxis}}"],
            ['aufklaerung', 'Patientenaufklärung (Muster)', "Aufklärung und Einwilligung\n\nPatient/in: {{patient}}\nDatum: {{datum}}\nThema: {{leistung}}\n\nIch wurde über Ablauf, Nutzen und mögliche Risiken aufgeklärt und konnte Fragen stellen. Ich willige in die besprochene Maßnahme ein.\n\n{{praxis}}"],
            ['datenschutz', 'Datenschutzerklärung (Muster)', "Information zum Datenschutz\n\nPatient/in: {{patient}}\nDatum: {{datum}}\n\nIch habe die Informationen zur Verarbeitung meiner Gesundheitsdaten in der Praxis erhalten und zur Kenntnis genommen.\n\n{{praxis}}"],
        ];
    }

    /**
     * Muster für Erklärungen des Teams und der Praktikanten (Art „team“, ausgelöst im Modul Personal). Nur ein Gerüst: vor Gebrauch von
     * der Praxis (ggf. juristisch) prüfen lassen.
     */
    public const TEAM_MUSTER = ['team', 'Schweigepflicht und Datenschutz (Team und Praktikum)', "Verpflichtung auf Schweigepflicht und Datenschutz\n\nName: {{patient}}\nDatum: {{datum}}\nPraxis: {{praxis}}\n\nIch verpflichte mich, über alles, was mir bei meiner Tätigkeit in der Praxis über Patientinnen und Patienten und ihre Angehörigen bekannt wird, Stillschweigen zu bewahren – auch gegenüber Familie und Freunden und auch nach dem Ende meiner Tätigkeit. Mir ist bekannt, dass eine Verletzung der Schweigepflicht strafbar ist (§ 203 Strafgesetzbuch).\n\nPersonenbezogene Daten, insbesondere Gesundheitsdaten, verarbeite ich nur, soweit es meine Aufgabe erfordert, und nur nach Weisung der Praxis. Ich gebe keine Daten, Unterlagen oder Fotos aus der Praxis weiter, nehme sie nicht mit und speichere sie nicht auf eigenen Geräten.\n\nIch wurde über die Regeln der Praxis zum Umgang mit Patientendaten unterrichtet und habe Gelegenheit gehabt, Fragen zu stellen."];

    /** Muster „Wer darf Auskunft bekommen?“ (Art „auskunft“, ausgelöst im Verzeichnis der Basis). Nur ein Gerüst: vor Gebrauch von der Praxis (ggf. juristisch) prüfen lassen. */
    public const AUSKUNFT_MUSTER = ['auskunft', 'Auskunft an Angehörige (Muster)', "Auskunft an Angehörige und Vertrauenspersonen\n\nPatient/in: {{patient}}\nGeboren am: {{geburtsdatum}}\nDatum: {{datum}}\n\nIch erlaube dieser Praxis ({{praxis}}), der folgenden Person Auskunft über mich zu geben, auch am Telefon:\n\nName: {{auskunftsperson}}\nVerhältnis zu mir: {{verhaeltnis}}\nUmfang: {{umfang}}\nGültig: {{gueltig}}\n\nInsoweit entbinde ich die Ärztinnen und Ärzte und das Team der Praxis von der Schweigepflicht.\n\nMeine Erlaubnis ist freiwillig. Ich kann sie jederzeit und ohne Angabe von Gründen in der Praxis widerrufen. Ab dem Widerruf bekommt diese Person keine Auskunft mehr. Gebe ich keine Erlaubnis, hat das keinen Einfluss auf meine Behandlung."];

    /**
     * Muster „Zusätzliche Laborwerte“ (Vertrag vor der Blutabnahme, Übergabe aus der Kasse): Positionen und Summe der Praxis, getrennt davon die Werte, die das
     * Labor berechnet. Nur ein Gerüst: vor Gebrauch von der Praxis (ggf. juristisch) prüfen lassen.
     */
    public const LABOR_MUSTER = ['igel', 'Zusätzliche Laborwerte (Muster)', "Vereinbarung über zusätzliche Laborwerte\n\nPatient/in: {{patient}}\nGeboren am: {{geburtsdatum}}\nDatum: {{datum}}\n\nRechnung der Praxis nach GOÄ:\n{{leistungen}}\nSumme: {{betrag}} Euro\n\nRechnung vom Labor:\n{{laborwerte}}\nFür diese Werte schickt mir das Labor eine eigene Rechnung. Genannte Preise sind Richtwerte.\n\nIch wünsche diese Laborwerte zusätzlich, ohne Beschwerden und auf eigenen Wunsch. Ich weiß, dass ich sie selbst bezahle und dass ich sie ablehnen kann, ohne dass sich an meiner übrigen Behandlung etwas ändert.\n\n{{praxis}}"];

    public static function pdo(): \PDO { return Speicher::pdo(); }

    /** Einzeiliger Text ohne Steuerzeichen, mit Längengrenze. */
    public static function zeile(mixed $wert, string $name, int $max, bool $pflicht = true): string {
        $s = trim((string)$wert);
        if (preg_match('/[\x00-\x1f\x7f]/u', $s)) throw new \InvalidArgumentException("$name enthält ungültige Zeichen.");
        if (mb_strlen($s) > $max) throw new \InvalidArgumentException("$name ist zu lang (höchstens $max Zeichen).");
        if ($pflicht && $s === '') throw new \InvalidArgumentException("$name fehlt.");
        return $s;
    }

    /** Mehrzeiliger Vertragstext: Zeilenumbrüche vereinheitlicht, nur Tabulator und Zeilenumbruch als Steuerzeichen. */
    public static function text(mixed $wert, string $name): string {
        $s = trim(str_replace(["\r\n", "\r"], "\n", (string)$wert));
        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $s)) throw new \InvalidArgumentException("$name enthält ungültige Zeichen.");
        if ($s === '') throw new \InvalidArgumentException("$name fehlt.");
        if (mb_strlen($s) > self::MAX_TEXT) throw new \InvalidArgumentException("$name ist zu lang (höchstens " . self::MAX_TEXT . ' Zeichen).');
        return $s;
    }

    /** Platzhalter eines Textes; unbekannte werden abgelehnt, damit Tippfehler nicht unbemerkt auf dem Pad landen. */
    public static function pruefePlatzhalter(string $text): void {
        preg_match_all('/\{\{\s*([^{}]*?)\s*\}\}/u', $text, $m);
        foreach ($m[1] as $name) {
            if (!isset(self::PLATZHALTER[$name])) throw new \InvalidArgumentException('Unbekannter Platzhalter {{' . $name . '}}. Erlaubt: ' . implode(', ', array_map(fn($k) => '{{' . $k . '}}', array_keys(self::PLATZHALTER))) . '.');
        }
        if (preg_match('/\{\{|\}\}/', preg_replace('/\{\{\s*[^{}]*?\s*\}\}/u', '', $text) ?? '')) throw new \InvalidArgumentException('Geschweifte Klammern {{ }} sind nur für Platzhalter erlaubt und müssen paarweise stehen.');
    }

    /** Setzt die Platzhalter ein. Nicht angegebene Werte bleiben als Lücke "…" stehen und fallen beim Anlegen auf. */
    public static function einsetzen(string $text, array $werte): string {
        return preg_replace_callback('/\{\{\s*([^{}]*?)\s*\}\}/u', static function (array $m) use ($werte): string {
            $w = (string)($werte[$m[1]] ?? '');
            return $w === '' ? '…' : $w;
        }, $text) ?? $text;
    }

    // ---- Vorlagen ----

    public static function vorlagen(bool $nurAktive = false): array {
        $sql = 'SELECT * FROM vorlagen' . ($nurAktive ? ' WHERE aktiv=1' : '') . ' ORDER BY art, titel COLLATE NOCASE';
        return self::pdo()->query($sql)->fetchAll();
    }

    /** Der IGeL-Vertrag, den die Kasse für Leistungen mit „Unterschrift erforderlich“ verwendet: die älteste Vorlage der Art IGeL. Nicht löschbar, nicht abschaltbar, Art bleibt; der Inhalt ist frei bearbeitbar. */
    public static function festeVorlageId(): int {
        return (int)self::pdo()->query("SELECT id FROM vorlagen WHERE art='igel' ORDER BY id LIMIT 1")->fetchColumn();
    }

    public static function vorlage(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM vorlagen WHERE id=?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Bausteine einer Vorlage; ältere Vorlagen (nur Text) als ein Text-Baustein. */
    public static function bloeckeVon(array $vorlage): array {
        $b = json_decode((string)($vorlage['bloecke'] ?? ''), true);
        return is_array($b) && $b ? $b : Bausteine::ausAltemText((string)$vorlage['text']);
    }

    /**
     * Legt an (id 0) oder ändert. Aus dem Editor kommen Bausteine („bloecke“, JSON), sonst ein Text. Ändern sich Inhalt,
     * Titel oder Art, zählt die Fassung hoch (der Vorgang merkt sich, welche Fassung unterschrieben wurde).
     */
    // ---- Einstellungen, Einwilligungen mit Ablauf, IGeL-Zuordnung ----

    public const MONATE_STANDARD = 24;
    /** Sprachen der Vorlagen (DeepL-Kürzel in Kleinbuchstaben). */
    public const SPRACHEN = ['de' => 'Deutsch', 'en' => 'Englisch', 'tr' => 'Türkisch', 'ru' => 'Russisch', 'uk' => 'Ukrainisch', 'pl' => 'Polnisch',
        'fr' => 'Französisch', 'it' => 'Italienisch', 'es' => 'Spanisch', 'ro' => 'Rumänisch', 'el' => 'Griechisch'];

    public static function einstellung(string $name, string $vorgabe = ''): string {
        $st = self::pdo()->prepare('SELECT wert FROM einstellungen WHERE schluessel=?');
        $st->execute([$name]);
        $w = $st->fetchColumn();
        return $w === false ? $vorgabe : (string)$w;
    }

    public static function einstellungSetzen(string $name, string $wert): void {
        self::pdo()->prepare('INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON CONFLICT(schluessel) DO UPDATE SET wert=excluded.wert')->execute([$name, $wert]);
    }

    /** Öffentlicher Teil des Schlüssels vom Schlüsselblatt (schreibt die Basis, core/lib/praxisherz/stiftschluessel.py). */
    public static string $stiftDatei = '/var/lib/praxisherz/sicherung/stiftdaten.json';
    /** Stiftdaten verschlüsselt ins PDF: ab Werk an. */
    public static function stiftImPdf(): bool { return self::einstellung('stift_im_pdf', '1') !== '0'; }
    /** Kennung des Schlüssels für die Stiftdaten; '' = die Datensicherung ist noch nicht eingerichtet. */
    public static function stiftKennung(): string {
        $d = json_decode((string)@file_get_contents(self::$stiftDatei), true);
        return is_array($d) && is_string($d['kennung'] ?? null) && preg_match('/^[0-9A-F]{4}-[0-9A-F]{4}$/D', $d['kennung']) ? $d['kennung'] : '';
    }

    /** Wie lange Einwilligungen gelten (zentral für alle Vorlagen mit Ablauf), in Monaten. */
    public static function einwilligungMonate(): int {
        $m = (int)self::einstellung('einwilligung_monate', (string)self::MONATE_STANDARD);
        return $m >= 1 && $m <= 120 ? $m : self::MONATE_STANDARD;
    }

    public static function einwilligungMonateSetzen(mixed $wert): void {
        $m = filter_var($wert, FILTER_VALIDATE_INT);
        if ($m === false || $m < 1 || $m > 120) throw new \InvalidArgumentException('Gültigkeit: bitte 1 bis 120 Monate.');
        self::einstellungSetzen('einwilligung_monate', (string)$m);
        Datenschutz::melden();             // gilt auch für Unterschriften im Fragebogen
    }

    /** Schlüssel des Patienten für Einwilligungen: T2med-ID, sonst Prüfsumme aus Name und Geburtsdatum (ohne Geburtsdatum keiner). */
    public static function patientSchluessel(string $patientId, string $name, string $geburtsdatum): string {
        if ($patientId !== '') return 'p:' . $patientId;
        $name = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? ''));
        $geb = trim($geburtsdatum);
        return $name !== '' && $geb !== '' ? 'h:' . hash('sha256', $name . '|' . $geb) : '';
    }

    /** Unterschriebene Einwilligung merken (einmal je Vorgang; Ablage::lauf ruft es für jeden unterschriebenen Vorgang). */
    public static function einwilligungMerken(array $v, ?int $jetzt = null): void {
        if (!(int)($v['ablauf'] ?? 0) || ($v['patient_schluessel'] ?? '') === '' || !(int)$v['unterschrieben']) return;
        $vorlage = self::vorlage((int)$v['vorlage_id']);
        $original = $vorlage && (int)$vorlage['original'] > 0 ? (int)$vorlage['original'] : (int)$v['vorlage_id'];
        $bis = (new \DateTimeImmutable('@' . (int)$v['unterschrieben']))->modify('+' . self::einwilligungMonate() . ' months')->getTimestamp();
        // Prüfwerte für die Patientenkarte: Patientennummer und Name mit Geburtsdatum (der Schlüssel darüber hängt an der T2med-ID, die nur ein Aufruf aus T2med kennt)
        self::pdo()->prepare('INSERT OR IGNORE INTO einwilligungen (vorgang_id, schluessel, vorlage_id, original, titel, unterschrieben, bis, nummer_hash, person_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([(int)$v['id'], $v['patient_schluessel'], (int)$v['vorlage_id'], $original, (string)$v['titel'], (int)$v['unterschrieben'], $bis, ...Karte::vomVorgang($v)]);
    }

    /** Letzte Einwilligung je Vorlage (Sprachfassungen zählen zum Original) eines Patienten. @return list<array{vorlage_id:int,titel:string,unterschrieben:int,bis:int,gueltig:bool}> */
    public static function einwilligungen(string $schluessel, ?int $jetzt = null): array {
        if ($schluessel === '') return [];
        $jetzt ??= time();
        $st = self::pdo()->prepare('SELECT original, titel, MAX(unterschrieben) AS unterschrieben, MAX(bis) AS bis FROM einwilligungen WHERE schluessel=? GROUP BY original ORDER BY unterschrieben DESC');
        $st->execute([$schluessel]);
        return array_map(fn($r) => ['vorlage_id' => (int)$r['original'], 'titel' => (string)$r['titel'], 'unterschrieben' => (int)$r['unterschrieben'], 'bis' => (int)$r['bis'], 'gueltig' => (int)$r['bis'] > $jetzt], $st->fetchAll());
    }

    /** IGeL-Leistungen einer Vorlage (GOÄ-Ziffern oder Namen, mit Komma getrennt). */
    public static function leistungenListe(mixed $wert): string {
        $out = [];
        foreach (explode(',', (string)$wert) as $t) {
            $t = trim(preg_replace('/\s+/u', ' ', $t) ?? '');
            if ($t === '') continue;
            if (mb_strlen($t) > 80 || preg_match('/[\x00-\x1f\x7f<>]/u', $t)) throw new \InvalidArgumentException('IGeL-Leistung „' . mb_substr($t, 0, 30) . '“ ist ungültig (höchstens 80 Zeichen).');
            $out[mb_strtolower($t)] ??= $t;
        }
        if (count($out) > 40) throw new \InvalidArgumentException('Höchstens 40 IGeL-Leistungen je Vorlage.');
        return implode(', ', $out);
    }

    /**
     * Passende Vorlage für Leistungen aus der Kasse: die erste aktive Vorlage, deren IGeL-Liste eine GOÄ-Ziffer oder einen Namen
     * der Leistungen enthält; sonst der Standard (fester IGeL-Vertrag). @param list<array{code:string,label:string}> $leistungen
     */
    public static function vorlageFuerLeistungen(array $leistungen): int {
        foreach (self::vorlagen(true) as $v) {
            if ((string)$v['sprache'] !== 'de') continue;
            $eigene = self::zugeordnet($v);
            foreach ($leistungen as $l) if (self::trifft($l, $eigene)) return (int)$v['id'];
        }
        return self::festeVorlageId();
    }

    /** Vorschläge für Gruppen der Vorlagen (frei erweiterbar). */
    public const GRUPPEN = ['Aufklärungen', 'Administratives', 'IGeL'];

    /** Symbole je Vorlage (nur Namen aus der Symboltabelle der Basis), wie im Fragebogen nach Gruppen. */
    public const SYMBOLE = ['Medizin' => ['herz', 'puls', 'lunge', 'magen', 'niere', 'gehirn', 'knochen', 'tropfen', 'spritze', 'tablette', 'virus', 'thermometer', 'schmerz',
            'waage', 'ernaehrung', 'bewegung', 'schlaf', 'rauchen', 'glas', 'stimmung', 'kind', 'reise', 'schutz', 'arzt'],
        'Sonographie' => ['sono-abdomen', 'sono-schilddruese', 'sono-echo', 'sono-carotis', 'sono-venen'],
        'Allgemein' => ['dokument', 'checkliste', 'unterschrift', 'person', 'team', 'kalender', 'sprache', 'stern', 'info', 'euro']];
    public const ART_SYMBOL = ['igel' => 'euro', 'aufklaerung' => 'arzt', 'datenschutz' => 'schutz', 'sonstige' => 'dokument', 'team' => 'team', 'auskunft' => 'person'];
    public const FARBEN = 20;

    /** Symbol und Farbe einer Vorlage; ohne Wahl das Symbol der Dokumentart, Farbe 0 = Vorgabe. @return array{symbol:string,farbe:int} */
    public static function aussehen(array $vorlage): array {
        $s = (string)($vorlage['symbol'] ?? '');
        $bekannt = array_merge(...array_values(self::SYMBOLE));
        $f = (int)($vorlage['farbe'] ?? 0);
        return ['symbol' => in_array($s, $bekannt, true) ? $s : (self::ART_SYMBOL[(string)($vorlage['art'] ?? '')] ?? 'dokument'), 'farbe' => $f >= 1 && $f <= self::FARBEN ? $f : 0];
    }

    public static function gruppeZurArt(string $art): string {
        return match ($art) { 'igel' => 'IGeL', 'aufklaerung' => 'Aufklärungen', default => 'Administratives' };
    }

    /** Gruppen (Tags) einer Vorlage: Liste oder Text mit Kommas; höchstens 6, je 30 Zeichen. Ergebnis „A, B“. */
    public static function gruppenPruefen(mixed $wert): string {
        $teile = is_array($wert) ? $wert : explode(',', (string)$wert);
        $out = [];
        foreach ($teile as $t) {
            $t = trim(preg_replace('/\s+/u', ' ', (string)$t) ?? '');
            if ($t === '') continue;
            if (mb_strlen($t) > 30 || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._&\/+-]*$/uD', $t)) throw new \InvalidArgumentException('Gruppe „' . mb_substr($t, 0, 30) . '“: nur Buchstaben, Ziffern und . _ & / + - (höchstens 30 Zeichen).');
            $out[mb_strtolower($t)] ??= $t;
        }
        if (count($out) > 6) throw new \InvalidArgumentException('Höchstens 6 Gruppen je Vorlage.');
        return implode(', ', $out);
    }

    /** @return list<string> */
    public static function gruppenVon(array $vorlage): array {
        return array_values(array_filter(array_map('trim', explode(',', (string)($vorlage['gruppen'] ?? ''))), fn($g) => $g !== ''));
    }

    /** Alle verwendeten Gruppen, die Vorschläge zuerst. @return list<string> */
    public static function alleGruppen(array $vorlagen): array {
        $alle = [];
        foreach (array_merge(self::GRUPPEN, ...array_map([self::class, 'gruppenVon'], $vorlagen ?: [[]])) as $g) $alle[mb_strtolower($g)] ??= $g;
        return array_values($alle);
    }

    public const FERN = ['weiter' => 'Weiter', 'zurueck' => 'Zurück'];

    /** Am Pad blättern vom PC aus (Wunsch des Nutzers 19.12.2026): nur „Weiter“ und „Zurück“, nie „OK“ – unterschreiben und bestätigen kann nur der Patient. */
    public static function padTaste(int $id, string $taste): void {
        if (!isset(self::FERN[$taste])) throw new \InvalidArgumentException('Unbekannte Taste.');
        $st = self::pdo()->prepare("UPDATE vorgaenge SET fern=? WHERE id=? AND status='am_pad'");
        $st->execute([self::FERN[$taste], $id]);
        if ($st->rowCount() !== 1) throw new \InvalidArgumentException('Der Vorgang ist nicht mehr am Pad.');
    }

    public static function favorit(int $id, bool $an): void {
        if (!self::vorlage($id)) throw new \InvalidArgumentException('Vorlage nicht gefunden.');
        self::pdo()->prepare('UPDATE vorlagen SET favorit=? WHERE id=?')->execute([$an ? 1 : 0, $id]);
    }

    /** Zuletzt für Vorgänge gewählte aktive Vorlagen (neueste zuerst). @return list<int> */
    public static function zuletzt(int $anzahl = 4): array {
        $st = self::pdo()->prepare('SELECT g.vorlage_id FROM vorgaenge g JOIN vorlagen v ON v.id=g.vorlage_id WHERE v.aktiv=1 GROUP BY g.vorlage_id ORDER BY MAX(g.erstellt) DESC, MAX(g.id) DESC LIMIT ?');
        $st->execute([$anzahl]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    public const EXPORT_FORMAT = 'praxisherz-signatur-vorlagen';
    public const MAX_IMPORT = 20 * 1024 * 1024;

    /**
     * Vorlagen als JSON-Datei (Wunsch des Nutzers): Titel, Art, Gruppen, Kürzel, Bausteine; Bilder eingebettet (Base64).
     * Keine Patientendaten, keine Vorgänge. @param list<int> $ids leer = alle
     */
    public static function vorlagenExport(array $ids = []): string {
        $liste = []; $bilder = [];
        foreach (self::vorlagen() as $v) {
            if ($ids && !in_array((int)$v['id'], $ids, true)) continue;
            $bl = self::bloeckeVon($v);
            foreach ($bl as $b) if (($b['typ'] ?? '') === 'bild' && !empty($b['datei']) && ($pfad = Bausteine::bildPfad((string)$b['datei'])) !== null) $bilder[$b['datei']] = base64_encode((string)file_get_contents($pfad));
            $liste[] = ['titel' => (string)$v['titel'], 'art' => (string)$v['art'], 'gruppen' => (string)$v['gruppen'], 'kuerzel' => (string)$v['kuerzel'], 'aktiv' => (bool)(int)$v['aktiv'],
                'leistungen' => (string)$v['leistungen'], 'kassenleistungen' => json_decode((string)$v['kassenleistungen'] ?: '[]', true), 'preis' => (int)$v['preis'], 'gilt' => (int)$v['gilt'], 'ablauf' => (bool)(int)$v['ablauf'], 'zweite' => (string)$v['zweite'], 'sprache' => (string)$v['sprache'], 'bloecke' => $bl];
        }
        if (!$liste) throw new \InvalidArgumentException('Keine Vorlage zum Exportieren.');
        return json_encode(['format' => self::EXPORT_FORMAT, 'version' => 1, 'erstellt' => date('c'), 'vorlagen' => $liste, 'bilder' => (object)$bilder],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /**
     * Vorlagen aus einer Exportdatei als neue Vorlagen anlegen (nie überschreiben; gleicher Titel → „(Import)“).
     * Alles wird wie im Editor geprüft; Bilder neu gespeichert. Alles oder nichts. @return list<string> angelegte Titel
     */
    public static function vorlagenImport(string $roh): array {
        if ($roh === '' || strlen($roh) > self::MAX_IMPORT) throw new \InvalidArgumentException('Die Datei ist leer oder größer als 20 MB.');
        $d = json_decode($roh, true, 64);
        if (!is_array($d) || ($d['format'] ?? '') !== self::EXPORT_FORMAT || !is_array($d['vorlagen'] ?? null)) throw new \InvalidArgumentException('Das ist keine Exportdatei der Signatur-Vorlagen.');
        if ((int)($d['version'] ?? 0) !== 1) throw new \InvalidArgumentException('Diese Exportdatei stammt aus einer neueren Fassung. Bitte die Signatur aktualisieren.');
        if (!$d['vorlagen'] || count($d['vorlagen']) > 200) throw new \InvalidArgumentException('Die Datei enthält keine oder zu viele Vorlagen (höchstens 200).');
        $bilder = is_array($d['bilder'] ?? null) ? $d['bilder'] : [];
        $vorhanden = array_map(fn($v) => mb_strtolower((string)$v['titel']), self::vorlagen());
        $pdo = self::pdo();
        $pdo->beginTransaction();
        $titel = [];
        try {
            foreach ($d['vorlagen'] as $n => $v) {
                if (!is_array($v) || !is_array($v['bloecke'] ?? null)) throw new \InvalidArgumentException('Vorlage ' . ($n + 1) . ' ist unvollständig.');
                $bl = $v['bloecke'];
                foreach ($bl as &$b) {
                    if (!is_array($b) || ($b['typ'] ?? '') !== 'bild' || empty($b['datei'])) continue;
                    $roh64 = $bilder[(string)$b['datei']] ?? null;
                    $bytes = is_string($roh64) ? base64_decode($roh64, true) : false;
                    if ($bytes === false) throw new \InvalidArgumentException('Vorlage ' . ($n + 1) . ': ein Bild fehlt in der Datei.');
                    $b['datei'] = Bausteine::bildSpeichern($bytes);
                }
                unset($b);
                $t = self::zeile($v['titel'] ?? '', 'Titel', 80);
                $basis = $t;
                for ($i = 1; in_array(mb_strtolower($t), $vorhanden, true); $i++) $t = mb_substr($basis, 0, 68) . ' (Import' . ($i > 1 ? " $i" : '') . ')';
                $vorhanden[] = mb_strtolower($t);
                self::vorlageSpeichern(['art' => (string)($v['art'] ?? ''), 'titel' => $t, 'aktiv' => !empty($v['aktiv']), 'kuerzel' => (string)($v['kuerzel'] ?? ''),
                    'gruppen' => (string)($v['gruppen'] ?? ''), 'bloecke' => json_encode($bl, JSON_UNESCAPED_UNICODE),
                    'leistungen' => (string)($v['leistungen'] ?? ''), 'kassenleistungen' => Vertrag::ausExport($v['kassenleistungen'] ?? null), 'preis' => max(0, min(99999999, (int)($v['preis'] ?? 0))) / 100, 'gilt' => in_array($v['gilt'] ?? 0, Vertrag::MONATE, true) ? $v['gilt'] : 0, 'ablauf' => !empty($v['ablauf']), 'zweite' => (string)($v['zweite'] ?? ''),
                    'sprache' => isset(self::SPRACHEN[$v['sprache'] ?? '']) ? $v['sprache'] : 'de']);
                $titel[] = $t;
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return $titel;
    }

    public static function vorlageSpeichern(array $in): int {
        $id = (int)($in['id'] ?? 0);
        $art = (string)($in['art'] ?? '');
        if (!isset(self::ARTEN[$art])) throw new \InvalidArgumentException('Unbekannte Dokumentart.');
        $titel = self::zeile($in['titel'] ?? '', 'Titel', 80);
        $kuerzel = self::zeile($in['kuerzel'] ?? '', 'Kürzel', 12, false);
        if ($kuerzel !== '' && !preg_match('/^[A-Za-z0-9ÄÖÜäöüß_-]{1,12}$/uD', $kuerzel)) throw new \InvalidArgumentException('Das Kürzel für die Akte darf nur Buchstaben, Ziffern, _ und - enthalten (höchstens 12 Zeichen).');
        $gruppen = array_key_exists('gruppen', $in) ? self::gruppenPruefen($in['gruppen']) : null;
        $extra = [];
        if (array_key_exists('leistungen', $in)) $extra['leistungen'] = self::leistungenListe($in['leistungen']);
        if (array_key_exists('kassenleistungen', $in)) $extra['kassenleistungen'] = Vertrag::pruefen($in['kassenleistungen']);
        if (array_key_exists('preis', $in)) $extra['preis'] = Vertrag::cent($in['preis']);
        if (array_key_exists('gilt', $in)) $extra['gilt'] = Vertrag::monate($in['gilt']);
        if (array_key_exists('ablauf', $in)) $extra['ablauf'] = !empty($in['ablauf']) ? 1 : 0;
        if (array_key_exists('zweite', $in)) $extra['zweite'] = self::zeile($in['zweite'], 'Zweite Unterschrift', 60, false);
        if (array_key_exists('symbol', $in)) {
            $extra['symbol'] = (string)$in['symbol'];
            if ($extra['symbol'] !== '' && !in_array($extra['symbol'], array_merge(...array_values(self::SYMBOLE)), true)) throw new \InvalidArgumentException('Unbekanntes Symbol.');
        }
        if (array_key_exists('farbe', $in)) {
            $extra['farbe'] = (int)$in['farbe'];
            if ($extra['farbe'] < 0 || $extra['farbe'] > self::FARBEN) throw new \InvalidArgumentException('Unbekannte Farbe.');
        }
        if (array_key_exists('bloecke', $in)) {
            $bloecke = Bausteine::pruefen($in['bloecke']);
        } else {
            $text = self::text($in['text'] ?? '', 'Text');
            self::pruefePlatzhalter($text);
            $bloecke = Bausteine::ausAltemText($text);
        }
        $text = Bausteine::alsText($bloecke);
        if (mb_strlen($text) > self::MAX_TEXT) throw new \InvalidArgumentException('Die Vorlage ist zu lang.');
        $json = json_encode($bloecke, JSON_UNESCAPED_UNICODE);
        $aktiv = !empty($in['aktiv']) ? 1 : 0;
        $pdo = self::pdo();
        if ($id > 0) {
            $alt = self::vorlage($id);
            if (!$alt) throw new \InvalidArgumentException('Vorlage nicht gefunden.');
            if ($id === self::festeVorlageId()) { $art = 'igel'; $aktiv = 1; }
            if (!array_key_exists('kuerzel', $in)) $kuerzel = (string)$alt['kuerzel'];
            if ($gruppen !== null) self::pdo()->prepare('UPDATE vorlagen SET gruppen=? WHERE id=?')->execute([$gruppen, $id]);
            if (isset($extra['zweite']) && $extra['zweite'] !== (string)$alt['zweite']) $alt['titel'] .= "\0"; // zweite Unterschrift ändert das Dokument: neue Fassung
            foreach ($extra as $spalte => $wert) self::pdo()->prepare("UPDATE vorlagen SET $spalte=? WHERE id=?")->execute([$wert, $id]);
            $version = (int)$alt['version'] + (json_encode(self::bloeckeVon($alt), JSON_UNESCAPED_UNICODE) !== $json || $alt['titel'] !== $titel || $alt['art'] !== $art || $alt['kuerzel'] !== $kuerzel ? 1 : 0);
            $pdo->prepare('UPDATE vorlagen SET art=?, titel=?, text=?, bloecke=?, version=?, kuerzel=?, aktiv=?, muster=0, geaendert=? WHERE id=?')->execute([$art, $titel, $text, $json, $version, $kuerzel, $aktiv, time(), $id]);
            return $id;
        }
        if ((int)$pdo->query('SELECT COUNT(*) FROM vorlagen')->fetchColumn() >= 300) throw new \InvalidArgumentException('Es sind höchstens 300 Vorlagen möglich.');
        $pdo->prepare('INSERT INTO vorlagen (art, titel, text, bloecke, version, kuerzel, gruppen, aktiv, muster, geaendert, ablauf) VALUES (?, ?, ?, ?, 1, ?, ?, ?, 0, ?, ?)')->execute([$art, $titel, $text, $json, $kuerzel, $gruppen ?? self::gruppeZurArt($art), $aktiv, time(), $art === 'datenschutz' ? 1 : 0]);
        $neueId = (int)$pdo->lastInsertId();
        foreach ($extra as $spalte => $wert) $pdo->prepare("UPDATE vorlagen SET $spalte=? WHERE id=?")->execute([$wert, $neueId]);
        foreach (['sprache', 'original'] as $spalte) if (isset($in[$spalte])) $pdo->prepare("UPDATE vorlagen SET $spalte=? WHERE id=?")->execute([$in[$spalte], $neueId]);
        return $neueId;
    }

    public static function vorlageLoeschen(int $id): void {
        if (!self::vorlage($id)) throw new \InvalidArgumentException('Vorlage nicht gefunden.');
        if ($id === self::festeVorlageId()) throw new \InvalidArgumentException('Der IGeL-Vertrag der Kasse kann nicht gelöscht werden. Der Text lässt sich aber ändern.');
        // Bestehende Vorgänge behalten ihren fest eingesetzten Text; nur der Verweis wird gelöst.
        self::pdo()->prepare('UPDATE vorgaenge SET vorlage_id=NULL WHERE vorlage_id=?')->execute([$id]);
        self::pdo()->prepare('DELETE FROM vorlagen WHERE id=?')->execute([$id]);
    }

    // ---- Vorgänge ----

    /**
     * Leistungsliste aus der Kasse (JSON: [{code, label, cent}]) prüfen und bereinigen. Leer: keine Liste.
     * @return list<array{code:string,label:string,cent:int}>
     */
    public static function leistungenPruefen(mixed $json): array {
        if (!is_string($json) || trim($json) === '') return [];
        if (strlen($json) > 20000) throw new \InvalidArgumentException('Die Leistungsliste ist zu lang.');
        $liste = json_decode($json, true);
        if (!is_array($liste) || !array_is_list($liste) || count($liste) > self::MAX_LEISTUNGEN) throw new \InvalidArgumentException('Die Leistungsliste ist ungültig.');
        $out = [];
        foreach ($liste as $z) {
            if (!is_array($z) || !is_int($z['cent'] ?? null) || $z['cent'] < 0 || $z['cent'] > 99999999) throw new \InvalidArgumentException('Die Leistungsliste enthält einen ungültigen Preis.');
            // id = Kennung der Leistung in der Kasse (nur bei „Unterschrift erforderlich“): damit meldet die Signatur zurück, wofür unterschrieben ist.
            $id = is_string($z['id'] ?? null) && preg_match('/^[a-f0-9]{32}$/D', $z['id']) ? ['id' => $z['id']] : [];
            $out[] = $id + ['code' => self::zeile($z['code'] ?? '', 'GOÄ-Ziffer', 12, false), 'label' => self::zeile($z['label'] ?? '', 'Leistung', 120), 'cent' => $z['cent']];
        }
        return $out;
    }

    /** Leistungen (klein geschrieben), denen eine Vorlage zugeordnet ist; eine Sprachfassung ohne eigene Liste nimmt die des deutschen Originals. @return list<string> */
    private static function zugeordnet(array $vorlage): array {
        $liste = (string)$vorlage['leistungen'];
        if ($liste === '' && (int)$vorlage['original'] > 0) $liste = (string)(self::vorlage((int)$vorlage['original'])['leistungen'] ?? '');
        $aus = array_values(array_filter(array_map('trim', explode(',', mb_strtolower($liste)))));
        // Aus der Liste der Kasse gewählt: über die Kennung, ersatzweise über den Namen (die Übergabe kürzt ihn auf 120 Zeichen)
        foreach (Vertrag::gewaehlt($vorlage) as $l) array_push($aus, 'id:' . $l['id'], mb_strtolower(mb_substr($l['name'], 0, 120)));
        return $aus;
    }

    /** Schlüssel der Vorlage für die Startseite (app.js, data-leistungen): klein geschrieben, durch | getrennt. */
    public static function leistungsSchluessel(array $vorlage): string { return implode('|', array_map(static fn(string $x): string => str_replace('|', '/', $x), self::zugeordnet($vorlage))); }

    /** Gehört die Leistung (code, label, freiwillig id) zu einer dieser Zuordnungen? */
    private static function trifft(array $z, array $zuordnung): bool {
        return (($z['code'] ?? '') !== '' && in_array(mb_strtolower((string)$z['code']), $zuordnung, true)) || in_array(mb_strtolower((string)($z['label'] ?? '')), $zuordnung, true)
            || (($z['id'] ?? '') !== '' && in_array('id:' . $z['id'], $zuordnung, true));
    }

    /**
     * Für welche der übergebenen Leistungen gilt dieses Dokument? Braucht ein Patient zwei Verträge, darf der erste nicht für den zweiten zählen.
     *  - Leistungen, die der Vorlage zugeordnet sind (Editor → „Für IGeL-Leistungen“), immer.
     *  - Ein allgemeines Dokument (ohne Zuordnung), das die Leistungen nennt ({{leistungen}}, {{leistung}}), gilt für alle, die es nennt.
     *  - Sonst nur für Leistungen ohne eigene Vorlage: wenn das Dokument sie nennt oder ein allgemeiner Vertrag ist. Eine Datenschutzerklärung zählt nicht als Vertrag.
     * @param list<array{id?:string,code:string,label:string,cent:int}> $liste @return list<array{id?:string,code:string,label:string}>
     */
    /**
     * Zusätzliche Laborwerte aus der Kasse: Kennung des Angebots und die Werte, die das Labor berechnet (preis in Cent, null = nennt das Labor, 0 = schon enthalten).
     * null = keine Übergabe dieser Art. @return array{id:string, werte:list<array{name:string, preis:?int}>}|null
     */
    public static function laborPruefen(mixed $json): ?array {
        if (!is_string($json) || trim($json) === '') return null;
        $d = strlen($json) <= 20000 ? json_decode($json, true) : null;
        if (!is_array($d) || !is_string($d['id'] ?? null) || preg_match('/^[a-f0-9]{32}$/D', $d['id']) !== 1 || !is_array($d['werte'] ?? null) || !array_is_list($d['werte']) || count($d['werte']) > self::MAX_LEISTUNGEN) throw new \InvalidArgumentException('Die Liste der Laborwerte ist ungültig.');
        $werte = [];
        foreach ($d['werte'] as $w) {
            $preis = is_array($w) ? ($w['preis'] ?? null) : false;
            if ($preis !== null && (!is_int($preis) || $preis < 0 || $preis > 99999999)) throw new \InvalidArgumentException('Die Liste der Laborwerte enthält einen ungültigen Preis.');
            $werte[] = ['name' => self::zeile($w['name'] ?? '', 'Laborwert', 120), 'preis' => $preis];
        }
        return ['id' => $d['id'], 'werte' => $werte];
    }
    /** Steht der Platzhalter {{laborwerte}} in dieser Vorlage? Nur damit lassen sich zusätzliche Laborwerte vereinbaren. */
    public static function fuerLabor(array $vorlage): bool { return preg_match('/\{\{\s*laborwerte\s*\}\}/u', (string)$vorlage['text']) === 1; }

    public static function deckt(array $vorlage, array $liste): array {
        $eigene = self::zugeordnet($vorlage);
        $selbst = [(int)$vorlage['id'], (int)$vorlage['original']];
        $andere = [];
        foreach (self::vorlagen(true) as $v) if (!in_array((int)$v['id'], $selbst, true) && (int)$v['original'] !== (int)$vorlage['id'] && (string)$v['sprache'] === 'de') array_push($andere, ...self::zugeordnet($v));
        $alleGenannt = preg_match('/\{\{\s*leistungen\s*\}\}/u', (string)$vorlage['text']) === 1;
        $kurz = preg_match('/\{\{\s*leistung\s*\}\}/u', (string)$vorlage['text']) === 1 ? mb_substr(implode(', ', array_column($liste, 'label')), 0, 120) : '';
        $out = [];
        foreach ($liste as $z) {
            $genannt = $alleGenannt || ($kurz !== '' && str_contains($kurz, $z['label']));
            $woanders = self::trifft($z, $andere);
            $ja = self::trifft($z, $eigene) || ($genannt && (!$eigene || !$woanders)) || (!$genannt && !$eigene && !$woanders && $vorlage['art'] !== 'datenschutz');
            if ($ja) { unset($z['cent']); $out[] = $z; }
        }
        return $out;
    }

    private static function euro(int $cent): string { return number_format($cent / 100, 2, ',', '.'); }

    /**
     * Legt einen Vorgang an. Der Text wird jetzt eingesetzt und fest gespeichert: Spätere Änderungen an der Vorlage
     * ändern nichts an dem, was der Patient unterschreibt. $kontext ist die T2med-Kontext-ID (leer, wenn nicht aus T2med).
     */
    /** Das eingesetzte Dokument, ohne einen Vorgang anzulegen (für den Druck vor der Unterschrift): titel, text, patient, geburtsdatum, praxis. */
    public static function entwurf(array $in, array $praxis = [], string $kontext = '', ?int $jetzt = null): array {
        self::$entwurf = null;
        self::vorgangAnlegen($in, '', $praxis, $kontext, $jetzt, true);
        return self::$entwurf ?? throw new \InvalidArgumentException('Das Dokument konnte nicht aufbereitet werden.');
    }
    private static ?array $entwurf = null;

    public static function vorgangAnlegen(array $in, string $benutzer, array $praxis = [], string $kontext = '', ?int $jetzt = null, bool $nurEntwurf = false): int {
        $jetzt ??= time();
        $vorlage = self::vorlage((int)($in['vorlage_id'] ?? 0));
        if (!$vorlage || !(int)$vorlage['aktiv']) throw new \InvalidArgumentException('Bitte eine aktive Vorlage wählen.');
        $patient = self::zeile($in['patient'] ?? '', 'Patientenname', 80);
        $leistung = self::zeile($in['leistung'] ?? '', 'Leistung', 120, false);
        $betrag = self::zeile($in['betrag'] ?? '', 'Betrag', 20, false);
        if ($betrag !== '' && !preg_match('/^\d{1,6}([.,]\d{1,2})?$/D', $betrag)) throw new \InvalidArgumentException('Der Betrag muss eine Zahl sein, z. B. 45,00.');
        if ($betrag !== '') $betrag = number_format((float)str_replace(',', '.', $betrag), 2, ',', '.');
        $kontext = self::zeile($kontext, 'Kontext', 100, false);
        $geburtsdatum = self::zeile($in['geburtsdatum'] ?? '', 'Geburtsdatum', 20, false);
        if ($geburtsdatum !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $geburtsdatum, $g)) $geburtsdatum = $g[3] . '.' . $g[2] . '.' . $g[1];
        $telefon = self::zeile($in['telefon'] ?? '', 'Telefonnummer', 40, false);
        if ($telefon !== '' && !preg_match('/^[0-9 +()\/.-]{3,40}$/D', $telefon)) throw new \InvalidArgumentException('Die Telefonnummer darf nur Ziffern, Leerzeichen und + ( ) / . - enthalten.');
        $email = self::zeile($in['email'] ?? '', 'E-Mail-Adresse', 254, false);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new \InvalidArgumentException('Die E-Mail-Adresse ist ungültig.');
        $adresse = self::zeile($in['adresse'] ?? '', 'Anschrift', 200, false);
        $vorname = self::zeile($in['vorname'] ?? '', 'Vorname', 80, false);
        $nachname = self::zeile($in['nachname'] ?? '', 'Nachname', 80, false);
        if ($vorname === '' && $nachname === '') {
            // Ohne getrennte Angaben: letztes Wort des Namens als Nachname.
            $teile = preg_split('/\s+/u', trim($patient)) ?: [];
            if (count($teile) > 1) { $nachname = (string)array_pop($teile); $vorname = implode(' ', $teile); } else $nachname = $patient;
        }
        $geschlecht = (string)($in['geschlecht'] ?? '');
        if (!in_array($geschlecht, ['', 'male', 'female', 'other', 'unknown'], true)) throw new \InvalidArgumentException('Ungültige Angabe zum Geschlecht.');
        $anrede = $geschlecht === 'male' ? 'Herr' : ($geschlecht === 'female' ? 'Frau' : '');
        $briefanrede = $anrede === '' ? 'Guten Tag ' . trim($vorname . ' ' . $nachname) : ($geschlecht === 'male' ? 'Sehr geehrter Herr ' : 'Sehr geehrte Frau ') . $nachname;
        // T2med übernehmen: nur mit Patienten-ID aus einem Start aus T2med und bei tatsächlich geänderten Angaben.
        $patientId = self::zeile($in['patient_id'] ?? '', 'Patienten-ID', 64, false);
        if ($patientId !== '' && !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $patientId)) throw new \InvalidArgumentException('Ungültige Patienten-ID.');
        $telAlt = self::zeile($in['telefon_alt'] ?? '', 'Telefon', 40, false);
        $mailAlt = self::zeile($in['email_alt'] ?? '', 'E-Mail', 254, false);
        $kontaktNeu = ['telefon' => $telefon !== '' && $telefon !== $telAlt ? $telefon : '', 'email' => $email !== '' && $email !== $mailAlt ? $email : ''];
        if ($kontext !== '') {
            // Der Patient gehört zum Kontext: Kennung, Name und Geburtsdatum kommen aus dem Aufruf von T2med, nie aus dem Formular.
            // Sonst ließe sich ein Dokument oder eine Telefonnummer in die Akte eines anderen Patienten schreiben.
            $kp = Speicher::kontextPatient($kontext, $jetzt);
            if ($kp === null) throw new \InvalidArgumentException('Die Verbindung zu T2med ist abgelaufen. Bitte den Patienten neu aus T2med aufrufen oder oben mit „Patient entfernen“ (Mülltonne) neu wählen.');
            $gebKontext = preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $kp['geburtsdatum'], $g) ? $g[3] . '.' . $g[2] . '.' . $g[1] : $kp['geburtsdatum'];
            if (self::namensform($patient) !== self::namensform($kp['name']) || ($geburtsdatum !== '' && $gebKontext !== '' && $geburtsdatum !== $gebKontext)) {
                throw new \InvalidArgumentException('Name oder Geburtsdatum passen nicht zum Patienten, der aus T2med aufgerufen wurde. Bitte den Patienten neu aus T2med aufrufen oder oben mit „Patient entfernen“ (Mülltonne) neu wählen.');
            }
            if ($geburtsdatum === '') $geburtsdatum = $gebKontext;
            $patientId = $kp['id'];
            if ($patientId !== '' && !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $patientId)) $patientId = '';
        }
        // Patientennummer aus dem Formular nur ohne T2med-Kontext (Patient aus dem Verzeichnis oder von Hand); mit Kontext gilt die Nummer des Aufrufs.
        $nummer = $kontext === '' ? ltrim(self::zeile($in['nummer'] ?? '', 'Patientennummer', 12, false), '0') : (string)$kp['nummer'];
        // PC, an dem der Vorgang angelegt wird: dorthin geht das Ergebnis, falls es per GDT zurück muss.
        $pc = (string)(sg_modul()->arbeitsplatz()['id'] ?? '');
        if ($nummer !== '' && !preg_match('/^[1-9][0-9]{0,11}$/D', $nummer)) throw new \InvalidArgumentException('Die Patientennummer besteht nur aus Ziffern.');
        $kontaktStatus = !empty($in['kontakt_uebernehmen']) && $patientId !== '' && $kontext !== '' && ($kontaktNeu['telefon'] !== '' || $kontaktNeu['email'] !== '') ? 'offen' : '';
        // Leistungsliste aus der Kasse: Summe und Texte kommen aus der Liste, nicht aus dem Formular.
        $liste = self::leistungenPruefen($in['leistungen_json'] ?? '');
        $labor = self::laborPruefen($in['labor_json'] ?? '');
        if ($labor !== null && (!self::fuerLabor($vorlage) || ($liste && preg_match('/\{\{\s*leistungen\s*\}\}/u', (string)$vorlage['text']) !== 1))) {
            throw new \InvalidArgumentException('Zusätzliche Laborwerte brauchen eine Vorlage mit den Platzhaltern {{leistungen}} und {{laborwerte}}, zum Beispiel „Zusätzliche Laborwerte (Muster)“.');
        }
        if ($labor !== null && !$liste && !$labor['werte']) throw new \InvalidArgumentException('Es sind keine Laborwerte gewählt.');
        $quelle = $liste || $labor !== null || ($in['quelle'] ?? '') === 'kasse' ? 'kasse' : '';
        $quelleRef = $quelle === '' ? '' : self::zeile($in['quelle_ref'] ?? '', 'Verweis', 64, false);
        if ($quelleRef !== '' && !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $quelleRef)) throw new \InvalidArgumentException('Ungültiger Verweis auf den Kassenvorgang.');
        $leistungenText = $leistung;
        if ($liste) {
            $zeilen = array_map(static fn(array $z): string => '– ' . ($z['code'] !== '' ? 'GOÄ ' . $z['code'] . ': ' : '') . $z['label'] . ' – ' . self::euro($z['cent']) . ' €', $liste);
            $leistungenText = implode("\n", $zeilen);
            $leistung = mb_substr(implode(', ', array_map(static fn(array $z): string => $z['label'], $liste)), 0, 120);
            $betrag = self::euro(array_sum(array_column($liste, 'cent')));
        } elseif ($labor !== null) {
            [$leistung, $leistungenText, $betrag] = [Vertrag::LABOR, '– keine', self::euro(0)];
        } elseif ($leistung === '' && $betrag === '') {
            // Nicht aus der Kasse: Leistung und Betrag, die an der Vorlage gewählt sind
            ['leistung' => $leistung, 'leistungen' => $leistungenText, 'betrag' => $betrag] = Vertrag::werte($vorlage);
        }
        // Laborwerte: Das Dokument gilt für genau dieses Angebot der Kasse, nie für eine Leistung aus ihrem Katalog.
        $deckt = $labor !== null ? [['id' => $labor['id'], 'code' => Vertrag::LABOR_CODE, 'label' => Vertrag::LABOR]] : ($liste ? self::deckt($vorlage, $liste) : []);
        // Pad: bei genau einem aktiven Pad automatisch, sonst muss eines gewählt werden; ohne Pads bleibt es offen (0).
        $aktivePads = self::pads(true);
        $padId = 0;
        if (count($aktivePads) === 1) $padId = (int)$aktivePads[0]['id'];
        elseif ($aktivePads && !$nurEntwurf) {
            $padId = (int)($in['pad_id'] ?? 0);
            if (!in_array($padId, array_map(fn($p) => (int)$p['id'], $aktivePads), true)) throw new \InvalidArgumentException('Bitte das Pad wählen, an dem unterschrieben wird.');
        }
        $werte = [
            'patient' => $patient, 'datum' => date('d.m.Y', $jetzt), 'praxis' => (string)($praxis['name'] ?? ''), 'leistung' => $leistung, 'leistungen' => $leistungenText, 'betrag' => $betrag,
            'geburtsdatum' => $geburtsdatum, 'telefon' => $telefon, 'email' => $email, 'adresse' => $adresse,
            'vorname' => $vorname, 'nachname' => $nachname, 'anrede' => $anrede, 'briefanrede' => $briefanrede, 'gilt_bis' => $giltBis = Vertrag::bis($jetzt, Vertrag::gilt($vorlage)),
        ];
        $werte['laborwerte'] = $labor === null ? '' : (implode("\n", array_map(static fn(array $w): string => '– ' . $w['name'] . ($w['preis'] === null ? ': Preis nennt das Labor' : ($w['preis'] === 0 ? ': schon enthalten' : ': etwa ' . self::euro($w['preis']) . ' €')), $labor['werte'])) ?: '– keine');
        $auskunft = is_array($in['auskunft'] ?? null) ? $in['auskunft'] : [];       // nur aus Auskunftsauftrag
        foreach (['auskunftsperson', 'verhaeltnis', 'umfang', 'gueltig'] as $f) $werte[$f] = self::zeile($auskunft[$f] ?? '', 'Auskunft', 120, false);
        // Bausteine mit eingesetzten Platzhaltern fest am Vorgang (der Patient unterschreibt genau diese Fassung).
        $bloecke = self::bloeckeVon($vorlage);
        // Berechnet das Labor nichts, fällt der ganze Absatz dazu weg; steht darin noch etwas anderes aus dem Vorgang, bleibt er mit „– keine“.
        if ($labor !== null && !$labor['werte']) foreach ($bloecke as &$b) if ($b['typ'] === 'text') $b['text'] = implode("\n\n", array_filter(preg_split('/\n[ \t]*\n/', (string)$b['text']) ?: [], static function (string $a): bool { preg_match_all('/\{\{\s*([^{}]*?)\s*\}\}/u', $a, $m); return $m[1] !== ['laborwerte']; }));
        unset($b);
        $bloecke = Bausteine::einsetzen($bloecke, $werte);
        $text = Bausteine::alsText($bloecke);
        if ($nurEntwurf) {
            self::$entwurf = ['titel' => (string)$vorlage['titel'], 'text' => $text, 'patient' => $patient, 'geburtsdatum' => $geburtsdatum,
                'praxis' => array_map('strval', array_intersect_key($praxis, array_flip(['name', 'street', 'city', 'contact']))), 'zweite' => (string)$vorlage['zweite']];
            return 0;
        }
        self::aufraeumen($jetzt);
        // Ältere Einwilligung nur mit T2med-ID (Vorgang längst gelöscht): Der Aufruf aus T2med kennt ID, Nummer und Namen – für die Patientenkarte nachtragen.
        if ($kontext !== '' && $patientId !== '') self::pdo()->prepare("UPDATE einwilligungen SET nummer_hash = ?, person_hash = ? WHERE schluessel = ? AND nummer_hash = '' AND person_hash = ''")
            ->execute([...Karte::werte($nummer, $vorname, $nachname, $geburtsdatum), 'p:' . $patientId]);
        self::pdo()->prepare('INSERT INTO vorgaenge (vorlage_id, art, titel, text, patient, kontext, kontext_bis, status, druck_vorher, druck_nachher, erstellt, erstellt_von, pad_id, quelle, quelle_ref, leistungen, patient_id, kontakt_alt, kontakt_neu, kontakt_status, geburtsdatum, praxis, bloecke, vorlage_version, kuerzel, zweite, sprache, ablauf, patient_schluessel, nummer, vorname, nachname, platz, deckt, vertrag)
            VALUES (?, ?, ?, ?, ?, ?, ?, "wartet", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([(int)$vorlage['id'], $vorlage['art'], $vorlage['titel'], $text, $patient, $kontext, $kontext === '' ? 0 : $jetzt + 4 * 3600,
                0, !empty($in['druck_nachher']) ? 1 : 0, $jetzt, self::zeile($benutzer, 'Benutzer', 80, false), $padId, $quelle, $quelleRef, $liste ? json_encode($liste, JSON_UNESCAPED_UNICODE) : '',
                $kontaktStatus !== '' ? $patientId : '', $kontaktStatus !== '' ? json_encode(['telefon' => $telAlt, 'email' => $mailAlt], JSON_UNESCAPED_UNICODE) : '', $kontaktStatus !== '' ? json_encode($kontaktNeu, JSON_UNESCAPED_UNICODE) : '', $kontaktStatus,
                $geburtsdatum, json_encode(array_map('strval', array_intersect_key($praxis, array_flip(['name', 'street', 'city', 'contact']))), JSON_UNESCAPED_UNICODE),
                json_encode($bloecke, JSON_UNESCAPED_UNICODE), (int)($vorlage['version'] ?? 1), (string)($vorlage['kuerzel'] ?? ''),
                (string)$vorlage['zweite'], (string)$vorlage['sprache'], (int)$vorlage['ablauf'], self::patientSchluessel($patientId, $patient, $geburtsdatum), $nummer, $vorname, $nachname, preg_match('/^[0-9a-f]{16}$/D', $pc) ? $pc : '',
                $deckt || $liste ? json_encode($deckt, JSON_UNESCAPED_UNICODE) : '', $labor !== null ? Vertrag::labor($labor['id'], $betrag, $text) : Vertrag::festhalten($vorlage, $liste, $deckt, $text, $giltBis)]);
        return (int)self::pdo()->lastInsertId();
    }

    /** Name zum Vergleichen: klein geschrieben, Leerraum zusammengezogen. */
    private static function namensform(string $name): string {
        return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $name)));
    }

    /**
     * Geänderte Kontaktdaten eines unterschriebenen Vorgangs in T2med übernehmen (nur Telefon und E-Mail): von selbst nach der Ablage (Ablage::lauf),
     * sonst bzw. nach einem Fehler über den Knopf in der Vorgangsliste.
     * $token = Zugang der laufenden Ablage (Aufruf aus T2med oder Device Flow); ohne Angabe der des Aufrufs.
     * Steht in T2med etwas anderes und muss erst jemand entscheiden (PraxisherzKontaktFrage), bekommt der Vorgang den Stand „frage“; $wahl = Antwort (ersetzen | zusatz | nicht)
     * zu genau den Werten, die dort als bisherige angezeigt sind.
     * @return string Meldung für die Anzeige
     */
    public static function kontaktUebernehmen(int $id, Fhir $fhir, ?int $jetzt = null, ?string $token = null, bool $vonSelbst = false, string $wahl = ''): string {
        $jetzt ??= time();
        $v = self::vorgang($id);
        if (!$v || !in_array($v['kontakt_status'], ['offen', 'fehler', 'frage'], true)) throw new \InvalidArgumentException('Zu diesem Vorgang ist keine Übernahme in T2med vorgesehen.');
        if (!in_array($v['status'], ['unterschrieben', 'uebertragen'], true)) throw new \InvalidArgumentException('Die Übernahme ist erst nach der Unterschrift möglich.');
        if ($wahl !== '' && ($v['kontakt_status'] !== 'frage' || !isset(\PraxisherzKontaktFrage::ANTWORTEN[$wahl]))) throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        if ($wahl === 'nicht') {
            $werte = json_decode((string)$v['kontakt_neu'], true) ?: [];
            \PraxisherzT2medKontakt::melden(Ablage::patientFuerT2med($v), ['nein' => ['handy' => (string)($werte['telefon'] ?? ''), 'email' => (string)($werte['email'] ?? '')]], 'Modul Signatur');
            self::pdo()->prepare("UPDATE vorgaenge SET kontakt_status='', kontakt_meldung='', kontakt_frage='' WHERE id=?")->execute([$id]);
            return 'In T2med bleibt es, wie es ist.';
        }
        if ($token === null && self::kontextGueltig($v, $jetzt)) $token = Speicher::tokenHolen((string)$v['kontext'], $jetzt);
        if ($token === null) throw new \InvalidArgumentException('Die T2med-Verbindung ist abgelaufen. Bitte den Patienten neu aus T2med aufrufen und einen neuen Vorgang anlegen.');
        $neu = json_decode((string)$v['kontakt_neu'], true) ?: [];
        // Von selbst (mit der Ablage) nie gegen ein „Nein“ an der Patientenkarte; der Knopf in der Vorgangsliste trägt weiter alles ein.
        $nein = [];
        if ($vonSelbst && class_exists('PraxisherzT2medKontakt')) foreach (['telefon' => 'handy', 'email' => 'email'] as $art => $feld)
            if (\PraxisherzT2medKontakt::nein(Ablage::patientFuerT2med($v), $feld, (string)($neu[$art] ?? ''))) { $nein[] = $art === 'telefon' ? 'Telefon' : 'E-Mail'; unset($neu[$art]); }
        $nicht = $nein ? implode(' und ', $nein) . ' nicht in T2med übernommen: an der Patientenkarte steht „Nein“.' : '';
        if ($nein && !array_filter($neu)) {
            self::pdo()->prepare("UPDATE vorgaenge SET kontakt_status='fehler', kontakt_meldung=? WHERE id=?")->execute([$nicht, $id]);
            return $nicht;
        }
        try {
            $r = $fhir->kontaktSchreiben((string)$v['patient_id'], $token, (string)($neu['telefon'] ?? ''), (string)($neu['email'] ?? ''), $wahl === 'zusatz' ? ['telefon', 'email'] : [],
                $wahl !== '' ? json_decode((string)$v['kontakt_frage'], true) ?: [] : []);
            $teile = array_filter([$r['telefon'] ? 'Telefon' : '', $r['email'] ? 'E-Mail' : '']);
            $meldung = $teile ? implode(' und ', $teile) . ' in T2med übernommen.' : 'T2med hatte die Angaben schon.';
            if ($nicht !== '') $meldung .= ' ' . $nicht;
            self::pdo()->prepare("UPDATE vorgaenge SET kontakt_status='geschrieben', kontakt_frage='', kontakt_meldung=? WHERE id=?")->execute([$meldung, $id]);
            if (class_exists('PraxisherzT2medKontakt')) \PraxisherzT2medKontakt::melden(Ablage::patientFuerT2med($v), ['steht' => ['handy' => array_filter([(string)($neu['telefon'] ?? '')]), 'email' => array_filter([(string)($neu['email'] ?? '')])]], 'Modul Signatur');
            return $meldung;
        } catch (\PraxisherzKontaktFrage $e) {
            // Nach der Ablage fragt die Patientenkarte, was sie fragen kann; sonst und nach einem Klick hier am Vorgang
            if ($vonSelbst) self::kontaktOffen($id, $e->getMessage());
            if (self::vorgang($id)['kontakt_status'] !== 'karte') self::pdo()->prepare("UPDATE vorgaenge SET kontakt_status='frage', kontakt_frage=?, kontakt_meldung=? WHERE id=?")
                ->execute([json_encode($e->alt(), JSON_UNESCAPED_UNICODE), mb_substr($e->getMessage(), 0, 600), $id]);
            return $e->getMessage();
        } catch (\RuntimeException $e) {
            self::kontaktOffen($id, $e->getMessage());
            throw new \InvalidArgumentException($e->getMessage());
        }
    }

    /**
     * Die Übernahme nach T2med ging nicht: Handynummer und E-Mail-Adresse, die so auch im Verzeichnis stehen, fragt die Patientenkarte der Basis ab (Stand „karte“);
     * der Rest (Festnetz, nicht eindeutiger Patient) bleibt mit dem Grund am Vorgang.
     */
    public static function kontaktOffen(int $id, string $grund): void {
        $v = self::vorgang($id);
        $neu = $v ? array_filter(array_intersect_key(json_decode((string)$v['kontakt_neu'], true) ?: [], ['telefon' => 1, 'email' => 1])) : [];
        $dort = $neu && class_exists('PraxisherzT2medKontakt') ? \PraxisherzT2medKontakt::anKarte(Ablage::patientFuerT2med($v), ['handy' => (string)($neu['telefon'] ?? ''), 'email' => (string)($neu['email'] ?? '')], 'Modul Signatur') : [];
        self::pdo()->prepare('UPDATE vorgaenge SET kontakt_status = ?, kontakt_meldung = ? WHERE id = ?')->execute([$neu && count($dort) === count($neu) ? 'karte' : 'fehler', mb_substr($grund, 0, 300), $id]);
    }

    /** Alle Pads, nach Name sortiert; $nurAktive: nur die, die für neue Vorgänge wählbar sind. */
    public static function pads(bool $nurAktive = false): array {
        return self::pdo()->query('SELECT * FROM pads' . ($nurAktive ? ' WHERE aktiv=1' : '') . ' ORDER BY name COLLATE NOCASE, id')->fetchAll();
    }

    public static function pad(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM pads WHERE id=?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Pad anlegen (id 0) oder ändern. Adresse: IPv4-Adresse oder Rechnername; Port 1 bis 65535 (Vorgabe 1002). */
    public static function padSpeichern(array $in): int {
        $name = self::zeile($in['name'] ?? '', 'Name', 40);
        $platz = self::zeile($in['arbeitsplatz'] ?? '', 'Arbeitsplatz', 60, false);
        $adresse = self::zeile($in['adresse'] ?? '', 'Adresse', 100);
        $ok = filter_var($adresse, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false || preg_match('/^(?=.{1,100}$)[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?)*$/D', $adresse);
        if (!$ok) throw new \InvalidArgumentException('Die Adresse muss eine IP-Adresse (z. B. 192.0.2.10) oder ein Rechnername sein.');
        $portText = trim((string)($in['port'] ?? ''));
        $port = $portText === '' ? 1002 : (ctype_digit($portText) ? (int)$portText : 0);
        if ($port < 1 || $port > 65535) throw new \InvalidArgumentException('Der Port muss eine Zahl zwischen 1 und 65535 sein (Vorgabe 1002).');
        $aktiv = !empty($in['aktiv']) ? 1 : 0;
        $id = (int)($in['id'] ?? 0);
        if ($id > 0) {
            if (!self::pad($id)) throw new \InvalidArgumentException('Pad nicht gefunden.');
            self::pdo()->prepare('UPDATE pads SET name=?, arbeitsplatz=?, adresse=?, port=?, aktiv=? WHERE id=?')->execute([$name, $platz, $adresse, $port, $aktiv, $id]);
            return $id;
        }
        self::pdo()->prepare('INSERT INTO pads (name, arbeitsplatz, adresse, port, aktiv) VALUES (?, ?, ?, ?, ?)')->execute([$name, $platz, $adresse, $port, $aktiv]);
        return (int)self::pdo()->lastInsertId();
    }

    /** Löscht ein Pad; Vorgänge, die darauf warten, verlieren die Zuordnung und bekommen beim nächsten Schicken ein anderes (padWahl). */
    public static function padLoeschen(int $id): void {
        if (!self::pad($id)) throw new \InvalidArgumentException('Pad nicht gefunden.');
        self::pdo()->prepare('DELETE FROM pads WHERE id=?')->execute([$id]);
        self::pdo()->prepare('UPDATE vorgaenge SET pad_id=0 WHERE pad_id=? AND status="wartet"')->execute([$id]);
    }

    public static function vorgang(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM vorgaenge WHERE id=?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Wortlaut für Hinweis und Startseite, ohne Namen. */
    public static function fehltText(int $n): string {
        return $n === 1 ? '1 unterschriebenes Dokument ist noch nicht in der Akte' : $n . ' unterschriebene Dokumente sind noch nicht in der Akte';
    }

    /** Was ansteht, für Seitenleiste und Startseite der Basis: Vorgänge, die auf die Unterschrift warten, solche mit Fehler und unterschriebene, die nicht in der Akte angekommen sind. Nur Zahlen. @return list<array> */
    public static function hinweise(string $base): array {
        $n = ['wartet' => 0, 'am_pad' => 0, 'fehler' => 0];
        foreach (self::pdo()->query('SELECT status, COUNT(*) AS n FROM vorgaenge WHERE status IN ("wartet","am_pad","fehler") AND art <> \'daten\' GROUP BY status')->fetchAll() as $z) $n[$z['status']] = (int)$z['n'];
        $out = [];
        $offen = $n['wartet'] + $n['am_pad'];
        if ($offen > 0) $out[] = ['titel' => $offen === 1 ? '1 Unterschrift offen' : $offen . ' Unterschriften offen', 'text' => $n['am_pad'] > 0 ? 'Gerade am Pad: ' . $n['am_pad'] : 'Warten auf das Pad',
            'marke' => 'wartet', 'stufe' => 'warn', 'zahl' => $offen, 'link' => $base . '/'];
        if ($n['fehler'] > 0) $out[] = ['titel' => $n['fehler'] === 1 ? '1 Vorgang mit Fehler' : $n['fehler'] . ' Vorgänge mit Fehler', 'text' => 'Am Pad abgebrochen oder nicht angezeigt', 'marke' => 'Fehler', 'stufe' => 'err',
            'zahl' => $n['fehler'], 'link' => $base . '/vorgaenge'];
        $fehlt = count(Ablage::fehlt());
        if ($fehlt > 0) $out[] = ['titel' => self::fehltText($fehlt), 'text' => 'Grund ansehen und erneut ablegen', 'marke' => 'nicht in der Akte', 'stufe' => 'err', 'zahl' => $fehlt, 'link' => $base . '/vorgaenge?stand=akte'];
        return $out;
    }

    /** Vorgänge, neueste zuerst. $offen: nur die, die noch bearbeitet werden müssen (wartet, unterschrieben, Fehler). */
    public static function vorgaenge(bool $offen = false, int $max = 200): array {
        $sql = 'SELECT * FROM vorgaenge' . ($offen ? ' WHERE status IN ("wartet","am_pad","unterschrieben","fehler")' : '') . ' ORDER BY erstellt DESC, id DESC LIMIT ' . max(1, min(1000, $max));
        return self::pdo()->query($sql)->fetchAll();
    }

    // ---- Seite „Vorgänge“: Zeitraum und Filter wie in der Kasse ----

    public const ZEITEN = ['tag' => 'Tag', 'woche' => 'Woche', 'monat' => 'Monat', 'jahr' => 'Jahr', 'alle' => 'Alle'];
    /** Filterblasen der Seite „Vorgänge“: Stand und Ablage; der erste Wert ist die Vorgabe. */
    public const STAENDE = ['' => 'Alle Status', 'offen' => 'Offen', 'fehler' => 'Fehler am Pad', 'unterschrieben' => 'Unterschrieben', 'akte' => 'Nicht in der Akte', 'uebertragen' => 'In der Akte', 'abgebrochen' => 'Abgebrochen'];
    public const ARCHIV = ['' => 'Aktuell', '1' => 'Archiv', 'alle' => 'Beides'];
    public const LISTE_MAX = 1000;
    private const MONATE = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    /** Zeitraum und Filter aus der Adresse, geprüft; Unbekanntes fällt auf die Vorgabe zurück. @return array{zeit:string,tag:string,stand:string,art:string,archiv:string} */
    public static function listenFilter(array $in, ?int $jetzt = null): array {
        $w = static fn(string $n, array $erlaubt, string $vorgabe): string => is_string($in[$n] ?? null) && isset($erlaubt[$in[$n]]) ? $in[$n] : $vorgabe;
        $tag = is_string($in['tag'] ?? null) ? $in['tag'] : '';
        $ok = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $tag, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && (int)$m[1] >= 2000 && (int)$m[1] <= 2100;
        return ['zeit' => $w('zeit', self::ZEITEN, 'alle'), 'tag' => $ok ? $tag : date('Y-m-d', $jetzt ?? time()), 'stand' => $w('stand', self::STAENDE + ['bestaetigt' => ''], ''), 'art' => $w('art', self::ARTEN, ''), 'archiv' => $w('archiv', self::ARCHIV, '')];
    }

    /** Zeitraum um einen Tag; null = alle. @return array{von:int,bis:int,titel:string,zurueck:string,weiter:string}|null */
    public static function zeitraum(string $zeit, string $tag): ?array {
        $d = new \DateTimeImmutable($tag . ' 00:00:00');
        [$von, $schritt] = match ($zeit) {
            'tag' => [$d, '1 day'], 'woche' => [$d->modify('monday this week'), '7 days'], 'monat' => [$d->modify('first day of this month'), '1 month'],
            'jahr' => [$d->setDate((int)$d->format('Y'), 1, 1), '1 year'], default => [null, ''],
        };
        if ($von === null) return null;
        $bis = $von->modify('+' . $schritt);
        $titel = match ($zeit) {
            'tag' => $von->format('d.m.Y'), 'monat' => self::MONATE[(int)$von->format('n')] . ' ' . $von->format('Y'), 'jahr' => $von->format('Y'),
            default => 'Woche ' . $von->format('W/o') . ' (' . $von->format('d.m.') . ' – ' . $bis->modify('-1 day')->format('d.m.Y') . ')',
        };
        return ['von' => $von->getTimestamp(), 'bis' => $bis->getTimestamp(), 'titel' => $titel, 'zurueck' => $von->modify('-' . $schritt)->format('Y-m-d'), 'weiter' => $bis->format('Y-m-d')];
    }

    /** Vorgänge der Seite „Vorgänge“, neueste zuerst (höchstens LISTE_MAX); unter „Alle“ stehen nicht abgelegte immer mit dabei, auch wenn sie älter sind. */
    public static function vorgaengeListe(array $filter): array {
        $z = self::zeitraum($filter['zeit'], $filter['tag']);
        $st = self::pdo()->prepare('SELECT * FROM vorgaenge' . ($z ? ' WHERE erstellt >= CAST(? AS INTEGER) AND erstellt < CAST(? AS INTEGER)' : '') . ' ORDER BY erstellt DESC, id DESC LIMIT ' . self::LISTE_MAX);
        $st->execute($z ? [$z['von'], $z['bis']] : []);
        $liste = $st->fetchAll();
        if (!$z && count($liste) === self::LISTE_MAX) foreach (array_diff(array_reverse(Ablage::fehlt()), array_map('intval', array_column($liste, 'id'))) as $id) $liste[] = self::vorgang($id);
        return $liste;
    }

    /**
     * Pads, an die dieser Vorgang gehen kann: das zugeordnete, wenn es noch aktiv ist; sonst das des Arbeitsplatzes $platz oder das einzige aktive,
     * sonst alle aktiven zur Auswahl. „Daten prüfen“ bleibt bei seinem Gerät (die Patientenkarte nennt es). @return list<array>
     */
    public static function padWahl(array $v, string $platz = ''): array {
        $aktive = self::pads(true);
        foreach ($aktive as $p) if ((int)$p['id'] === (int)($v['pad_id'] ?? 0)) return [$p];
        if ($v['art'] === Daten::ART) return [];
        $platz = mb_strtolower(trim($platz));
        $hier = array_values(array_filter($aktive, static fn(array $p): bool => $platz !== '' && mb_strtolower(trim((string)$p['arbeitsplatz'])) === $platz));
        return count($hier) === 1 ? $hier : $aktive;
    }

    /** Zeigt den Vorgang am Pad: Status „am_pad“, der Pad-Dienst holt ihn ab. Nur aus „wartet“ oder „fehler“. Ohne gültige Zuordnung gilt padWahl() bzw. $wahl; das Pad wird gemerkt. */
    public static function amPadZeigen(int $id, int $wahl = 0, string $platz = ''): void {
        $v = self::vorgang($id);
        if (!$v) throw new \InvalidArgumentException('Vorgang nicht gefunden.');
        if (!in_array($v['status'], ['wartet', 'fehler'], true)) throw new \InvalidArgumentException('Dieser Vorgang kann gerade nicht am Pad gezeigt werden.');
        $pads = self::padWahl($v, $platz);
        if (!$pads) throw new \InvalidArgumentException($v['art'] === Daten::ART ? 'Das Pad dafür gibt es nicht mehr. Bitte „Daten prüfen“ an der Patientenkarte neu starten.' : 'Kein Pad eingerichtet (Einstellungen → Unterschriftenpads).');
        if (count($pads) > 1) $pads = array_values(array_filter($pads, static fn(array $p): bool => (int)$p['id'] === $wahl));
        if (!$pads) throw new \InvalidArgumentException('Bitte das Pad wählen, an dem unterschrieben wird.');
        $pad = $pads[0];
        $busy = self::pdo()->prepare('SELECT COUNT(*) FROM vorgaenge WHERE status="am_pad" AND pad_id=? AND id<>?');
        $busy->execute([(int)$pad['id'], $id]);
        if ((int)$busy->fetchColumn() > 0) throw new \InvalidArgumentException('An diesem Pad wird gerade ein anderer Vorgang unterschrieben.');
        self::pdo()->prepare('UPDATE vorgaenge SET status="am_pad", meldung="", pad_id=? WHERE id=? AND status IN ("wartet","fehler")')->execute([(int)$pad['id'], $id]);
    }

    /**
     * Neuer Vorgang gleich ans Pad (ein Klick weniger): mit zugeordnetem, aktivem und freiem Pad sofort „am Pad“, sonst wartet er.
     * @return string Meldung für die Seite
     */
    public static function gleichAnsPad(int $id): string {
        $v = self::vorgang($id);
        if (!$v || (int)$v['pad_id'] <= 0) return 'Vorgang angelegt. Er wartet auf die Unterschrift (kein Pad eingerichtet).';
        try {
            self::amPadZeigen($id);
            return 'Vorgang angelegt und an das Pad geschickt.';
        } catch (\InvalidArgumentException $e) {
            return 'Vorgang angelegt. ' . $e->getMessage() . ' Er wartet; später in der Liste auf „Ans Pad schicken“ klicken.';
        }
    }

    /** Nimmt einen Vorgang vom Pad zurück (der Pad-Dienst räumt das Display). */
    public static function vomPadNehmen(int $id): void {
        $v = self::vorgang($id);
        if (!$v || $v['status'] !== 'am_pad') throw new \InvalidArgumentException('Dieser Vorgang ist nicht am Pad.');
        self::pdo()->prepare('UPDATE vorgaenge SET status="wartet", meldung="Vom Pad genommen." WHERE id=? AND status="am_pad"')->execute([$id]);
    }

    /** Der Vorgang für die Startseite: der gerade am Pad (neuester), sonst der zuletzt angelegte offene. */
    public static function aktuellerVorgang(): ?array {
        $r = self::pdo()->query('SELECT * FROM vorgaenge WHERE status="am_pad" ORDER BY id DESC LIMIT 1')->fetch();
        if ($r) return $r;
        return self::pdo()->query('SELECT * FROM vorgaenge WHERE status IN ("wartet","fehler","unterschrieben") ORDER BY erstellt DESC, id DESC LIMIT 1')->fetch() ?: null;
    }

    /** Vorgang archivieren (aus der linken Spalte der Startseite nehmen) oder zurückholen. Am Pad nicht. */
    public static function archivieren(int $id, bool $archiv = true): void {
        $v = self::vorgang($id);
        if (!$v) throw new \InvalidArgumentException('Vorgang nicht gefunden.');
        if ($archiv && $v['status'] === 'am_pad') throw new \InvalidArgumentException('Der Vorgang liegt gerade am Pad. Bitte zuerst abbrechen.');
        self::pdo()->prepare('UPDATE vorgaenge SET archiviert=? WHERE id=?')->execute([$archiv ? 1 : 0, $id]);
    }

    /** Löscht einen abgebrochenen Vorgang endgültig (Patientendaten sollen nicht länger als nötig liegen). */
    public static function vorgangLoeschen(int $id): void {
        $v = self::vorgang($id);
        if (!$v) throw new \InvalidArgumentException('Vorgang nicht gefunden.');
        if ($v['status'] === 'am_pad') throw new \InvalidArgumentException('Der Vorgang liegt gerade am Pad. Bitte zuerst abbrechen.');
        self::pdo()->prepare("DELETE FROM vorgaenge WHERE id=? AND status<>'am_pad'")->execute([$id]);
        if ($v['status'] === 'unterschrieben') Vertrag::melden($v, true);      // nirgends abgelegt: Mit dem Dokument ist auch der Nachweis weg, an der Kasse zählt er nicht mehr
        self::dateienLoeschen($id);
    }

    /** Ordner mit Unterschrift (PNG), Stiftdaten (SDB, oder verschlüsselt als .nachweis) und PDF je Vorgang; schreibt der Pad-Dienst. */
    public static function unterschriftenOrdner(): string { return Speicher::$data . '/unterschriften'; }

    /** Pfad des PDFs eines Vorgangs oder null, wenn es (noch) keines gibt. */
    public static function pdfPfad(int $id): ?string {
        $p = self::unterschriftenOrdner() . '/' . $id . '.pdf';
        return $id > 0 && is_file($p) && !is_link($p) ? $p : null;
    }

    private static function dateienLoeschen(int $id): void {
        foreach (['png', 'sdb', 'nachweis', 'pdf', '-2.png', '-2.sdb'] as $endung) {
            $p = self::unterschriftenOrdner() . '/' . $id . ($endung[0] === '-' ? '' : '.') . $endung;
            if (is_file($p) || is_link($p)) @unlink($p);
        }
    }

    public static function abbrechen(int $id): void {
        $v = self::vorgang($id);
        if (!$v) throw new \InvalidArgumentException('Vorgang nicht gefunden.');
        if (in_array($v['status'], ['uebertragen', 'abgebrochen'], true)) throw new \InvalidArgumentException('Dieser Vorgang ist schon abgeschlossen.');
        self::pdo()->prepare('UPDATE vorgaenge SET status="abgebrochen" WHERE id=?')->execute([$id]);
        Vertrag::melden($v, true);      // war schon unterschrieben: gilt an der Kasse nicht mehr
    }

    /** Nimmt einen abgebrochenen Vorgang wieder auf: zurück auf „Unterschrieben“, wenn schon unterschrieben war, sonst „Wartet“. */
    public static function wiederaufnehmen(int $id): void {
        $v = self::vorgang($id);
        if (!$v) throw new \InvalidArgumentException('Vorgang nicht gefunden.');
        if ($v['status'] !== 'abgebrochen') throw new \InvalidArgumentException('Nur abgebrochene Vorgänge lassen sich wieder aufnehmen.');
        $neu = (int)$v['unterschrieben'] > 0 ? 'unterschrieben' : 'wartet';
        self::pdo()->prepare('UPDATE vorgaenge SET status=?, meldung="Wieder aufgenommen." WHERE id=? AND status="abgebrochen"')->execute([$neu, $id]);
        if ($neu === 'unterschrieben') Vertrag::melden($v);
    }

    /**
     * Entfernt abgeschlossene Vorgänge und abgelaufene Einwilligungen nach ihren Löschfristen (fristen.json, eingestellt unter Einrichtung → Übersichten; null = nichts löschen).
     * Die Stiftdaten (biometrisch) gehen spätestens nach STIFT_TAGE, auch wenn der Vorgang länger bleibt; verschlüsselt (.nachweis, im PDF) bleiben sie mit ihm.
     */
    public static function aufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        $f = sg_modul()->fristen();
        $alt = static function (int $grenze): array {
            $s = self::pdo()->prepare('SELECT id FROM vorgaenge WHERE status IN ("uebertragen","abgebrochen") AND erstellt < CAST(? AS INTEGER)');
            $s->execute([$grenze]);
            return array_map('intval', $s->fetchAll(\PDO::FETCH_COLUMN));
        };
        $n = 0;
        if (($grenze = $f->grenze('vorgaenge', null, $jetzt)) !== null) foreach ($alt($grenze) as $id) {
            $weg = self::pdo()->prepare('DELETE FROM vorgaenge WHERE id = ? AND status IN ("uebertragen","abgebrochen") AND erstellt < CAST(? AS INTEGER)');
            $weg->execute([$id, $grenze]);
            if ($weg->rowCount() === 0) continue;       // eben wieder aufgenommen
            self::dateienLoeschen($id);
            $n++;
        }
        $stift = glob(self::unterschriftenOrdner() . '/*.sdb') ?: [];
        if ($stift) {
            $ids = array_flip($alt($jetzt - self::STIFT_TAGE * 86400));
            foreach ($stift as $datei) if (isset($ids[(int)basename($datei)])) @unlink($datei);
        }
        if (($grenze = $f->grenze('einwilligungen', null, $jetzt)) !== null) {
            $da = self::pdo()->prepare('SELECT 1 FROM einwilligungen WHERE bis < CAST(? AS INTEGER) LIMIT 1');       // erst lesen: Schreiben sperrt die Datenbank
            $da->execute([$grenze]);
            if ($da->fetchColumn()) { $da->closeCursor(); self::pdo()->prepare('DELETE FROM einwilligungen WHERE bis < CAST(? AS INTEGER)')->execute([$grenze]); }
        }
        return $n;
    }

    /** Ob der T2med-Kontext eines Vorgangs noch gültig ist (T2med hält ihn höchstens 4 Stunden). */
    public static function kontextGueltig(array $vorgang, ?int $jetzt = null): bool {
        return $vorgang['kontext'] !== '' && (int)$vorgang['kontext_bis'] > ($jetzt ?? time());
    }

    // ---- Einrichtungs-Überblick ----

    public static function ueberblick(): array {
        $musterOffen = (int)self::pdo()->query('SELECT COUNT(*) FROM vorlagen WHERE muster=1 AND aktiv=1')->fetchColumn();
        $pad = Pad::status()['installiert'];
        return [
            ['title' => 'Benötigte Hardware: Unterschriftenpad', 'optional' => true, 'state' => self::pads(true) ? 'done' : 'open',
                'hint' => self::pads(true) ? count(self::pads(true)) . ' Pad(s) eingerichtet.' : 'Empfohlen wird derzeit nur das signotec Delta, Version mit Ethernet oder PoE-Ethernet.', 'link' => '/signatur/einstellungen#pads'],
            ['title' => 'Pad-Software von signotec hochladen', 'optional' => true, 'state' => $pad ? 'done' : 'open',
             'hint' => $pad ? 'Die Bibliotheken von signotec sind hinterlegt.' : 'Die Software für das Unterschriftenpad liegt nicht bei und muss einmal von einem Admin hochgeladen werden.',
             'link' => '/signatur/einstellungen#pad'],
            ['title' => 'Vertragstexte der Praxis anpassen', 'optional' => true, 'state' => $musterOffen > 0 ? 'open' : 'done',
             'hint' => $musterOffen > 0 ? 'Die mitgelieferten Mustertexte sind nur Beispiele. Bitte prüfen und für Ihre Praxis ändern oder abschalten.' : 'Alle aktiven Vorlagen wurden von der Praxis bearbeitet.',
             'link' => '/signatur/editor'],
            ['title' => 'Stiftdaten verschlüsselt im PDF', 'optional' => true, 'state' => self::stiftImPdf() && self::stiftKennung() === '' ? 'open' : 'done',
             'hint' => !self::stiftImPdf() ? 'Abgeschaltet: Die Stiftdaten werden mit dem Vorgang gelöscht, spätestens nach ' . self::STIFT_TAGE . ' Tagen.'
                 : (self::stiftKennung() === '' ? 'Dafür muss die Datensicherung eingerichtet sein. Bis dahin gehen die Stiftdaten der Unterschriften spätestens nach ' . self::STIFT_TAGE . ' Tagen verloren.'
                 : 'Der Nachweis bleibt so lange wie das Dokument; zu öffnen nur mit dem Schlüsselblatt.'), 'link' => '/signatur/einstellungen#stiftdaten'],
        ];
    }
}
