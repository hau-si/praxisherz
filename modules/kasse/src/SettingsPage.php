<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * JSON-Aktionen der Einstellungsseite. Angemeldet wird über Praxisherz: Admins des Moduls dürfen alles,
 * Mitarbeiter nur die Bereiche ihrer Rechte (module.toml [[rights]]). Heikle Änderungen verlangen eine
 * Bestätigung mit Passwort und OTP bzw. Passkey in den letzten 24 Stunden (Seite /bestaetigen der Basis).
 */
final class SettingsPage {
    private Database $db;
    private AuditLog $audit;

    /** Rechte der Mitarbeiter und die Aktionen, die sie erlauben. */
    public const RIGHTS = [
        'inbox' => ['Rechnungseingang ansehen, nicht erkannte Rechnungen nachbearbeiten, Rechnungen löschen', ['inbox_overview', 'inbox_delete', 'inbox_delete_many', 'inbox_clear', 'inbox_review', 'inbox_review_page', 'inbox_review_apply', 'inbox_review_drop',
            'vorlage_bereich', 'vorlage_probe', 'vorlage_speichern', 'vorlage_loeschen']],
        'letter' => ['Rechnungen per Post (Letterxpress) senden', ['inbox_overview', 'inbox_letter', 'inbox_letter_many']],
        'catalog' => ['Leistungen und GOÄ-Positionen bearbeiten', ['catalog', 'catalog_service_save', 'catalog_service_delete', 'catalog_group_save', 'catalog_group_delete', 'labor', 'labor_aendern']],
    ];
    /** Aktionen, die eine frische Bestätigung (Passwort + OTP bzw. Passkey) brauchen. */
    private const CONFIRM = ['save'];
    public const CONFIRM_ERROR = 'Bitte zuerst mit Passwort und Code bestätigen.';

    public function __construct(private Config $base, private ?HttpClient $http = null) {
        $this->db = new Database($base->get('app', 'state_dir'));
        $this->db->migrate();
        $this->audit = new AuditLog($base->get('app', 'state_dir'));
    }

    private function who(): string { return (string)preg_replace('/[^A-Za-z0-9_.-]/', '', Suite::modul()->benutzer()); }

