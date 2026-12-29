<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Einstellungen der Kasse als geprüfte, unveränderliche Werte je Abschnitt.
 * Der Konstruktor lehnt jede unzulässige Kombination mit einer RuntimeException ab;
 * die Meldung nennt den betroffenen Schlüssel, weil sie in den Einstellungen erscheint.
 */
final class Config {
    /** Bondrucker: Breite in Druckpunkten bei 203 dpi (TM-m30III: 80-mm-Papier, 72 mm bedruckbar). */
    public const PRINTER_MODELS = [
        'tm-m10' => ['label' => 'Epson TM-m10 (58 mm)', 'width_dots' => 420, 'max_dots' => 420],
        'tm-m30iii' => ['label' => 'Epson TM-m30III (80 mm)', 'width_dots' => 576, 'max_dots' => 576],
    ];

    private const HEX64 = '/^[a-f0-9]{64}$/D';
    private const STEUERZEICHEN = '/[\x00-\x1f\x7f]/';

    public function __construct(public readonly array $values) {
        foreach (['app', 'sumup', 'fhir'] as $pflicht) {
            if (!isset($values[$pflicht])) self::fehler("Konfiguration: Der Abschnitt [$pflicht] fehlt.");
        }
        $this->pruefeGrundlage();
        $this->pruefePraxisUndBank();
        $this->pruefeSumUp();
        $this->pruefeFhir();
        $this->pruefeLetterxpress();
        $this->pruefeBondrucker();
        $this->pruefeBuerodrucker();
        $this->pruefeAblauf();
        DocNumbers::validate((string)$this->get('numbers', 'igel_format', DocNumbers::DEFAULT_IGEL), 'numbers.igel_format');
        DocNumbers::validate((string)$this->get('numbers', 'storno_format', DocNumbers::DEFAULT_STORNO), 'numbers.storno_format');
        $this->pruefeRechnungseingang();
        $this->pruefeAblage();
        $this->pruefeMail();
    }

    public function get(string $section, string $key, mixed $default = null): mixed {
        return $this->values[$section][$key] ?? $default;
    }

    public function practiceReady(): bool {
        foreach (['name', 'street', 'city'] as $feld) {
            if (trim($this->get('practice', $feld, '')) === '') return false;
        }
        return true;
    }

    public static function load(string $path): self {
        if (!is_readable($path)) self::fehler('Die Konfigurationsdatei fehlt. Bitte den Installer ausführen.');
        return new self(self::parse((string)file_get_contents($path)));
    }

    // ---- Prüfungen ------------------------------------------------------

    private static function fehler(string $text): never {
        throw new \RuntimeException($text);
    }

    private function schalter(string $abschnitt, string $schluessel, bool $vorgabe): bool {
        $wert = $this->get($abschnitt, $schluessel, $vorgabe);
        if (!is_bool($wert)) self::fehler("$abschnitt.$schluessel muss true oder false sein.");
        return $wert;
    }

    private static function ganzzahlIn(mixed $wert, int $von, int $bis): bool {
        return is_int($wert) && $wert >= $von && $wert <= $bis;
    }

