<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Verzeichnis der Verarbeitungstätigkeiten (Art. 30 DSGVO): Vorschläge aus dem, was in dieser Praxis installiert ist, dazu eigene Einträge.
 * Zweck, Personen und Daten je Vorschlag stehen in KATALOG und gelten erst, wenn jemand sie geprüft hat. Löschfristen und Empfänger werden nie gespeichert,
 * sondern bei jeder Anzeige aus der Auskunft der Module und den Verbindungen gelesen; ändern sie sich nach der Prüfung, steht der Eintrag wieder zur Prüfung an.
 * Ein Eintrag in settings „verarbeitungen“: ['allgemein' => …, 'e' => [Kennung => …]]. Keine Patientendaten.
 */
final class Verarbeitungen {
    public const RECHT = 'verarbeitungen';
    private const SCHLUESSEL = 'verarbeitungen';
    /** Felder, die jemand ausfüllt => [Beschriftung, Höchstlänge]. Pflicht nach Art. 30 sind Zweck, Personen und Daten. */
    public const FELDER = ['zweck' => ['Zweck', 600], 'personen' => ['Wessen Daten?', 300], 'daten' => ['Welche Daten?', 600], 'empfaenger' => ['Wer bekommt sie noch?', 600],
        'drittland' => ['Übermittlung in Länder außerhalb der EU', 300], 'loeschen' => ['Löschfrist, soweit nicht oben genannt', 300], 'grundlage' => ['Rechtsgrundlage (freiwillig)', 300]];
    public const PFLICHT = ['zweck', 'personen', 'daten'];
    public const ALLGEMEIN = ['beauftragt' => ['Datenschutzbeauftragte Person mit Kontakt (falls benannt)', 300], 'schutz' => ['Technische und organisatorische Maßnahmen', 3000]];
    private const MAX_EIGENE = 60;
    private const PATIENTEN = 'Patientinnen und Patienten';
    private const TEAM = 'Beschäftigte der Praxis';
    /** Kennung (Modul oder „basis-…“) => [Name, Zweck, Personen, Daten]. Beschreibt nur, was das Programm tut; keine Rechtsauskunft. */
    private const KATALOG = [
        'basis-behandlung' => ['Behandlung und Dokumentation im Praxisprogramm (T2med)', 'Untersuchung, Behandlung und Abrechnung mit den Kostenträgern dokumentieren', self::PATIENTEN, 'Stammdaten, Versicherung, Anamnese, Befunde, Diagnosen, Verordnungen, Abrechnungsziffern'],
        'basis-konten' => ['Benutzerkonten und Anmeldung', 'Zugang zu Praxisherz mit persönlichen Rechten, Nachweis von Änderungen', self::TEAM, 'Name, Anmeldename, E-Mail-Adresse, Handynummer, Gruppen und Rechte, Zeitpunkte der Anmeldung'],
        'basis-verzeichnis' => ['Patientenverzeichnis', 'Patienten und feste Kontakte finden, Erreichbarkeit und Einwilligungen für Nachrichten führen', self::PATIENTEN . ', Angehörige, Ansprechpersonen in Einrichtungen', 'Name, Geburtsdatum, Anschrift, Telefon, E-Mail, Versicherungsart, Einwilligungen'],
        'basis-recall' => ['Erinnerungen an Termine und Vorsorge (Recall)', 'Patienten mit ihrer Einwilligung an Vorsorge, Kontrollen und Impfungen erinnern', self::PATIENTEN, 'Name, Kontaktdaten, Anlass und Monat der Erinnerung'],
        'basis-hausbesuche' => ['Hausbesuche', 'Hausbesuche planen, durchführen und dokumentieren', self::PATIENTEN . ', Angehörige und Pflegekräfte als Kontakt', 'Name, Anschrift, Telefon, Anlass, Dokumentation des Besuchs'],
        'basis-sicherung' => ['Datensicherung', 'Daten nach einem Ausfall wiederherstellen', self::PATIENTEN . ', ' . self::TEAM, 'Kopie aller Daten in Praxisherz'],
        'telefon' => ['Telefonanlage und Anliegen am Telefon', 'Anrufe annehmen, aufgesprochene Anliegen bearbeiten, zurückrufen, SMS verschicken', self::PATIENTEN . ', weitere Anruferinnen und Anrufer', 'Rufnummer, Name, Zeitpunkt, Tonaufnahme und Text des Anliegens, SMS'],
        'dokumente' => ['Posteingang: Fax, Scan, E-Mail, KIM', 'Eingegangene Dokumente prüfen, zuordnen, in die Akte legen; Faxe, E-Mails und KIM-Nachrichten versenden; KIM-Nachrichten auf Wunsch gefiltert an T2med weitergeben (KIM-Filter)', self::PATIENTEN . ', Absender', 'Name, Kontaktdaten, Inhalt der Dokumente einschließlich Gesundheitsdaten'],
        'fragebogen' => ['Digitale Fragebögen', 'Anamnese, Einwilligungen und Bewertungen vor dem Termin einholen', self::PATIENTEN, 'Name, Geburtsdatum, Kontaktdaten, Antworten einschließlich Gesundheitsdaten, vom Patienten hochgeladene Dokumente'],
        'signatur' => ['Unterschriften am Pad', 'Einwilligungen, Verträge und Aufklärungen unterschreiben lassen', self::PATIENTEN . ', ' . self::TEAM, 'Name, Unterschrift, Inhalt des Formulars'],
        'kalender' => ['Terminkalender und Online-Buchung', 'Termine vergeben, ändern und daran erinnern', self::PATIENTEN, 'Name, Geburtsdatum, Kontaktdaten, Terminart und Zeitpunkt'],
        'terminzettel' => ['Terminzettel', 'Vereinbarte Termine ausdrucken', self::PATIENTEN, 'Name, Datum, Uhrzeit und Art des Termins'],
        'kasse' => ['Rechnungen und Zahlungen', 'Selbst zu zahlende Leistungen abrechnen, Zahlungen verbuchen', self::PATIENTEN, 'Name, Anschrift, Leistungen, Beträge, Zahlungsart'],
        'sono' => ['Ultraschall: Bilder und Befunde', 'Untersuchungen vorbereiten, Bilder und Messwerte übernehmen, Befunde schreiben', self::PATIENTEN, 'Name, Geburtsdatum, Bilder, Messwerte, Befund'],
        'doku' => ['Dokumentation von Gesprächen mit Spracherkennung', 'Aus einem Gespräch mit Einwilligung einen Entwurf für die Akte erstellen', self::PATIENTEN . ', ' . self::TEAM, 'Tonaufnahme, Text des Gesprächs, Entwurf einschließlich Gesundheitsdaten'],
        'auswertung' => ['Auswertung der Abrechnung und von Behandlungsprogrammen', 'Abrechnung prüfen, fehlende Leistungen und Chroniker-Programme erkennen', self::PATIENTEN, 'Name, Diagnosen, Ziffern, Beträge, Teilnahme an Programmen'],
        'personal' => ['Personalverwaltung, Arbeitszeit und Bewerbungen', 'Beschäftigung durchführen, Arbeitszeit aufzeichnen, Urlaub und Dienste planen, Bewerbungen und Lehrpraxis bearbeiten', self::TEAM . ', Bewerberinnen und Bewerber, Studierende', 'Stammdaten, Vertrag und Gehalt, Arbeitszeiten, Abwesenheiten, Nachweise, Gespräche, Arbeitsunfälle, Bewerbungsunterlagen'],
        'tasks' => ['Aufgaben und Geräte', 'Wiederkehrende Aufgaben verteilen und nachweisen', self::TEAM, 'Name, erledigte Aufgaben mit Zeitpunkt'],
        'qm' => ['Qualitätsmanagement', 'Anweisungen führen, Kenntnisnahme und Fortbildung nachweisen, Besprechungen und Verbesserungen festhalten', self::TEAM, 'Name, Lesebestätigungen, Nachweise über Fortbildung, Protokolle, Einträge im Fehlerbuch; freiwillig in der Team-Ecke: Danke-Karten, Antworten auf Teamfragen, Steckbriefe'],
        'homepage' => ['Anfragen über die Homepage', 'Online-Anfragen und Bewerbungen entgegennehmen', self::PATIENTEN . ', Besucher der Homepage', 'Name, Kontaktdaten, Inhalt der Anfrage'],
    ];