    /** $csrf: Kopfzeile X-Praxisherz-Csrf bzw. X-CSRF-Token des Browsers (Marke von Praxisherz für dieses Modul). */
    public function handle(string $action, array $input, ?string $csrf): array {
        $k = Suite::modul();
        if ($k->benutzer() === '') throw new Problem('Bitte über Praxisherz anmelden.', 401);
        $admin = Suite::isAdmin();
        $rights = Suite::rights();
        if ($action === 'status') return ['logged_in' => true, 'csrf' => $k->csrf(), 'role' => $admin ? 'admin' : 'staff', 'user' => $k->name() ?: $k->benutzer()];
        if (!in_array($action, ['get', 'audit', 'inbox_overview', 'catalog', 'buchhaltung'], true) && !$k->csrfGueltig($csrf)) throw new Problem('Sitzung abgelaufen. Bitte Seite neu laden.', 403);
        $staff = !$admin;
        if ($staff) $this->requireStaffRight($action, $rights);
        if (!$staff && in_array($action, self::CONFIRM, true) && !$k->frischBestaetigt()) {
            throw new Problem(self::CONFIRM_ERROR, 403);
        }
        // Alles, was etwas verändert, im Protokoll festhalten (ohne Werte).
        if (!in_array($action, ['get', 'status', 'audit', 'inbox_overview', 'catalog', 'labor', 'test', 'buchhaltung', 'buchhaltung_kategorien'], true)) {
            $this->audit->write($action, $this->who() . ($action === 'save' ? ' ' . App::string($input, 'section', 40) : '') . ($action === 'labor_aendern' ? ' ' . App::string($input, 'was', 20) : ''));
        }
        $result = match ($action) {
            'get' => $staff ? $this->staffView($rights) : $this->view(),
            'inbox_overview' => InboxOverview::build($this->db, $this->config()),
            'inbox_clear' => (function () { (new InboxLog($this->config()->get('app', 'state_dir')))->clear(); return InboxOverview::build($this->db, $this->config()) + ['message' => 'Liste der abgelehnten Drucke geleert.']; })(),
            'audit' => ['lines' => $this->audit->recent(40)],
            'save' => $this->save(App::string($input, 'section', 40), is_array($input['values'] ?? null) ? $input['values'] : []),
            'test' => ['message' => $this->test(App::string($input, 'kind', 40))],
            'buchhaltung' => $this->buchhaltung((int)($input['jahr'] ?? 0)),
            'buchhaltung_erzeugen' => $this->buchhaltungErzeugen(App::string($input, 'monat', 7)),
            'buchhaltung_erneut' => $this->buchhaltungErneut(App::string($input, 'monat', 7, false)),
            'buchhaltung_unklar' => $this->buchhaltungUnklar(App::string($input, 'posten', 34), ($input['vorhanden'] ?? null) === true),
            'buchhaltung_kategorien' => $this->lexware(fn(Lexware $l) => ['kategorien' => $l->kategorien()]),
            'inbox_review' => $this->reviewOpen(App::string($input, 'id', 32)),
            'inbox_review_page' => ['image' => InvoiceReview::page($this->rejectedPdf(App::string($input, 'id', 32)), (int)($input['page'] ?? 1))],
            'inbox_review_apply' => $this->reviewApply($input),
            'inbox_review_drop' => $this->reviewDrop(App::string($input, 'id', 32)),
            'vorlage_bereich' => ['auswahl' => Rechnungsvorlagen::auswahl($this->rejectedPdf(App::string($input, 'id', 32)), (int)($input['page'] ?? 1),
                (float)($input['x0'] ?? 0), (float)($input['y0'] ?? 0), (float)($input['x1'] ?? 0), (float)($input['y1'] ?? 0), $this->log()->ordner())],
            'vorlage_probe' => $this->vorlageProbe($input),
            'vorlage_speichern' => $this->vorlageSpeichern($input),
            'vorlage_loeschen' => (function () use ($input) { (new Rechnungsvorlagen($this->db))->loeschen(App::string($input, 'id', 16));
                return InboxOverview::build($this->db, $this->config()) + ['message' => 'Rechnungsvorlage gelöscht.']; })(),
            'inbox_delete' => $this->inboxDelete($input),
            'inbox_letter' => $this->inboxLetter($input),
            'inbox_letter_many' => $this->inboxMany($input, 'letter'),
            'inbox_delete_many' => $this->inboxMany($input, 'delete'),
            'catalog' => $this->catalog()->overview(),
            'catalog_service_save' => $this->catalogChange(fn(Catalog $c) => $c->saveService($input), 'Leistung gespeichert.'),
            'catalog_service_delete' => $this->catalogChange(fn(Catalog $c) => $c->deleteService(App::string($input, 'id', 32)), 'Leistung gelöscht. Frühere Zahlungen behalten ihre Angaben.'),
            'catalog_group_save' => $this->catalogChange(fn(Catalog $c) => $c->saveGroup($input), 'Kombination gespeichert.'),
            'catalog_group_delete' => $this->catalogChange(fn(Catalog $c) => $c->deleteGroup(App::string($input, 'id', 32)), 'Kombination gelöscht. Die Einzelleistungen bleiben erhalten.'),
            'labor' => (new Laborpakete($this->db))->lesen($input),
            'labor_aendern' => (new Laborpakete($this->db))->handeln($input),
            default => throw new Problem('Unbekannte Aktion.', 404),
        };
        // Ohne das Recht „per Post“ blendet der Rechnungseingang die Versand-Schaltflächen aus.
        if ($staff && isset($result['letter_enabled']) && !in_array('letter', $rights, true)) $result['letter_enabled'] = false;
        return $result;
    }