    private function pruefeGrundlage(): void {
        if (preg_match(self::HEX64, (string)$this->get('app', 'encryption_key')) !== 1) {
            self::fehler('Konfiguration: encryption_key braucht 64 Hex-Zeichen (32 zufällige Bytes).');
        }
        $sumup = $this->get('sumup', 'mode');
        $fhir = $this->get('fhir', 'mode');
        foreach ([$sumup, $fhir] as $modus) {
            if ($modus !== 'mock' && $modus !== 'live') self::fehler('Als Betriebsart ist nur mock oder live erlaubt.');
        }
        if ($sumup === 'mock' && $fhir === 'live') {
            self::fehler('Nachgestellte Zahlungen dürfen nicht in eine echte T2med-Akte gelangen.');
        }

        $entwicklung = $this->get('app', 'development', false) === true;
        $teile = parse_url((string)$this->get('app', 'base_url'));
        if (!self::basisadresseOk($teile, $entwicklung)) self::fehler('base_url muss eine HTTPS-Adresse ohne Pfad sein.');
        if ($entwicklung && ($sumup !== 'mock' || $fhir !== 'mock')) {
            self::fehler('Im Entwicklungsmodus müssen SumUp und T2med beide nachgestellt (mock) sein.');
        }
        $grenzen = ['port' => [1, 65535], 'max_amount_cents' => [1, 10000000], 'session_hours' => [1, 24]];
        foreach ($grenzen as $schluessel => [$von, $bis]) {
            if (!self::ganzzahlIn($this->get('app', $schluessel), $von, $bis)) self::fehler("Konfiguration: Wert für $schluessel ist ungültig.");
        }
        if ($this->get('app', 'port') !== (int)($teile['port'] ?? 443)) self::fehler('Der Port passt nicht zur base_url.');
        if (!str_starts_with((string)$this->get('app', 'state_dir'), '/')) self::fehler('state_dir muss ein absoluter Pfad sein.');
        new \DateTimeZone((string)$this->get('app', 'timezone'));
    }

    /** HTTPS ohne Pfad, Zugangsdaten, Abfrage oder Anker; im Entwicklungsmodus auch http auf localhost. */
    private static function basisadresseOk(array|false $teile, bool $entwicklung): bool {
        if (!$teile) return false;
        foreach (['user', 'pass', 'query', 'fragment'] as $verboten) {
            if (isset($teile[$verboten])) return false;
        }
        if (($teile['path'] ?? '') !== '' && ($teile['path'] ?? '') !== '/') return false;
        $schema = $teile['scheme'] ?? '';
        if ($schema === 'https') return true;
        return $entwicklung && $schema === 'http' && in_array($teile['host'] ?? '', ['127.0.0.1', 'localhost'], true);
    }

    private function pruefePraxisUndBank(): void {
        $felder = [
            'practice' => ['name' => 200, 'street' => 200, 'city' => 200, 'contact' => 200],
            'bank' => ['holder' => 70, 'iban' => 42, 'bic' => 11, 'bank_name' => 100, 'purpose' => 140],
        ];
        $namen = ['practice' => 'Praxisangabe', 'bank' => 'Bankangabe'];
        foreach ($felder as $abschnitt => $laengen) {
            foreach ($laengen as $feld => $hoechstens) {
                $wert = $this->get($abschnitt, $feld, '');
                if (!is_string($wert) || mb_strlen($wert) > $hoechstens || preg_match(self::STEUERZEICHEN, $wert)) {
                    self::fehler("Ungültige {$namen[$abschnitt]}: $feld");
                }
            }
        }
        $iban = (string)$this->get('bank', 'iban', '');
        if (trim($iban) !== '' && !Bank::validIban($iban)) self::fehler('Die IBAN ist ungültig (die Prüfziffer passt nicht).');
        $this->schalter('practice', 'append_sumup_receipt', false);
    }

    private function pruefeSumUp(): void {
        if ($this->get('sumup', 'mode') !== 'live') return;
        foreach (['api_key', 'affiliate_key', 'app_id', 'merchant_code', 'reader_id'] as $schluessel) {
            $wert = $this->get('sumup', $schluessel);
            if (!is_string($wert) || $wert === '') self::fehler("SumUp: Angabe $schluessel fehlt.");
        }
    }