    /**
     * @param list<array{id:string,name:string,auskunft:?array}> $module aus Overview::auskunft(); $basis = Löschfristen der Basis (UebersichtSeite::basisFristen)
     * @param array<string,bool> $nutzt Teile der Basis, die in Gebrauch sind: recall, hausbesuche, sicherung
     */
    public function __construct(private Database $db, private array $module, private array $basis = [], private array $status = [], private array $nutzt = []) {}

    private function laden(): array {
        $d = json_decode((string)$this->db->setting(self::SCHLUESSEL), true);
        return ['allgemein' => is_array($d['allgemein'] ?? null) ? $d['allgemein'] : [], 'e' => is_array($d['e'] ?? null) ? $d['e'] : []];
    }

    private function aendern(callable $f): mixed {
        return $this->db->transaction(function () use ($f): mixed {
            $d = $this->laden();
            $r = $f($d);
            $this->db->store(self::SCHLUESSEL, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            return $r;
        });
    }

    /** Welche Vorschläge gelten für diese Praxis? */
    private function kennungen(): array {
        $da = ['basis-behandlung', 'basis-konten', 'basis-verzeichnis'];
        foreach (['recall', 'hausbesuche', 'sicherung'] as $k) if (!empty($this->nutzt[$k])) $da[] = 'basis-' . $k;
        foreach ($this->module as $m) if (isset(self::KATALOG[$m['id']])) $da[] = $m['id'];
        return $da;
    }

    /** Löschfristen, die Praxisherz selbst einhält, als Zeilen. @return list<string> */
    private function fristen(string $id): array {
        $z = [];
        if (str_starts_with($id, 'basis-')) {
            // Kennungen aus Fristen::BASIS und UebersichtSeite::basisFristen. Eine Zeile mehr ändert den Eintrag, dann ist er neu zu prüfen.
            $k = ['basis-konten' => ['basis.aenderungen', 'basis.kartenprotokoll'], 'basis-verzeichnis' => ['basis.verzeichnis', 'basis.kontaktliste'], 'basis-sicherung' => ['basis.sicherung'],
                'basis-hausbesuche' => ['basis.hausbesuche', 'basis.ausdruck', 'basis.ausdruck-ersetzt', 'basis.ausdruck-wartend', 'basis.besuchsdoku']][$id] ?? [];
            $z = array_values(array_filter($this->basis, static fn(array $f): bool => in_array($f['kennung'] ?? '', $k, true)));
        } else foreach ($this->module as $m) if ($m['id'] === $id) $z = (array)($m['auskunft']['fristen'] ?? []);
        return array_map(static fn(array $f): string => $f['was'] . ': ' . ($f['nach'] !== '' ? $f['nach'] : 'wird nicht von selbst gelöscht'), $z);
    }

    /** Anbieter außerhalb der Praxis aus den Verbindungen (Avv::bedarf) und den KI-Aufgaben des Moduls. @return list<string> */
    private function empfaenger(string $id): array {
        $b = array_filter(Avv::bedarf($this->status), static fn(array $x): bool => $x['noetig']);
        $wege = ['basis-recall' => ['mail', 'sms'], 'basis-konten' => ['mail', 'sms'], 'telefon' => ['sms'], 'dokumente' => ['mail', 'ablage'], 'fragebogen' => ['mail', 'sms', 'uebersetzung'], 'kalender' => ['mail', 'sms'],
            'kasse' => ['mail', 'letterxpress'], 'personal' => ['mail', 'sms'], 'sono' => ['ablage'], 'basis-sicherung' => []][$id] ?? [];
        $art = ['mail' => 'E-Mail', 'sms' => 'SMS', 'letterxpress' => 'Briefversand', 'uebersetzung' => 'Übersetzung', 'ablage' => 'Netzwerkspeicher'];
        $z = [];
        foreach ($wege as $w) if (isset($b[$w])) $z[] = $art[$w] . ': ' . preg_replace('/^dem Betreiber/', 'Betreiber', $b[$w]['anbieter']);
        foreach ($this->module as $m) if ($m['id'] === $id) foreach ((array)($m['auskunft']['ki'] ?? []) as $k) if (($k['extern'] ?? null) === true && !empty($k['an'])) $z[] = 'KI (' . $k['aufgabe'] . '): ' . $k['anbieter'];
        return array_values(array_unique($z));
    }

    /** Prüfwert dessen, was von selbst dazukommt; ohne Auskunft des Moduls leer (dann wird nichts als geändert gemeldet). */
    private function merkmal(array $fristen, array $empfaenger, string $id): string {
        if (!str_starts_with($id, 'basis-')) foreach ($this->module as $m) if ($m['id'] === $id && $m['auskunft'] === null) return '';
        return substr(hash('sha256', json_encode([$fristen, $empfaenger])), 0, 16);
    }

    /**
     * Alle Einträge. stand: vorschlag | geprueft | geaendert (seit der Prüfung andere Frist oder anderer Empfänger) | weg (betrifft die Praxis nicht).
     * @return list<array<string,mixed>>
     */
    public function alle(): array {
        $e = $this->laden()['e'];
        $aus = [];
        foreach ([...$this->kennungen(), ...array_filter(array_map('strval', array_keys($e)), static fn(string $k): bool => str_starts_with($k, 'eigen-'))] as $id) {
            $v = is_array($e[$id] ?? null) ? $e[$id] : [];
            $vor = self::KATALOG[$id] ?? ['', '', '', ''];
            $z = ['id' => $id, 'eigen' => str_starts_with($id, 'eigen-'), 'name' => (string)($v['name'] ?? $vor[0]), 'von' => (string)($v['von'] ?? ''), 'zeit' => (int)($v['zeit'] ?? 0)];
            foreach (array_keys(self::FELDER) as $f) $z[$f] = (string)($v[$f] ?? ['zweck' => $vor[1], 'personen' => $vor[2], 'daten' => $vor[3]][$f] ?? '');
            $z['auto_fristen'] = $this->fristen($id);
            $z['auto_empfaenger'] = $this->empfaenger($id);
            $m = $this->merkmal($z['auto_fristen'], $z['auto_empfaenger'], $id);
            $z['stand'] = !empty($v['weg']) ? 'weg' : ($z['zeit'] === 0 ? 'vorschlag' : ($m !== '' && ($v['merkmal'] ?? '') !== '' && $v['merkmal'] !== $m ? 'geaendert' : 'geprueft'));
            $aus[] = $z;
        }
        return $aus;
    }

    public function eintrag(string $id): ?array { foreach ($this->alle() as $z) if ($z['id'] === $id) return $z; return null; }

    /** [geprüft, gesamt] ohne „betrifft uns nicht“ */
    public function zahl(): array {
        $l = array_filter($this->alle(), static fn(array $z): bool => $z['stand'] !== 'weg');
        return [count(array_filter($l, static fn(array $z): bool => $z['stand'] === 'geprueft')), count($l)];
    }

    private static function text(mixed $w, string $was, int $max, bool $pflicht): string {
        $w = is_string($w) ? trim(str_replace(["\r\n", "\r"], "\n", $w)) : '';
        if (!mb_check_encoding($w, 'UTF-8') || preg_match('/[\x00-\x08\x0b-\x1f\x7f]/', $w)) throw new Problem($was . ': unzulässige Zeichen.', 422);
        if ($pflicht && $w === '') throw new Problem($was . ' fehlt.', 422);
        if (mb_strlen($w) > $max) throw new Problem($was . ': höchstens ' . $max . ' Zeichen.', 422);
        return $w;
    }

    /** Speichern heißt prüfen: Name und Zeit stehen am Eintrag. $id leer = neuer eigener Eintrag. Liefert die Kennung. */
    public function speichern(string $id, array $ein, string $wer): string {
        $neu = ['name' => self::text($ein['name'] ?? '', 'Bezeichnung', 120, true)];
        foreach (self::FELDER as $f => [$name, $max]) $neu[$f] = self::text($ein[$f] ?? '', $name, $max, in_array($f, self::PFLICHT, true));
        if ($id !== '' && !$this->eintrag($id)) throw new Problem('Diesen Eintrag gibt es nicht mehr.', 422);
        return $this->aendern(function (array &$d) use ($id, $neu, $wer): string {
            if ($id === '') {
                if (count(array_filter(array_keys($d['e']), static fn($k): bool => str_starts_with((string)$k, 'eigen-'))) >= self::MAX_EIGENE) throw new Problem('Höchstens ' . self::MAX_EIGENE . ' eigene Einträge.', 422);
                $id = 'eigen-' . bin2hex(random_bytes(6));
            }
            $d['e'][$id] = $neu + ['von' => $wer, 'zeit' => time(), 'merkmal' => $this->merkmal($this->fristen($id), $this->empfaenger($id), $id)];
            return $id;
        });
    }

    /** Vorschlag, der die Praxis nicht betrifft, ausblenden oder wieder zeigen. */
    public function wegSetzen(string $id, bool $weg): void {
        if (!in_array($id, $this->kennungen(), true)) throw new Problem('Diesen Vorschlag gibt es nicht.', 422);
        $this->aendern(static function (array &$d) use ($id, $weg): void {
            if ($weg) $d['e'][$id] = ['weg' => true] + (is_array($d['e'][$id] ?? null) ? $d['e'][$id] : []);
            else unset($d['e'][$id]['weg']);
        });
    }

    public function loeschen(string $id): void {
        if (!str_starts_with($id, 'eigen-')) throw new Problem('Nur eigene Einträge lassen sich löschen.', 422);
        $this->aendern(static function (array &$d) use ($id): void { unset($d['e'][$id]); });
    }

    /** @return array{beauftragt:string,schutz:string,von:string,zeit:int} */
    public function allgemein(): array {
        $a = $this->laden()['allgemein'];
        return ['beauftragt' => (string)($a['beauftragt'] ?? ''), 'schutz' => (string)($a['schutz'] ?? "Persönliche Konten mit Rechten je Gruppe\nVerschlüsselte Verbindung (HTTPS) zum Server im Praxisnetz\nÄnderungsprotokoll für Anmeldungen und Rechte"),
            'von' => (string)($a['von'] ?? ''), 'zeit' => (int)($a['zeit'] ?? 0)];
    }

    public function allgemeinSpeichern(array $ein, string $wer): void {
        $neu = [];
        foreach (self::ALLGEMEIN as $f => [$name, $max]) $neu[$f] = self::text($ein[$f] ?? '', $name, $max, false);
        $this->aendern(static function (array &$d) use ($neu, $wer): void { $d['allgemein'] = $neu + ['von' => $wer, 'zeit' => time()]; });
    }
}