    private function requireStaffRight(string $action, array $rights): void {
        if (in_array($action, ['get'], true)) return;
        foreach ($rights as $right) if (in_array($action, self::RIGHTS[$right][1] ?? [], true)) return;
        $this->audit->write('verweigert', $action . ' ' . $this->who());
        throw new Problem('Dafür fehlt das Recht. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).', 403);
    }

    /** Mitarbeiter sehen nur Modus, Version und die freigegebenen Bereiche – keine Einstellungen, Schlüssel oder Zugangsdaten. */
    private function staffView(array $rights): array {
        $config = $this->config();
        return ['role' => 'staff', 'rights' => $rights, 'mode' => $config->get('sumup', 'mode'), 'fhir_mode' => $config->get('fhir', 'mode'),
            'version' => Module::version()];
    }

    private function config(): Config { return Settings::effective($this->base); }

    private function view(): array {
        $config = $this->config();
        $tools = [];
        foreach (['pdftotext' => '/usr/bin/pdftotext', 'lp' => '/usr/bin/lp', 'rsvg-convert' => '/usr/bin/rsvg-convert', 'qpdf' => '/usr/bin/qpdf'] as $name => $path) $tools[$name] = is_executable($path);
        $broken = Settings::read($this->base) && $config === $this->base;
        $abschnitte = Settings::view($config);
        return ['sections' => $abschnitte, 'tools' => $tools + ['gd' => extension_loaded('gd')],
            'base_url' => $config->get('app', 'base_url'), 'base' => Suite::base(), 'version' => Module::version(),
            'mode' => $config->get('sumup', 'mode'), 'fhir_mode' => $config->get('fhir', 'mode'),
            'connections' => ['t2med' => Suite::connected('t2med'), 'gdt' => Suite::gdt(), 'texte' => Suite::modul()->darfTexte(), 'ohne_aufruf' => Suite::ohneAufruf(), 'mail' => Suite::connected('mail'), 'ablage' => Suite::connected('ablage')],
            'quellen' => ['fhir' => Suite::modul()->akteQuellen(), 'invoice_inbox' => \PraxisherzModul::quellen(['datei', 'sicherung'], 'Quelle', 'Rechnungen als Druck auf „vKasse“, „in T2med bezahlt“ aus der Sicherung')],
            'warning' => $broken ? 'Gespeicherte Einstellungen passen nicht zur aktuellen Version und werden ignoriert. Bitte die Bereiche prüfen und neu speichern.' : null,
            'aufrufzeiten' => (new Aufrufzeiten($config->get('app', 'state_dir')))->liste(),
            'invoice_printer' => Module::invoicePrinter($config), 'letter_printer' => Module::letterPrinter($config), 'setup' => Module::overview($config)];
    }

    private function save(string $section, array $values): array {
        $config = Settings::save($this->db, $this->base, $section, $values);
        Module::refreshOverview($config);
        $message = 'Gespeichert. Gilt ab sofort für alle Arbeitsplätze.';
        if ($section === 'buchhaltung') {
            (new Buchhaltung($this->db, $config))->beginnMerken(time());
            if ($config->get('buchhaltung', 'lexware', false)) $message .= ' Ab jetzt gehen neue Zahlungen innerhalb einer Minute an Lexware Office.';
            if ($config->get('buchhaltung', 'datev', false)) $message .= ' Die DATEV-Datei für diesen Monat entsteht am 1. des nächsten Monats; frühere Monate über die Monatskacheln.';
        }
        if ($section === 'invoice_inbox' && $config->get('invoice_inbox', 'enabled', false)) $message .= ' Der Drucker „vKasse“ steht in Praxisherz bereit (Einrichtung → Drucker); auf den Windows-PCs richtet ihn der Praxisherz-Agent ein.';
        return $this->view() + ['message' => $message];
    }

