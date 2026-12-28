<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Einstellungen aus der Weboberfläche. Sie liegen verschlüsselt in der Datenbank und
 * überlagern die Grundwerte aus Praxisherz (Suite::baseConfig: Vorgaben, Schlüssel, zentrale Verbindungen).
 */
final class Settings {
    /** Fehlt der T2med-API-Schlüssel, gibt es keinen Ersatz (der Schlüssel gehört der Praxis und steht nie im Quelltext). */
    public const T2MED_OHNE_SCHLUESSEL = 'Kein T2med-API-Schlüssel eingetragen. Bitte den Schlüssel der Praxis eintragen (Einrichtung → T2med → API-Schlüssel).';
    private const ROW = 'config_overrides';

    /** Felder je Abschnitt: Typ, Beschriftung, Auswahl, Hilfetext; satz = Zeile unter der Überschrift. */
    public const SCHEMA = [
        'sumup' => ['label' => 'SumUp', 'fields' => [
            'mode' => ['type' => 'choice', 'label' => 'Betrieb', 'choices' => ['mock' => 'Testmodus (keine echten Zahlungen)', 'live' => 'Live (echte Kartenzahlungen)']],
            'api_key' => ['type' => 'secret', 'label' => 'SumUp API-Key', 'help' => 'SumUp → Einstellungen → Für Entwickler → API Keys (geheimer Schlüssel)'],
            'affiliate_key' => ['type' => 'secret', 'label' => 'SumUp Affiliate-Key'],
            'app_id' => ['type' => 'string', 'label' => 'SumUp App-ID', 'default' => 'de.praxisherz.sumup'],
            'merchant_code' => ['type' => 'string', 'label' => 'SumUp Händlercode', 'help' => 'z. B. MK01A8C2'],
            'reader_id' => ['type' => 'string', 'label' => 'SumUp Reader-ID', 'help' => 'Beginnt mit rdr_; Herkunft siehe Hinweis (?)'],
        ]],
        'app' => ['label' => 'Höchstbetrag', 'fields' => [
            'max_amount_cents' => ['type' => 'money', 'label' => 'Höchstbetrag pro Zahlung (Euro)'],
        ]],
        // Ablauf an der Kasse (Entwurf A, Wahl des Nutzers 11.12.2026): früher Häkchen „Rechnung nach der Zahlung drucken“ in der Kasse.
        'ablauf' => ['label' => 'Zahlungsart und Ablauf', 'fields' => [
            'zahlart' => ['type' => 'choice', 'label' => 'Vorgewählte Zahlungsart', 'default' => 'card', 'choices' => ['card' => 'Karte', 'cash' => 'Bar']],
            'rechnung' => ['type' => 'choice', 'label' => 'T2med-Rechnung drucken', 'default' => 'immer', 'choices' => [
                'immer' => 'Nach Karte und Bar und bei Überweisung', 'bezahlt' => 'Nur nach Karte und Bar', 'nie' => 'Nie von selbst (nur über „Rechnung drucken“)']],
            'eigene' => ['type' => 'choice', 'label' => 'Eigene Rechnung (IGeL) drucken', 'default' => 'nie', 'choices' => [
                'nie' => 'Nicht drucken', 'office' => 'Auf dem Praxisdrucker', 'receipt' => 'Auf dem Bondrucker']],
            'weiter' => ['type' => 'choice', 'label' => 'Nach der Zahlung', 'default' => '15', 'choices' => [
                '15' => 'Nach 15 Sekunden zur nächsten offenen Rechnung', 'sofort' => 'Gleich zur nächsten offenen Rechnung', 'stehen' => 'Fertig-Anzeige stehen lassen']],
            'vertrag_tage' => ['type' => 'int', 'label' => 'Unterschriebener Vertrag gilt (Tage)', 'default' => Vertraege::TAGE],
        ]],
        'fhir' => ['label' => 'In die Akte', 'fields' => [
            'mode' => ['type' => 'choice', 'label' => 'Anbindung', 'choices' => ['mock' => 'Testmodus (Testpatient, keine Akteneinträge)', 'live' => 'Live (echte Patientenakte)'],
                'help' => 'Adresse, Schlüssel und Zertifikat von T2med stehen unter Einrichtung → T2med.'],
            'entry_code' => ['type' => 'string', 'label' => 'Aktenkürzel', 'default' => 'ZAHLUNG'],
            'auto_document' => ['type' => 'bool', 'label' => 'Nach der Bezahlung automatisch in T2med eintragen', 'default' => false],
            'buchen_liste' => ['type' => 'bool', 'label' => 'In den Vorgängen „Noch in T2med buchen“ anzeigen', 'default' => true],
        ]],
        'practice' => ['label' => 'Beleg', 'satz' => 'Praxisname und Anschrift kommen aus Einrichtung → Praxisdaten.', 'fields' => [
            'append_sumup_receipt' => ['type' => 'bool', 'label' => 'Originalen SumUp-Beleg statt lokaler Zahlungsbestätigung anhängen'],
        ]],
        'numbers' => ['label' => 'Rechnungsnummern', 'satz' => 'Für Rechnungen, die die Kasse selbst erstellt, und für Stornos. T2med-Rechnungen behalten ihre Nummer.', 'fields' => [
            'igel_format' => ['type' => 'string', 'label' => 'Format der Rechnungsnummer für IGeL-Leistungen', 'default' => 'IGEL-{JJJJ}-{NNNN}'],
            'storno_format' => ['type' => 'string', 'label' => 'Format der Nummer einer Stornorechnung', 'default' => 'STORNO-{JJJJ}-{NNNN}', 'help' => 'Jede Stornierung bekommt eine eigene neue Nummer; die stornierte Rechnung bleibt für die Buchhaltung erhalten.'],
        ]],
        'bank' => ['label' => 'Überweisung', 'satz' => 'Die Kontodaten stehen unter Einrichtung → Praxisdaten → Konto. Ohne sie bietet die Kasse keine Überweisung an.', 'fields' => [
            'purpose' => ['type' => 'string', 'label' => 'Verwendungszweck', 'default' => 'Rechnung {nummer}', 'optional' => true],
        ]],
        'tax' => ['label' => 'Umsatzsteuer', 'satz' => 'Steuernummer und Kleinunternehmerregelung stehen unter Einrichtung → Praxisdaten → Steuer.', 'fields' => [
            'rate' => ['type' => 'percent', 'label' => 'MwSt.-Satz in Prozent', 'default' => 1900],
            'manual_vat' => ['type' => 'bool', 'label' => '„Sonstiger Betrag“ mit MwSt. berechnen', 'default' => false],
            'exempt_note' => ['type' => 'text', 'label' => 'Hinweis bei Positionen ohne MwSt. (optional)', 'default' => ''],
            'small_business_note' => ['type' => 'text', 'label' => 'Hinweis bei Kleinunternehmerregelung', 'default' => 'Gemäß § 19 UStG wird keine Umsatzsteuer berechnet.'],
        ]],
        'mail' => ['label' => 'E-Mail-Versand', 'fields' => [
            'enabled' => ['type' => 'bool', 'label' => 'Belege per E-Mail senden', 'help' => 'Server, Zugang und Absender stehen unter Einrichtung → Verbindungen → E-Mail.'],
            'from_name' => ['type' => 'string', 'label' => 'Absendername (z. B. Praxisname)', 'optional' => true],
        ]],
        'printing' => ['label' => 'Bondrucker', 'fields' => [
            'enabled' => ['type' => 'bool', 'label' => 'Bondrucker verwenden („Beleg drucken“)'],
            'cut' => ['type' => 'bool', 'label' => 'Bon schneiden', 'default' => true],
            'cash_receipt_auto' => ['type' => 'bool', 'label' => 'Quittung automatisch drucken bei Barzahlung', 'default' => false],
            'card_receipt_auto' => ['type' => 'bool', 'label' => 'Quittung automatisch drucken bei Kartenzahlung', 'default' => false],
        ]],
        'office_printing' => ['label' => 'Praxisdrucker', 'fields' => [
            'enabled' => ['type' => 'bool', 'label' => 'Praxisdrucker (A4) für Rechnungen verwenden'],
            'media' => ['type' => 'choice', 'label' => 'Papier', 'choices' => ['A4' => 'A4', 'Letter' => 'Letter']],
            'duplex' => ['type' => 'bool', 'label' => 'Beidseitig drucken'],
        ]],
        'invoice_inbox' => ['label' => 'Rechnungen übernehmen', 'fields' => [
            'enabled' => ['type' => 'bool', 'label' => 'Rechnungen über den Drucker „vKasse“ übernehmen'],
            'max_age_days' => ['type' => 'int', 'label' => 'Offene Rechnungen anbieten für (Tage)', 'default' => 14],
            'bezahlt_abhaken' => ['type' => 'bool', 'label' => 'In T2med bezahlte Rechnungen von selbst abhaken', 'default' => false],
            'label_number' => ['type' => 'list', 'label' => 'Textschnipsel vor der Rechnungsnummer (einer pro Zeile)', 'optional' => true],
            'label_date' => ['type' => 'list', 'label' => 'Textschnipsel vor dem Rechnungsdatum', 'optional' => true],
            'label_total' => ['type' => 'list', 'label' => 'Textschnipsel vor der Gesamtsumme', 'optional' => true],
            'label_transfer' => ['type' => 'list', 'label' => 'Textschnipsel vor dem Überweisungsbetrag (Gegenprobe)', 'optional' => true],
            'number_prefix' => ['type' => 'list', 'label' => 'Kürzel der Rechnungsnummern (einer pro Zeile, z. B. IG)', 'optional' => true],
            'label_patient' => ['type' => 'list', 'label' => 'Textschnipsel vor Patient und Geburtsdatum', 'optional' => true],
        ]],
        'letterxpress' => ['label' => 'Letterxpress', 'fields' => [
            'enabled' => ['type' => 'bool', 'label' => 'Rechnungen per Post über Letterxpress versenden', 'help' => 'Benutzername, API-Key und Test/Live stehen unter Einrichtung → Verbindungen → Letterxpress.'],
            'bestaetigen' => ['type' => 'bool', 'label' => 'Briefe aus dem Drucker „vBriefversand“ erst nach Bestätigung in der Kasse verschicken', 'default' => true],
            'color' => ['type' => 'choice', 'label' => 'Druck', 'default' => '1', 'choices' => ['1' => 'Schwarz-Weiß', '4' => 'Farbe']],
            'duplex' => ['type' => 'bool', 'label' => 'Beidseitig drucken', 'default' => false],
            'shipping' => ['type' => 'choice', 'label' => 'Versandart', 'default' => 'auto', 'choices' => ['auto' => 'Automatisch (Inland oder Ausland) – fehleranfällig', 'national' => 'Nur Inland (empfohlen)', 'international' => 'Ausland']],
            'registered' => ['type' => 'choice', 'label' => 'Einschreiben', 'default' => 'none', 'choices' => ['none' => 'Kein Einschreiben', 'r1' => 'Einwurf-Einschreiben', 'r2' => 'Einschreiben']],
        ]],
        'versand' => ['label' => 'Rechnungsversand', 'satz' => 'Rechnungen verschlüsselt per E-Mail und Regeln für den Sammelversand.', 'fields' => [
            'email' => ['type' => 'bool', 'label' => 'Rechnungen als verschlüsseltes PDF per E-Mail senden', 'default' => false,
                'help' => 'Braucht den eingeschalteten E-Mail-Versand (Einstellungen → Versand). Die Rechnung geht als PDF mit Passwort an den Patienten; ohne Passwort lässt sie sich nicht öffnen.'],
            'form' => ['type' => 'choice', 'label' => 'Form der Rechnung in der E-Mail', 'default' => 'pdf', 'choices' => RechnungMail::FORMEN],
            'passwort' => ['type' => 'choice', 'label' => 'Passwort', 'default' => 'sms', 'choices' => RechnungMail::WEGE],
            'standard' => ['type' => 'choice', 'label' => 'Sammelversand: Patienten ohne gespeicherten Versandweg', 'default' => 'none', 'choices' => Versand::STANDARD],
            'duplikat' => ['type' => 'bool', 'label' => 'Bei Postversand ein Duplikat beilegen, wenn für den Patienten nichts anderes gespeichert ist', 'default' => false],
            'ohne_handy' => ['type' => 'bool', 'label' => 'Per Post senden, wenn die gültige Handynummer für das Passwort per SMS fehlt und der Patient dem Geburtsdatum als Passwort nicht zugestimmt hat', 'default' => false],
            'ersatz' => ['type' => 'bool', 'label' => 'Sammelversand: per Post senden, wenn E-Mail nicht möglich ist (z. B. Handynummer fehlt)', 'default' => false],
        ]],
        'invoice_export' => ['label' => 'Ablage im Netzwerkordner', 'fields' => [
            'enabled' => ['type' => 'bool', 'label' => 'Rechnungen als PDF in einen Netzwerkordner kopieren'],
            'ziel' => ['type' => 'target', 'label' => 'Ziel im Netzwerkspeicher', 'help' => 'Ziele und Zugangsdaten stehen unter Einrichtung → Verbindungen → Netzwerkspeicher.'],
            'directory' => ['type' => 'string', 'label' => 'Unterordner ({jahr} und {monat} möglich)', 'default' => 'Rechnungen/{jahr}/{monat}'],
            'app_invoices' => ['type' => 'bool', 'label' => 'Auch in der App erzeugte Rechnungen ablegen'],
            'when' => ['type' => 'choice', 'label' => 'T2med-Rechnungen ablegen', 'choices' => ['paid' => 'nur per Karte bezahlte', 'received' => 'jede gedruckte']],
            'letter' => ['type' => 'bool', 'label' => 'Über den Drucker „vBriefversand“ verschickte Rechnungen ablegen'],
        ]],
        // Buchhaltung (Buchhaltung.php, Lexware.php): Konten leer = Vorgabe des Kontenrahmens; Prüfung in Buchhaltung::pruefen.
        'buchhaltung' => ['label' => 'Buchhaltung', 'fields' => [
            'datev' => ['type' => 'bool', 'label' => 'DATEV-Datei jeden Monat erstellen', 'default' => false],
            'datev_ziel' => ['type' => 'target', 'label' => 'Ablage', 'optional' => true, 'help' => 'Ohne Ziel liegt die Datei nur zum Herunterladen bereit. Ziele: Einrichtung → Verbindungen → Netzwerkspeicher.'],
            'datev_ordner' => ['type' => 'string', 'label' => 'Unterordner ({jahr} möglich)', 'default' => 'Buchhaltung/{jahr}', 'optional' => true],
            'berater' => ['type' => 'string', 'label' => 'Beraternummer', 'optional' => true, 'help' => 'Von der Steuerkanzlei (4 bis 7 Ziffern).'],
            'mandant' => ['type' => 'string', 'label' => 'Mandantennummer', 'optional' => true, 'help' => 'Von der Steuerkanzlei (1 bis 5 Ziffern).'],
            'kontenrahmen' => ['type' => 'choice', 'label' => 'Kontenrahmen', 'default' => 'skr03', 'choices' => ['skr03' => 'SKR 03', 'skr04' => 'SKR 04']],
            'konto_karte' => ['type' => 'string', 'label' => 'Kartenzahlung (SumUp)', 'optional' => true],
            'konto_bar' => ['type' => 'string', 'label' => 'Barzahlung', 'optional' => true],
            'konto_ueberweisung' => ['type' => 'string', 'label' => 'Überweisung', 'optional' => true],
            'konto_frei' => ['type' => 'string', 'label' => 'Erlöse ohne Umsatzsteuer (Heilbehandlung)', 'optional' => true],
            'konto_ust19' => ['type' => 'string', 'label' => 'Erlöse mit 19 % Umsatzsteuer', 'optional' => true],
            'konto_ust7' => ['type' => 'string', 'label' => 'Erlöse mit 7 % Umsatzsteuer', 'optional' => true],
            'lexware' => ['type' => 'bool', 'label' => 'Zahlungen sofort an Lexware Office senden', 'default' => false],
            'lexware_key' => ['type' => 'secret', 'label' => 'API-Schlüssel von Lexware Office', 'help' => 'In Lexware Office: Einstellungen → Erweiterungen → Public API → Schlüssel erzeugen.'],
            'lexware_frei' => ['type' => 'string', 'label' => 'Kategorie in Lexware Office für Erlöse ohne Umsatzsteuer', 'optional' => true],
            'lexware_ust' => ['type' => 'string', 'label' => 'Kategorie in Lexware Office für Erlöse mit Umsatzsteuer', 'optional' => true],
            'namen' => ['type' => 'bool', 'label' => 'Patientenname im Buchungstext', 'default' => false],
            'pdf' => ['type' => 'bool', 'label' => 'Rechnungs-PDF mitschicken', 'default' => true],
        ]],
    ];
    /** Karte „Was gedruckt wird“: Felder aus mehreren Abschnitten, die für den Anwender zusammengehören. Gespeichert bleiben sie in ihrem Abschnitt. */
    public const DRUCKEN = ['label' => 'Was gedruckt wird', 'satz' => 'Was die Kasse nach der Zahlung von selbst druckt.',
        'felder' => ['rechnung' => 'ablauf', 'eigene' => 'ablauf', 'cash_receipt_auto' => 'printing', 'card_receipt_auto' => 'printing']];