    private function pruefeFhir(): void {
        // Mit GDT oder ohne FHIR (Einrichtung → T2med → Zugang je Modul, dort auch gesperrt) darf die FHIR-Adresse fehlen. Sonst wären alle
        // gespeicherten Einstellungen ungültig, und die Kasse liefe im Testmodus weiter.
        if ($this->get('fhir', 'mode') === 'live' && $this->get('fhir', 'gdt', false) !== true && $this->get('fhir', 'aus', false) !== true) {
            $teile = parse_url((string)$this->get('fhir', 'base_url'));
            $ok = $teile && ($teile['scheme'] ?? '') === 'https' && !empty($teile['host'])
                && !isset($teile['user']) && !isset($teile['query']) && !isset($teile['fragment']);
            if (!$ok) self::fehler('Für T2med (FHIR) wird eine feste HTTPS-Basisadresse benötigt.');
            $aufrufe = $this->get('fhir', 'launch_urls');
            if (!is_array($aufrufe) || $aufrufe === []) self::fehler('Es fehlen die erlaubten Aufrufadressen von T2med.');
        }
        if ($this->schalter('fhir', 'pin_certificate', false)) {
            $ca = $this->get('fhir', 'ca_file');
            if (!is_string($ca) || !str_starts_with($ca, '/')) {
                self::fehler('Für die Zertifikatsbindung muss ca_file ein absoluter Pfad zum T2med-Serverzertifikat sein.');
            }
        }
        $this->schalter('fhir', 'auto_document', false);
        $kuerzel = $this->get('fhir', 'entry_code', 'ZAHLUNG');
        if (!is_string($kuerzel) || $kuerzel === '' || mb_strlen($kuerzel) > 20) self::fehler('Das Aktenkürzel braucht 1 bis 20 Zeichen.');
    }

    private function pruefeLetterxpress(): void {
        if ($this->get('letterxpress', 'enabled', false)) {
            foreach (['username' => 'Benutzername', 'api_key' => 'API-Key'] as $schluessel => $bezeichnung) {
                $wert = $this->get('letterxpress', $schluessel, '');
                $gut = is_string($wert) && trim($wert) !== '' && mb_strlen($wert) <= 200 && !preg_match('/[\x00-\x1f]/', $wert);
                if (!$gut) self::fehler("Bitte den Letterxpress $bezeichnung eintragen.");
            }
        }
        $auswahl = [
            'mode' => ['test', ['test', 'live']],
            'color' => ['1', ['1', '4']],
            'shipping' => ['auto', ['auto', 'national', 'international']],
            'registered' => ['none', ['none', 'r1', 'r2']],
        ];
        foreach ($auswahl as $schluessel => [$vorgabe, $erlaubt]) {
            if (!in_array((string)$this->get('letterxpress', $schluessel, $vorgabe), $erlaubt, true)) {
                self::fehler("letterxpress.$schluessel: Dieser Wert ist nicht erlaubt.");
            }
        }
        $einschreiben = (string)$this->get('letterxpress', 'registered', 'none') !== 'none';
        if ($einschreiben && (string)$this->get('letterxpress', 'shipping', 'auto') === 'international') {
            self::fehler('Letterxpress verschickt Einschreiben nur innerhalb Deutschlands.');
        }
        $this->schalter('letterxpress', 'bestaetigen', true);
        if (!is_bool($this->get('letterxpress', 'duplex', false)) || !is_bool($this->get('letterxpress', 'enabled', false))) {
            self::fehler('letterxpress.enabled und letterxpress.duplex müssen true oder false sein.');
        }
    }

    private function pruefeBondrucker(): void {
        $this->schalter('printing', 'enabled', false);
        $this->schalter('printing', 'cut', true);
        $this->schalter('printing', 'cash_receipt_auto', false);
        $this->schalter('printing', 'card_receipt_auto', false);
        if (!$this->get('printing', 'enabled', false)) return;

        $modell = $this->get('printing', 'model', 'tm-m10');
        $angaben = self::PRINTER_MODELS[$modell] ?? null;
        if ($angaben === null) self::fehler('printing.model: erlaubt sind tm-m10 und tm-m30iii.');
        switch ($this->get('printing', 'transport', 'samba')) {
            case 'samba':
                $freigabe = $this->get('printing', 'share');
                $muster = '~^//[A-Za-z0-9][A-Za-z0-9.-]{0,252}/[A-Za-z0-9][A-Za-z0-9 ._-]{0,79}$~D';
                if (!is_string($freigabe) || preg_match($muster, $freigabe) !== 1) self::fehler('Die Druckerfreigabe bitte in der Form //server/drucker angeben.');
                break;
            case 'cups':
                $this->cupsTarget('printing');
                break;
            default:
                self::fehler('printing.transport: erlaubt sind samba und cups.');
        }
        $breite = $this->get('printing', 'width_dots', $angaben['width_dots']);
        if (!self::ganzzahlIn($breite, 128, $angaben['max_dots'])) {
            self::fehler('Die Druckbreite für ' . $angaben['label'] . ' muss zwischen 128 und ' . $angaben['max_dots'] . ' Punkten liegen.');
        }
    }