    private function test(string $kind): string {
        $config = $this->config();
        $mock = $config->get('sumup', 'mode') !== 'live';
        switch ($kind) {
            case 'sumup':
                return (new SumUpClient($config, $this->http ?? new HttpClient()))->check();
            case 'receipt_printer':
                if (!$config->get('printing', 'enabled', false)) throw new Problem('Der Bondrucker ist nicht eingeschaltet. Bitte zuerst einschalten und speichern.', 409);
                // ESC/POS-Text: Initialisieren, Text, Vorschub, Schnitt.
                (new ReceiptPrinter($config))->send("\x1b@Praxisherz Kasse Testdruck\n" . date('d.m.Y H:i') . "\n\n\n\n\x1dVB\x00");
                return 'Testbon an den Bondrucker übergeben.';
            case 'office_printer':
                $office = new OfficePrinter($config);
                if (!$office->enabled()) throw new Problem('Der Praxisdrucker ist nicht eingeschaltet. Bitte zuerst einschalten und speichern.', 409);
                $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="210mm" height="297mm" viewBox="0 0 210 297"><rect width="210" height="297" fill="white"/>'
                    . '<text x="20" y="30" font-family="DejaVu Sans" font-size="8">Praxisherz Kasse Testseite</text><text x="20" y="42" font-family="DejaVu Sans" font-size="4">' . date('d.m.Y H:i') . '</text></svg>';
                return 'Testseite übergeben: Auftrag ' . $office->send(ReceiptPdf::convert($svg), 'Praxisherz Kasse Testseite') . '.';
            case 'export':
                return (new InvoiceExport($config))->check();
            case 'lexware':
                return $this->lexware(fn(Lexware $l) => ['message' => $l->pruefen()])['message'];
            case 'letterxpress':
                return (new Letterxpress($config, $this->http ?? new HttpClient(), $this->db))->check();
            default:
                throw new Problem('Unbekannter Test.', 404);
        }
    }

    // ---- Buchhaltung (DATEV und Lexware Office) ----------------------------------------------------------------------