    public static function read(Config $base): array {
        $path = rtrim($base->get('app', 'state_dir'), '/') . '/payments.sqlite';
        if (!is_file($path)) return [];
        try {
            $pdo = new \PDO('sqlite:' . $path, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $stmt = $pdo->prepare('SELECT value FROM settings WHERE key=?');
            $stmt->execute([self::ROW]);
            $cipher = $stmt->fetchColumn();
        } catch (\PDOException) {
            return [];   // Tabelle noch nicht angelegt (vor der ersten Migration)
        }
        return $cipher ? self::decrypt((string)$cipher, $base) : [];
    }

    /** Wirksame Konfiguration; ungültige Überlagerung fällt auf die TOML-Datei zurück. */
    public static function effective(Config $base): Config {
        $overrides = self::read($base);
        if (!$overrides) return $base;
        try {
            return new Config(self::merge($base->values, $overrides));
        } catch (\RuntimeException $e) {
            error_log('praxisherz-kasse: gespeicherte Einstellungen ungültig, verwende Konfigurationsdatei: ' . $e->getMessage());
            return $base;
        }
    }

    public static function merge(array $values, array $overrides): array {
        foreach ($overrides as $section => $keys) {
            if (!is_array($keys) || !isset(self::SCHEMA[$section]) && $section !== 'internal') continue;
            // Nur Felder der Oberfläche: Verbindungen und Grundwerte von Praxisherz lassen sich nicht überschreiben.
            foreach ($keys as $key => $value) if ($section === 'internal' || isset(self::SCHEMA[$section]['fields'][$key])) $values[$section][$key] = $value;
        }
        unset($values['internal']);
        return $values;
    }

    /** Werte für die Oberfläche; Geheimnisse nur als „gesetzt“. */
    public static function view(Config $config): array {
        $sections = [];
        foreach (self::SCHEMA as $section => $definition) {
            $fields = [];
            foreach ($definition['fields'] as $key => $field) if ((self::DRUCKEN['felder'][$key] ?? '') !== $section) $fields[] = self::feld($config, $section, $key, $field);
            $sections[] = ['id' => $section, 'label' => $definition['label'], 'satz' => $definition['satz'] ?? '', 'fields' => $fields];
        }
        $fields = [];
        foreach (self::DRUCKEN['felder'] as $key => $section) $fields[] = self::feld($config, $section, $key, self::SCHEMA[$section]['fields'][$key]);
        $sections[] = ['id' => 'drucken', 'label' => self::DRUCKEN['label'], 'satz' => self::DRUCKEN['satz'], 'fields' => $fields];
        return $sections;
    }

    private static function feld(Config $config, string $section, string $key, array $field): array {
        $value = $config->get($section, $key, $field['default'] ?? null);
        if ($field['type'] === 'queue' || $field['type'] === 'target') {
            $field['choices'] = $field['type'] === 'queue' ? self::queues() : Suite::targets();
            if (is_string($value) && $value !== '' && !isset($field['choices'][$value])) $field['choices'][$value] = $value . ' (nicht eingerichtet)';
            if ($field['type'] === 'target' && !empty($field['optional'])) $field['choices'] = ['' => 'Keine (nur herunterladen)'] + $field['choices'];
            if (!$field['choices']) $field['choices'] = ['' => $field['type'] === 'queue' ? 'Noch kein Drucker in Praxisherz eingerichtet' : 'Noch kein Netzwerkspeicher eingerichtet'];
            $field['type'] = 'choice';
        }
        if ($field['type'] === 'secret') $value = ['set' => is_string($value) && $value !== ''];
        elseif ($field['type'] === 'money') $value = intdiv((int)$value, 100);
        elseif ($field['type'] === 'percent') $value = rtrim(rtrim(number_format((int)$value / 100, 2, ',', ''), '0'), ',');
        elseif ($field['type'] === 'list') $value = implode("\n", (array)$value);
        return ['key' => $key, 'value' => $value] + SettingsHelp::for($section, $key) + $field;
    }

    /** Einen Abschnitt (oder die Karte „drucken“) speichern; nur mitgeschickte Felder ändern sich. Liefert die neue wirksame Konfiguration oder wirft Problem mit Klartext. */
    public static function save(Database $db, Config $base, string $section, array $input): Config {
        $teile = [$section => $input];
        if ($section === 'drucken') {
            $teile = [];
            foreach (self::DRUCKEN['felder'] as $key => $abschnitt) if (array_key_exists($key, $input)) $teile[$abschnitt][$key] = $input[$key];
        }
        $overrides = self::read($base);
        $current = self::effective($base);
        foreach ($teile as $abschnitt => $werte) $overrides[$abschnitt] = self::werte($current, $abschnitt, $overrides[$abschnitt] ?? [], $werte);
        // Abhängigkeiten, die sonst eine Speicherung blockieren würden.
        $merged = self::merge($base->values, $overrides);
        if ($section === 'sumup' && ($overrides['sumup']['mode'] ?? '') === 'mock' && ($merged['fhir']['mode'] ?? 'mock') === 'live') {
            throw new Problem('Im Testmodus darf T2med nicht live angebunden sein. Bitte zuerst dort den Testmodus wählen (Einstellungen → In die Akte).', 422);
        }
        try {
            $config = new Config($merged);
        } catch (\RuntimeException $e) {
            throw new Problem($e->getMessage(), 422);
        }
        $db->query('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at',
            [self::ROW, self::encrypt($overrides, $base), time()]);
        return $config;
    }

    /** Eingaben eines Abschnitts prüfen und über seine bisherigen Werte legen. */
    private static function werte(Config $current, string $section, array $values, array $input): array {
        if (!isset(self::SCHEMA[$section])) throw new Problem('Unbekannter Einstellungsbereich.', 404);
        foreach (self::SCHEMA[$section]['fields'] as $key => $field) {
            if (!array_key_exists($key, $input)) continue;
            $raw = $input[$key];
            $values[$key] = match ($field['type']) {
                'bool' => $raw === true,
                'int' => $raw === '' || $raw === null ? null : (is_numeric($raw) && (string)(int)$raw === trim((string)$raw) ? (int)$raw : throw new Problem($field['label'] . ': ganze Zahl erwartet.', 422)),
                'money' => is_numeric($raw) && (int)$raw > 0 ? (int)round((float)$raw * 100) : throw new Problem($field['label'] . ': Betrag erwartet.', 422),
                'choice' => isset($field['choices'][$raw]) ? $raw : throw new Problem($field['label'] . ': ungültige Auswahl.', 422),
                'queue' => isset(self::queues()[$raw]) ? $raw : throw new Problem($field['label'] . ': Bitte einen Drucker aus Einrichtung → Drucker wählen.', 422),
                // Ablage aus: bisheriges Ziel behalten, sonst ließe sie sich ohne Netzwerkspeicher nicht ausschalten
                'target' => ($input['enabled'] ?? null) === false ? $current->get($section, $key, '') : (!empty($field['optional']) && $raw === '' ? '' : (isset(Suite::targets()[$raw]) ? $raw : throw new Problem($field['label'] . ': Bitte ein Ziel aus Einrichtung → Verbindungen → Netzwerkspeicher wählen.', 422))),
                'list' => array_values(array_filter(array_map(fn($line) => rtrim(trim($line), '/'), preg_split('/[\r\n,]+/', (string)$raw)))),
                'secret' => trim((string)$raw) === '' ? $current->get($section, $key, '') : trim((string)$raw),
                'text' => self::text($field['label'], $raw),
                'percent' => self::percent($field['label'], (string)$raw),
                default => trim((string)$raw),
            };
            if ($values[$key] === null) unset($values[$key]);
        }
        // Mit GDT (Einrichtung → T2med → Zugang je Modul) dürfen FHIR-Verbindung und Schlüssel fehlen: live geht trotzdem.
        if ($section === 'fhir' && ($values['mode'] ?? '') === 'live' && !Suite::gdt() && !Suite::connected('t2med')) {
            throw new Problem('Für den Live-Betrieb zuerst unter Einrichtung → T2med → FHIR-Adresse die T2med-Verbindung einrichten.', 422);
        }
        if ($section === 'fhir' && ($values['mode'] ?? '') === 'live' && !Suite::gdt() && (string)(Suite::modul()->verbindung('t2med')['api_key'] ?? '') === '') throw new Problem(self::T2MED_OHNE_SCHLUESSEL, 422);
        if ($section === 'mail' && ($values['enabled'] ?? false) && !Suite::connected('mail')) {
            throw new Problem('Für den E-Mail-Versand zuerst unter Einrichtung → Verbindungen → E-Mail den E-Mail-Versand einrichten.', 422);
        }
        if ($section === 'versand' && ($values['email'] ?? false) && !$current->get('mail', 'enabled', false)) {
            throw new Problem('Für Rechnungen per E-Mail zuerst den E-Mail-Versand einschalten (Einstellungen → Versand).', 422);
        }
        if ($section === 'buchhaltung') Buchhaltung::pruefen($values);
        return $values;
    }

    /** Prozentsatz „19“ oder „7,5“ als Hundertstelprozent (1900, 750); 0 bis 30 %. */
    private static function percent(string $label, string $raw): int {
        $raw = trim(str_replace([',', '%'], ['.', ''], $raw));
        if (!preg_match('/^(\d{1,2})(?:\.(\d{1,2}))?$/D', $raw, $m)) throw new Problem($label . ': Zahl erwartet, z. B. 19 oder 7.', 422);
        $value = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
        if ($value > 3000) throw new Problem($label . ': höchstens 30 %.', 422);
        return $value;
    }

    /** Warteschlangen von Praxisherz (Name → Bezeichnung), ohne die virtuellen Drucker dieses Moduls. */
    public static function queues(): array {
        $out = [];
        try {
            foreach (Suite::modul()->drucker() as $q) if ($q['name'] !== 'vKasse') $out[$q['name']] = $q['name'] . ($q['description'] !== '' ? ' – ' . $q['description'] : '');
        } catch (\Throwable) {}
        return $out;
    }

    /** Mehrzeiliger Freitext: höchstens 1000 Zeichen, keine Steuerzeichen. */
    private static function text(string $label, mixed $raw): string {
        $text = trim(str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], (string)$raw), "\n ");
        if (mb_strlen($text) > 1000 || preg_match('/[\x00-\x09\x0b-\x1f\x7f-\x9f]/u', $text) || !mb_check_encoding($text, 'UTF-8')) {
            throw new Problem($label . ': höchstens 1000 Zeichen, nur normaler Text.', 422);
        }
        return $text;
    }

    private static function encrypt(array $data, Config $base): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $nonce, hex2bin($base->get('app', 'encryption_key'))));
    }
    private static function decrypt(string $cipher, Config $base): array {
        $raw = base64_decode($cipher, true);
        if ($raw === false || strlen($raw) < 40) return [];
        $json = sodium_crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), hex2bin($base->get('app', 'encryption_key')));
        if ($json === false) { error_log('praxisherz-kasse: gespeicherte Einstellungen nicht lesbar (Schlüssel geändert?)'); return []; }
        $data = json_decode($json, true);
        return is_array($data) ? $data : [];
    }
}