    /** Ablauf an der Kasse (Einstellungen → Zahlungsart und Ablauf, Was gedruckt wird); fehlende Werte = Vorgabe bzw. frühere Einstellung (App::ablauf). */
    private function pruefeAblauf(): void {
        $erlaubt = ['zahlart' => ['card', 'cash'], 'rechnung' => ['immer', 'bezahlt', 'nie'], 'eigene' => ['nie', 'office', 'receipt'], 'weiter' => ['15', 'sofort', 'stehen']];
        foreach ($erlaubt as $feld => $werte) {
            $wert = $this->get('ablauf', $feld, null);
            if ($wert !== null && !in_array($wert, $werte, true)) self::fehler("ablauf.$feld: Dieser Wert ist nicht erlaubt.");
        }
        if (!self::ganzzahlIn($this->get('ablauf', 'vertrag_tage', Vertraege::TAGE), 1, Vertraege::TAGE_MAX)) self::fehler('Ein unterschriebener Vertrag gilt 1 bis ' . Vertraege::TAGE_MAX . ' Tage.');
    }

    private function pruefeBuerodrucker(): void {
        $ok = is_bool($this->get('office_printing', 'enabled', false)) && is_bool($this->get('office_printing', 'duplex', false));
        if (!$ok) self::fehler('office_printing.enabled und .duplex müssen true oder false sein.');
        if (!$this->get('office_printing', 'enabled', false)) return;
        $this->cupsTarget('office_printing');
        if (!in_array($this->get('office_printing', 'media', 'A4'), ['A4', 'Letter'], true)) self::fehler('office_printing.media: erlaubt sind A4 und Letter.');
    }