    private function buch(): Buchhaltung {
        $config = $this->config();
        return new Buchhaltung($this->db, $config, static function (string $k) use ($config): ?string { return (new App($config))->buchhaltungPdf($k); });
    }
    /** Monatskacheln eines Jahres und Stand der Übertragungen. */
    private function buchhaltung(int $jahr): array {
        $b = $this->buch(); $jetzt = time();
        $jahre = $b->jahre($jetzt);
        if (!in_array($jahr, $jahre, true)) $jahr = $jahre[0];
        $lex = $this->db->one("SELECT SUM(status IN ('offen','sendet')) AS offen, SUM(status='fehler') AS fehler, SUM(status='pruefen') AS pruefen, MAX(gesendet) AS zuletzt FROM buch_lexware");
        $letzter = $this->db->one('SELECT monat,erstellt,anzahl,art FROM buch_stapel ORDER BY id DESC LIMIT 1');
        return ['jahr' => $jahr, 'jahre' => $jahre, 'monate' => $b->monate($jahr, $jetzt), 'konten' => $b->konten(), 'vorgaben' => Buchhaltung::VORGABEN,
            'datev' => $b->datev(), 'lexware' => $b->lexware(), 'test' => $this->config()->get('sumup', 'mode') === 'mock',
            'lexware_stand' => ['offen' => (int)($lex['offen'] ?? 0), 'fehler' => (int)($lex['fehler'] ?? 0), 'pruefen' => (int)($lex['pruefen'] ?? 0), 'zuletzt' => $lex['zuletzt'] !== null ? (int)$lex['zuletzt'] : null],
            'datev_zuletzt' => $letzter ? ['monat' => $letzter['monat'], 'erstellt' => (int)$letzter['erstellt'], 'anzahl' => (int)$letzter['anzahl'], 'art' => $letzter['art']] : null,
            'ziele' => Suite::targets()];
    }
    private function buchhaltungErzeugen(string $monat): array {
        $b = $this->buch();
        $s = $b->stapelErzeugen($monat, 'hand', time());
        $jahr = (int)substr($monat, 0, 4);
        if (!$s) return $this->buchhaltung($jahr) + ['message' => 'Für diesen Monat ist nichts offen; frühere Dateien lassen sich unten erneut herunterladen.'];
        $ablage = $b->stapel($s['id']);
        $text = 'DATEV-Datei mit ' . $s['anzahl'] . ($s['anzahl'] === 1 ? ' Buchung' : ' Buchungen') . ' erstellt.';
        if ($ablage['ablage'] === 'ok') $text .= ' An den Netzwerkspeicher übergeben.';
        elseif ($ablage['ablage'] === 'fehler') $text .= ' Ablage im Netzwerkspeicher fehlgeschlagen: ' . $ablage['ablage_text'];
        return $this->buchhaltung($jahr) + ['message' => $text, 'stapel' => $s['id']];
    }
    private function buchhaltungErneut(string $monat): array {
        $n = $this->buch()->erneutSenden($monat);
        return $this->buchhaltung($monat !== '' ? (int)substr($monat, 0, 4) : 0) + ['message' => $n ? $n . ' Übertragung(en) an Lexware Office neu eingereiht; sie laufen innerhalb einer Minute.' : 'Keine fehlgeschlagenen Übertragungen.'];
    }
    /** Unklare Übertragung an Lexware Office nach dem Nachsehen erledigen (Beleg vorhanden bzw. erneut senden). */
    private function buchhaltungUnklar(string $posten, bool $vorhanden): array {
        $ok = $this->buch()->unklarErledigen($posten, $vorhanden, time());
        if (!$ok) throw new Problem('Diese Übertragung wartet nicht mehr auf eine Prüfung. Bitte die Seite neu laden.', 409);
        $jahr = (int)($this->db->one('SELECT monat FROM buch_lexware WHERE posten=?', [$posten])['monat'] ?? 0);
        return $this->buchhaltung($jahr) + ['message' => $vorhanden ? 'Als übertragen vermerkt.' : 'Neu eingereiht; die Übertragung läuft innerhalb einer Minute.'];
    }
    private function lexware(callable $aktion): array {
        try { return $aktion(Lexware::ausConfig($this->config(), $this->lexwareSenden)); }
        catch (LexwareFehler $e) { throw new Problem($e->getMessage(), 502); }
    }
    /** Nur für Tests: Ersatz für die Anfragen an Lexware Office. */
    public ?\Closure $lexwareSenden = null;

    private function catalog(): Catalog { return new Catalog($this->db, $this->config()); }
    private function catalogChange(callable $change, string $message): array {
        $catalog = $this->catalog();
        $change($catalog);
        Vertraege::listeSchreiben($this->db);      // Leistungsliste für Signatur und Fragebogen gleich mitziehen
        return $catalog->overview() + ['message' => $message];
    }
    /** Rechnung aus dem Eingang per Post senden (nur mit Admin-Sitzung, CSRF und ausdrücklicher Bestätigung in der Oberfläche). */
    private function inboxLetter(array $input): array {
        $config = $this->config();
        $result = (new Letterxpress($config, $this->http ?? new HttpClient(), $this->db))->send(App::string($input, 'id', 32));
        return InboxOverview::build($this->db, $config) + ['message' => $result['message']];
    }
    /** Mehrere Rechnungen auf einmal senden oder löschen; jede einzeln, Fehler werden gezählt statt abzubrechen. */
    private function inboxMany(array $input, string $what): array {
        $ids = is_array($input['ids'] ?? null) ? array_values(array_unique(array_filter($input['ids'], 'is_string'))) : [];
        if (!$ids) throw new Problem('Keine Rechnung ausgewählt.', 422);
        if (count($ids) > 50) throw new Problem('Bitte höchstens 50 Rechnungen auf einmal auswählen.', 422);
        $config = $this->config();
        $letter = $what === 'letter' ? new Letterxpress($config, $this->http ?? new HttpClient(), $this->db) : null;
        $done = 0; $errors = [];
        foreach ($ids as $id) {
            try {
                if ($letter) $letter->send(App::string(['id' => $id], 'id', 32)); else InboxOverview::delete($this->db, App::string(['id' => $id], 'id', 32));
                $done++;
            } catch (Problem $e) { $errors[] = $e->getMessage(); }
        }
        $errors = array_values(array_unique($errors));
        $verb = $letter ? ($config->get('letterxpress', 'mode', 'test') === 'live' ? 'an Letterxpress übergeben' : 'als Testbrief an Letterxpress übergeben') : 'gelöscht';
        $message = $done . ($done === 1 ? ' Rechnung ' : ' Rechnungen ') . $verb . '.';
        if ($errors) $message .= ' Nicht ausgeführt: ' . (count($ids) - $done) . ' (' . mb_substr(implode(' ', $errors), 0, 300) . ')';
        return InboxOverview::build($this->db, $config) + ['message' => $message];
    }
    private function log(): InboxLog { return new InboxLog($this->config()->get('app', 'state_dir')); }
    private function rejectedPdf(string $id): string {
        $file = $this->log()->pdfPath($id);
        if ($file === null) throw new Problem('Diese Rechnung liegt nicht mehr zur Nachbearbeitung vor' . (($wann = Aufbewahrung::nichtErkannt()) === '' ? '' : ' (' . $wann . ')') . '. Bitte in T2med erneut drucken.', 404);
        return $file;
    }
    /** Bildausschnitte und Vorschläge für eine abgelehnte Rechnung. */
    private function reviewOpen(string $id): array {
        $file = $this->rejectedPdf($id);
        $labels = (new App($this->config(), $this->http))->inboxLabels();
        return ['review' => InvoiceReview::analyze($file, $labels) + ['id' => $id]];
    }
    /** Von Hand eingetragene Werte prüfen, die Rechnung in den Eingang legen und den Eintrag samt PDF entfernen. */
    private function reviewApply(array $input): array {
        $id = App::string($input, 'id', 32);
        $file = $this->rejectedPdf($id);
        $config = $this->config();
        $app = new App($config, $this->http);
        $prefixes = (array)($app->inboxLabels()[T2medInvoice::LABEL_KEYS['prefix']] ?? []);
        $invoice = InvoiceReview::validate($input, (int)$config->get('app', 'max_amount_cents'), $prefixes);
        $result = $app->storeInvoice($invoice, (string)file_get_contents($file));
        $this->log()->remove($id);
        return InboxOverview::build($this->db, $config) + ['message' => 'Rechnung ' . $invoice['number'] . ' übernommen. ' . $result['message']];
    }
    /** Höchstdauer (Sekunden) für Probe und Übernahme beim Speichern; der Server bricht Anfragen nach 120 s ab, Texterkennung ist langsam. */
    private const ZEIT = 45.0;