    /** Name der CUPS-Warteschlange und optional host[:port] des CUPS-Servers. */
    private function cupsTarget(string $section): void {
        $warteschlange = $this->get($section, 'queue', '');
        if (!is_string($warteschlange) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,126}$/D', $warteschlange)) {
            self::fehler("$section.queue: Bitte den Namen der CUPS-Warteschlange angeben.");
        }
        $server = $this->get($section, 'cups_server', '');
        if (!is_string($server)) self::fehler("$section.cups_server: leer lassen (dieser Server) oder host[:port] angeben.");
        if ($server !== '' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}(:[0-9]{1,5})?$/D', $server)) {
            self::fehler("$section.cups_server: leer lassen (dieser Server) oder host[:port] angeben.");
        }
    }

    private function pruefeRechnungseingang(): void {
        if ($this->schalter('invoice_inbox', 'enabled', false)) {
            $schluessel = $this->get('invoice_inbox', 'key');
            if (preg_match(self::HEX64, (string)$schluessel) !== 1) self::fehler('invoice_inbox.key braucht 64 Hex-Zeichen (32 zufällige Bytes).');
            if ($schluessel === $this->get('app', 'encryption_key')) self::fehler('invoice_inbox.key muss sich vom Verschlüsselungsschlüssel unterscheiden.');
        }
        foreach (T2medInvoice::LABEL_KEYS as $schluessel) {
            $liste = $this->get('invoice_inbox', $schluessel, []);
            if (!is_array($liste) || count($liste) > 10) self::fehler("invoice_inbox.$schluessel: nicht mehr als 10 Textschnipsel.");
            foreach ($liste as $schnipsel) {
                if (!is_string($schnipsel) || mb_strlen($schnipsel) > 60 || preg_match('/[\x00-\x1f]/', $schnipsel)) {
                    self::fehler("invoice_inbox.$schluessel: je Textschnipsel höchstens 60 Zeichen, keine Steuerzeichen.");
                }
            }
        }
        if (!self::ganzzahlIn($this->get('invoice_inbox', 'max_age_days', 14), 1, 90)) self::fehler('invoice_inbox.max_age_days: erlaubt sind 1 bis 90 Tage.');
    }

    private function pruefeAblage(): void {
        if (!$this->schalter('invoice_export', 'enabled', false)) return;
        $eigene = $this->schalter('invoice_export', 'app_invoices', false);
        $briefe = $this->schalter('invoice_export', 'letter', false);
        if (!$eigene && !$briefe && !$this->get('invoice_inbox', 'enabled', false)) {
            self::fehler('Für die Ablage der Rechnungs-PDF muss der Rechnungseingang an sein oder invoice_export.app_invoices = true gelten.');
        }
        // Ziel ist ein Netzwerkspeicher der Basis (Verbindung „ablage“); dessen Zugangsdaten kennt nur die Basis.
        $ziel = $this->get('invoice_export', 'ziel', '');
        if (!is_string($ziel) || preg_match('/^[a-z][a-z0-9-]{1,30}$/D', $ziel) !== 1) {
            self::fehler('Für die Ablage zuerst unter Einrichtung → Verbindungen → Netzwerkspeicher einen Netzwerkspeicher einrichten und hier als Ziel wählen.');
        }
        $ordner = $this->get('invoice_export', 'directory', '');
        $ordnerOk = is_string($ordner) && preg_match('~^[A-Za-z0-9 _.{}/-]{0,200}$~D', $ordner) === 1
            && !preg_match('~(^|/)\.\.?(/|$)~', $ordner);
        if (!$ordnerOk) self::fehler('invoice_export.directory: erlaubt sind Buchstaben, Ziffern, Leerzeichen, _ . - / und die Platzhalter {jahr} und {monat}.');
        if (!in_array($this->get('invoice_export', 'when', 'paid'), ['paid', 'received'], true)) self::fehler('invoice_export.when: erlaubt sind paid und received.');
    }

    private function pruefeMail(): void {
        if (!$this->schalter('mail', 'enabled', false)) return;
        if ($this->get('mail', 'art', 'smtp') === 'gmail') {
            foreach (['client_id', 'client_secret', 'refresh_token'] as $schluessel) {
                $wert = $this->get('mail', $schluessel, '');
                if (!is_string($wert) || $wert === '' || preg_match('/[\x00-\x1f]/', $wert)) self::fehler("Die Gmail-Verbindung ist unvollständig ($schluessel).");
            }
            if (!filter_var($this->get('mail', 'from_address'), FILTER_VALIDATE_EMAIL)) self::fehler('Die Absenderadresse für Gmail ist ungültig.');
            return;
        }
        $host = $this->get('mail', 'host');
        if (!is_string($host) || !preg_match('/^[A-Za-z0-9.-]+$/D', $host)) self::fehler('Der Name des SMTP-Servers ist ungültig.');
        if (!self::ganzzahlIn($this->get('mail', 'port'), 1, 65535)) self::fehler('Der SMTP-Port ist ungültig.');
        if (!in_array($this->get('mail', 'encryption'), ['starttls', 'smtps'], true)) self::fehler('Als SMTP-Verschlüsselung sind starttls und smtps erlaubt.');
        foreach (['from_address', 'from_name', 'username', 'password'] as $schluessel) {
            $wert = $this->get('mail', $schluessel, '');
            if (!is_string($wert) || preg_match('/[\r\n]/', $wert)) self::fehler("SMTP-Angabe ungültig: $schluessel");
        }
        if (!filter_var($this->get('mail', 'from_address'), FILTER_VALIDATE_EMAIL)) self::fehler('Die SMTP-Absenderadresse ist ungültig.');
        if ($this->get('mail', 'username', '') !== '' && $this->get('mail', 'password', '') === '') self::fehler('Zum SMTP-Benutzer fehlt das Passwort.');
    }

    // ---- TOML -----------------------------------------------------------

    /**
     * Liest nur den kleinen TOML-Ausschnitt, den die Kasse braucht: [tabelle], schluessel = wert
     * mit "Text", 'Text', true/false, nicht negativen Ganzzahlen und einzeiligen Listen aus Texten.
     * Alles andere führt zu einem Fehler statt zu einer stillen Fehldeutung.
     */
    public static function parse(string $text): array {
        $daten = [];
        $tabelle = null;
        $nummer = 0;
        foreach (preg_split('/\R/u', $text) as $roh) {
            $nummer++;
            $zeile = trim(self::ohneKommentar($roh));
            if ($zeile === '') continue;

            if (preg_match('/^\[([a-z][a-z0-9_]*)\]$/D', $zeile, $kopf)) {
                $tabelle = $kopf[1];
                if (array_key_exists($tabelle, $daten)) self::fehler('TOML: Die Tabelle [' . $tabelle . '] steht doppelt.');
                $daten[$tabelle] = [];
                continue;
            }
            $treffer = [];
            $gueltig = $tabelle !== null && preg_match('/^([a-z][a-z0-9_]*)\s*=\s*(.+)$/D', $zeile, $treffer) === 1
                && !array_key_exists($treffer[1], $daten[$tabelle]);
            if (!$gueltig) self::fehler("TOML: Zeile $nummer ist ungültig.");

            $wert = self::wert(trim($treffer[2]));
            if (is_string($wert) && preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $wert)) self::fehler('TOML: Steuerzeichen sind nicht erlaubt.');
            $daten[$tabelle][$treffer[1]] = $wert;
        }
        return $daten;
    }

    private static function wert(string $text): bool|int|string|array {
        if ($text === 'true' || $text === 'false') return $text === 'true';
        if (preg_match('/^(0|[1-9][0-9]*)$/D', $text)) {
            $zahl = filter_var($text, FILTER_VALIDATE_INT);
            if ($zahl === false) self::fehler('TOML: Die Ganzzahl ist zu groß.');
            return $zahl;
        }
        if ($text[0] === '[') {
            // Einzeilige Listen aus "Texten" sind gleichzeitig JSON; mehr erlaubt die Kasse nicht.
            $liste = json_decode($text, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($liste) || !array_is_list($liste) || count(array_filter($liste, 'is_string')) !== count($liste)) {
                self::fehler('TOML: Erwartet wird eine Liste aus Texten.');
            }
            return $liste;
        }
        if (preg_match("/^'([^']*)'$/D", $text, $woertlich)) return $woertlich[1];
        // "Text" mit Escapes: entspricht einem JSON-String.
        $zeichenkette = json_decode($text, true, 16, JSON_THROW_ON_ERROR);
        if (!is_string($zeichenkette)) self::fehler('TOML: Erwartet wird ein Text.');
        return $zeichenkette;
    }

    /** Schneidet einen #-Kommentar ab, der nicht in Anführungszeichen steht. */
    private static function ohneKommentar(string $zeile): string {
        $offen = null;
        $laenge = strlen($zeile);
        for ($i = 0; $i < $laenge; $i++) {
            $zeichen = $zeile[$i];
            if ($offen === null) {
                if ($zeichen === '#') return substr($zeile, 0, $i);
                if ($zeichen === '"' || $zeichen === "'") $offen = $zeichen;
                continue;
            }
            if ($offen === '"' && $zeichen === '\\') {
                $i++; // nächstes Zeichen ist maskiert
                continue;
            }
            if ($zeichen === $offen) $offen = null;
        }
        return $zeile;
    }
}