    /** Abgelehnte Rechnungen mit PDF: Kennung => Pfad (die gewählte zuerst). */
    private function abgelehnte(string $zuerst = ''): array {
        $out = [];
        if ($zuerst !== '') $out[$zuerst] = $this->rejectedPdf($zuerst);
        foreach ($this->log()->recent(30) as $e) {
            $id = (string)($e['id'] ?? '');
            if (!empty($e['pdf']) && !isset($out[$id]) && ($f = $this->log()->pdfPath($id)) !== null) $out[$id] = $f;
        }
        return $out;
    }
    /**
     * Probe einer (noch ungespeicherten) Vorlage: Werte der gewählten Rechnung und wie viele der übrigen nicht erkannten Rechnungen passen.
     * Von den übrigen nur ja/nein (keine fremden Patientendaten).
     */
    private function vorlageProbe(array $input): array {
        $v = Rechnungsvorlagen::pruefen(is_array($input['vorlage'] ?? null) ? $input['vorlage'] : []);
        $id = (string)($input['id'] ?? '');
        $app = new App($this->config(), $this->http);
        T2medInvoice::$ocrCacheOrdner = $this->log()->ordner();
        $r = Rechnungsvorlagen::probe($v, $this->abgelehnte($id), (int)$this->config()->get('app', 'max_amount_cents'), $app->inboxLabels(), self::ZEIT);
        $offen = count(array_filter($r, fn($x) => !empty($x['offen'])));
        $erste = $id !== '' ? ($r[$id] ?? null) : null;
        unset($r[$id]);
        $werte = null;
        if ($erste && $erste['ok']) {
            $w = $erste['werte'];
            $werte = ['number' => $w['number'], 'date' => date('d.m.Y', (int)strtotime($w['invoice_date'])), 'total' => number_format($w['amount_cents'] / 100, 2, ',', '.') . ' €',
                'patient' => $w['patient_name'] . ', ' . date('d.m.Y', (int)strtotime($w['patient_birthdate']))];
        }
        return ['probe' => ['ok' => (bool)($erste['ok'] ?? false), 'fehler' => $erste && !$erste['ok'] ? $erste['fehler'] : '', 'werte' => $werte,
            'weitere' => count($r) - $offen, 'passend' => count(array_filter($r, fn($x) => $x['ok'])), 'nicht_geprueft' => $offen]];
    }
    /** Vorlage speichern; danach alle nicht erkannten Rechnungen erneut lesen und passende in den Eingang übernehmen. */
    private function vorlageSpeichern(array $input): array {
        $vorlagen = new Rechnungsvorlagen($this->db);
        $vorlagen->speichern((is_array($input['vorlage'] ?? null) ? $input['vorlage'] : []) + ['id' => (string)($input['vorlage']['id'] ?? '')]);
        $config = $this->config();
        $app = new App($config, $this->http);
        $uebernommen = 0; $offen = 0;
        T2medInvoice::$ocrCacheOrdner = $this->log()->ordner();
        $ende = microtime(true) + self::ZEIT;
        if ($config->get('invoice_inbox', 'enabled', false)) {
            foreach ($this->abgelehnte() as $rid => $datei) {
                if (microtime(true) > $ende) { $offen++; continue; }   // Rest beim nächsten Speichern oder von Hand
                try {
                    $pdf = (string)file_get_contents($datei);
                    $app->storeInvoice($app->rechnungLesen($pdf), $pdf);
                    $this->log()->remove($rid);
                    $uebernommen++;
                } catch (Problem) {
                    // passt nicht (oder Doppelzahlungsschutz): bleibt zur Nachbearbeitung
                }
            }
        }
        T2medInvoice::$lastText = '';
        return InboxOverview::build($this->db, $config) + ['message' => 'Rechnungsvorlage gespeichert.' . ($uebernommen ? ' ' . $uebernommen . ($uebernommen === 1 ? ' nicht erkannte Rechnung damit übernommen.' : ' nicht erkannte Rechnungen damit übernommen.') : '')
            . ($offen ? ' ' . $offen . ' weitere aus Zeitgründen noch nicht geprüft (bitte erneut speichern).' : '')];
    }
    private function reviewDrop(string $id): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new Problem('Ungültige Auswahl.', 422);
        $this->log()->remove($id);
        return InboxOverview::build($this->db, $this->config()) + ['message' => 'Rechnung aus der Nachbearbeitung entfernt.'];
    }
    private function inboxDelete(array $input): array {
        InboxOverview::delete($this->db, App::string($input, 'id', 32));
        return InboxOverview::build($this->db, $this->config()) + ['message' => 'Rechnung aus dem Eingang gelöscht.'];
    }

}
