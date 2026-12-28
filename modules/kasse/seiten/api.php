<?php
declare(strict_types=1);
// JSON-Schnittstelle der Kasse: nur mit Anmeldung von Praxisherz und dem Recht „kassieren“ (Ausnahmen: Vorgänge-Liste und
// Storno mit ihren eigenen Rechten). Den Start aus T2med nimmt seiten/starter.php entgegen (POST /starter/kasse).
//
// Aufbau: Aktionen ohne Besuch (Startseite, Vorgänge, Eingang, Einlösen eines Startcodes) stehen in $ohneBesuch.
// Alle übrigen gehören zu einem geöffneten Besuch und verlangen zusätzlich die Marke des Browser-Cookies „ks_browser“.
use PraxisherzKasse\{App, AuditLog, InboxOverview, Module, Problem, Suite, Vorgaenge};

require_once __DIR__ . '/json-rahmen.php';

ks_json_antworten(static function (): array {
    ks_json_nur_post();
    ks_require_same_site();
    $eingabe = ks_json_koerper(32768);
    $app = ks_app();
    $aktion = App::string($eingabe, 'action', 32);
    $herkunft = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($herkunft !== '' && $herkunft !== rtrim((string)$app->config->get('app', 'base_url'), '/')) throw new Problem('Unzulässiger Ursprung.', 403);

    // Rechte: „kassieren“ reicht immer; die Vorgänge-Liste geht auch mit einem ihrer Zusatzrechte, Storno mit „storno“
    // (ohne „storno“ nur noch offene Überweisungen, das prüft App::storno in der Transaktion).
    $einesVon = static fn(array $rechte): bool => (bool)array_filter($rechte, static fn(string $r): bool => Suite::can($r));
    $erlaubt = Suite::can('kassieren')
        || (in_array($aktion, ['vorgaenge', 'vorgaenge_buchen', 'vorgaenge_done', 'vorgaenge_post'], true) && $einesVon(['export', 'paid', 'periods', 'storno']))
        || (in_array($aktion, ['brief_senden', 'brief_verwerfen'], true) && Suite::can('letter'))
        || (in_array($aktion, ['storno', 'storno_print'], true) && Suite::can('storno'));
    if (!$erlaubt && $aktion === 'storno') throw new Problem('Zum Stornieren fehlt das Recht: Offene Überweisungen storniert, wer kassieren darf, bezahlte Rechnungen nur, wer das Recht „Rechnungen stornieren“ hat. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).', 403);
    if (!$erlaubt) throw new Problem('Für die Kasse fehlt das Recht „Kartenzahlung und Barzahlung aus T2med“. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).', 403);
    // Bis auf das reine Abfragen des Zustands braucht jede Aktion die Marke von Praxisherz (meta praxisherz-csrf der Seite).
    if ($aktion !== 'state' && !Suite::modul()->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) throw new Problem('Sitzung abgelaufen. Bitte Seite neu laden.', 403);

    $text = static fn(string $feld, int $laenge = 32): string => App::string($eingabe, $feld, $laenge);
    // Die Startlinks des Servers zeigen auf „/#launch=…“; im Modul gehören sie unter /kasse/ (bzw. /kasse/kassieren).
    $link = static function (array $antwort, string $seite = '') {
        $antwort['url'] = str_replace('/#launch=', ks_url($seite . '#launch='), $antwort['url']);
        return $antwort;
    };
    $vorgaenge = static fn(): Vorgaenge => new Vorgaenge($app->db, $app->config);
    $recht = static function (string $name, string $meldung): void { if (!Suite::can($name)) throw new Problem($meldung, 403); };

    $rechte = static function (): array {
        $aus = [];
        foreach (['kassieren', 'export', 'paid', 'periods', 'storno', 'letter'] as $name) $aus[$name] = Suite::can($name);
        return $aus;
    };

    $ohneBesuch = [
        // Nur im Testbetrieb (SumUp und T2med im Testmodus): Testpatient ohne T2med öffnen.
        'demo' => static function () use ($app, $link): array {
            $test = $app->config->get('sumup', 'mode') === 'mock' && $app->config->get('fhir', 'mode') === 'mock';
            if (!$test) throw new Problem('Testpatient nur im Testmodus.', 403);
            return $link($app->launch(['context_id' => 'demo', 'oauth_token' => '', 'fhir_base_url' => '']));
        },
        'manual' => static fn(): array => $link($app->manualStart($eingabe)),
        // Patient aus einem anderen Modul (z. B. Signatur nach einem Aufruf aus T2med) mit dessen T2med-Zugang.
        // „von“ = abgebendes Modul (Vorgabe Signatur, frühere Stände schicken es nicht mit); Ordner = gemeinsamer Austauschordner.
        'uebergabe_einloesen' => static function () use ($app, $link, $text): array {
            $von = $text('von', 32);
            if ($von === '' || $von === 'signatur') $ordner = (string)($GLOBALS['KS_TEST_AUSTAUSCH'] ?? '/var/spool/praxisherz/austausch/kasse_signatur');
            elseif (class_exists('PraxisherzUebergabe') && in_array($von, \PraxisherzUebergabe::MODULE, true) && $von !== 'kasse') $ordner = \PraxisherzUebergabe::ordner('kasse', $von);
            else throw new Problem('Unbekannte Übergabe.', 422);
            return $link($app->uebergabeEinloesen($text('code'), $ordner));
        },
        // Patient dieses Tabs an ein anderes Modul weitergeben (z. B. Fragebogen): nur ein Besuch dieses Browsers mit T2med-Zugang.
        'patient_uebergabe' => static function () use ($app, $text): array {
            $besuch = $app->visit($app->browser(isset($_COOKIE['ks_browser']) ? (string)$_COOKIE['ks_browser'] : null), $text('visit_id'));
            return ['code' => $app->uebergabeAn($besuch, $text('ziel', 32))];
        },
        // Freie Eingabe: unterschriebene Verträge (Signatur, Fragebogen) zum eingetragenen Patienten; die Angaben kommen im Körper, nie in der Adresse.
        'vertraege_fuer' => static fn(): array => $app->vertraegeFuer($eingabe),
        'manual_open' => static fn(): array => $link($app->manualOpen()),
        'inbox_visit' => static fn(): array => $link($app->inboxVisit($text('invoice_id')), 'kassieren'),
        // Zusatzwerte zur Blutabnahme: Vorgang zu einem Termin des Kalenders
        'labor_visit' => static fn(): array => $link($app->laborVisit($text('kennung')), 'kassieren'),
        'inbox_tag' => static fn(): array => $app->inboxTag($text('invoice_id'), $text('tag', 12), (bool)($eingabe['on'] ?? false)),
        // „Bezahlt laut T2med“ zurücknehmen: ein Klick, danach hakt der Abgleich diese Rechnung nicht wieder von selbst ab.
        't2med_doch_offen' => static fn(): array => (new \PraxisherzKasse\T2medBezahlt($app->db, $app->config))->dochOffen($text('invoice_id'), Suite::modul()->benutzer()),
        'day_stats' => static fn(): array => $app->dayStats(),
        // Rote Zahl am Zahnrad: offene Pflichtpunkte und Fehler des Einrichtungs-Überblicks (nur für Admins: Nur sie können sie erledigen).
        'setup_count' => static function () use ($app): array {
            $offen = 0; $rot = 0;
            foreach (Suite::isAdmin() ? Module::overview($app->config) : [] as $punkt) {
                $zustand = $punkt['state'] ?? '';
                if ($zustand === 'error') { $rot++; $offen++; }
                elseif ($zustand === 'open' && empty($punkt['optional'])) $offen++;
            }
            return ['count' => $offen, 'red' => $rot];
        },
        'vorgaenge' => static function () use ($text, $vorgaenge, $recht, $rechte): array {
            $art = $text('art', 8);
            if ($art === 'monat' || $art === 'jahr') $recht('periods', 'Für die Monats- und Jahresansicht fehlt das Recht „Monats- und Jahresansicht der Vorgänge“.');
            $liste = $vorgaenge()->list($art, $text('date', 10));
            if (Suite::can('paid') && $vorgaenge()->buchenAn()) $liste['zahl'] = $vorgaenge()->buchenZahl();      // Zahl am Reiter „Noch in T2med buchen“
            return $liste + ['rights' => $rechte()];
        },
        // „Noch in T2med buchen“: bezahlte T2med-Rechnungen ohne Haken über alle Tage (kein Umsatz, keine offenen Überweisungen).
        'vorgaenge_buchen' => static function () use ($vorgaenge, $recht, $rechte): array {
            $recht('paid', 'Dafür fehlt das Recht „T2med-Rechnungen in den Vorgängen abhaken“.');
            return $vorgaenge()->buchen() + ['rights' => $rechte()];
        },
        // „Geld ist da“: Geldeingang einer offenen Überweisung ohne eigenen Besuch (Recht „kassieren“ wie beim Bestätigen in der Kassenansicht, oben geprüft).
        'geldeingang' => static fn(): array => $app->geldeingang($text('payment_id'), App::string($eingabe, 'datum', 10, false), Suite::modul()->benutzer()),
        'vorgaenge_post' => static function () use ($app, $text, $recht): array {
            $recht('letter', 'Zum Versand per Post fehlt das Recht „Rechnungen per Post (Letterxpress) senden“. Bitte den Admin fragen.');
            return $app->vorgangPost($text('invoice_id'), (int)($eingabe['wartete'] ?? 0));
        },
        // Briefe aus dem Drucker „vBriefversand“: erst nach diesem Klick geht der Brief hinaus (je Aufruf einer).
        'brief_senden' => static function () use ($app, $text, $recht): array {
            $recht('letter', 'Zum Verschicken von Briefen fehlt das Recht „Rechnungen per Post oder E-Mail versenden“. Bitte den Admin fragen.');
            return $app->briefSenden($text('invoice_id'));
        },
        'brief_verwerfen' => static function () use ($app, $text, $recht): array {
            $recht('letter', 'Zum Verwerfen von Briefen fehlt das Recht „Rechnungen per Post oder E-Mail versenden“. Bitte den Admin fragen.');
            return $app->briefVerwerfen($text('invoice_id'));
        },
        'vorgaenge_done' => static function () use ($eingabe, $vorgaenge, $recht): array {
            $recht('paid', 'Zum Abhaken fehlt das Recht „T2med-Rechnungen in den Vorgängen abhaken“.');
            if (!is_array($eingabe['ids'] ?? null)) throw new Problem('Ungültige Auswahl.', 422);
            $geaendert = [];
            $zahl = $vorgaenge()->markDone($eingabe['ids'], (bool)($eingabe['done'] ?? false), $geaendert, Suite::modul()->benutzer());
            return ['count' => $zahl, 'ids' => $geaendert];
        },
        'inbox_delete' => static function () use ($app, $text, $recht): array {
            $recht('inbox', 'Zum Löschen fehlt das Recht „Rechnungseingang, Nachbearbeitung und Löschen von Rechnungen“.');
            InboxOverview::delete($app->db, $text('invoice_id'));
            return ['ok' => true];
        },
        // Rechnungsversand: Versandweg je Patient lesen/merken, markierte Rechnungen nach diesen Angaben versenden.
        'versand_wahl' => static fn(): array => $app->versandWahl($text('invoice_id')) + ['stand' => $app->versandStand()],
        'versand_merken' => static fn(): array => $app->versandMerken($text('invoice_id'), $eingabe),
        'versand_senden' => static function () use ($app, $eingabe, $recht): array {
            $recht('letter', 'Zum Sammelversand fehlt das Recht „Rechnungen per Post oder E-Mail versenden“. Bitte den Admin fragen.');
            if (!is_array($eingabe['ids'] ?? null)) throw new Problem('Ungültige Auswahl.', 422);
            return $app->versandSenden($eingabe['ids'], ($eingabe['muendlich'] ?? false) === true, (int)($eingabe['wartete'] ?? 0));
        },
        'processed' => static fn(): array => ['items' => $app->processed(7), 'now' => time(), 'heute' => (new DateTimeImmutable('now', new DateTimeZone($app->config->get('app', 'timezone'))))->format('Y-m-d'), 'rights' => ['storno' => Suite::can('storno')],
            'bondrucker' => (bool)$app->config->get('printing', 'enabled', false)],
        // Bezahlte Rechnungen nur mit dem Recht „storno“; eine noch offene Überweisung auch, wer kassieren darf (Startseite, Vorgänge und Kassenansicht gleich).
        // „offen“ = die Rückfrage nannte sie unbezahlt; entscheidend ist der Stand auf dem Server.
        'storno' => static fn(): array => $app->storno($text('payment_id'), App::string($eingabe, 'note', 400, false), Suite::modul()->benutzer(), Suite::can('storno'), ($eingabe['offen'] ?? false) === true),
        // Stornorechnung auf dem Bondrucker (als PDF: beleg.php?s=…): wer kassieren oder stornieren darf, wie das PDF
        'storno_print' => static fn(): array => $app->stornoPrint($text('storno_id'), $eingabe),
        'open_inbox' => static fn(): array => ['items' => $app->openInbox(), 'now' => time(),
            'letter' => ['enabled' => $app->letterEnabled()], 'versand' => $app->versandStand(), 'rights' => ['inbox' => Suite::can('inbox'), 'letter' => Suite::can('letter'), 'patienten' => Suite::modul()->darfPatienten()]],
        // Startcode gegen den Besuch tauschen; das Cookie „ks_browser“ bindet den Besuch an diesen Browser.
        'exchange' => static function () use ($app, $text): array {
            $antwort = $app->exchange($text('ticket', 64), $_COOKIE['ks_browser'] ?? null);
            $dauer = (int)$app->config->get('app', 'session_hours') * 3600 + PraxisherzKasse\App::NACHLAUF;   // Nachlauf nur für den Akteneintrag bezahlter Rechnungen (App::visit)
            setcookie('ks_browser', $antwort['cookie'], ['expires' => time() + $dauer, 'path' => Suite::base() . '/',
                'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
            unset($antwort['cookie']);
            return $antwort;
        },
    ];
    if (isset($ohneBesuch[$aktion])) return $ohneBesuch[$aktion]();

    $browser = $app->browser(isset($_COOKIE['ks_browser']) ? $_COOKIE['ks_browser'] : null);
    $besuch = $app->visit($browser, $text('visit_id'));
    $marke = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($aktion !== 'state' && !hash_equals($browser['csrf'], $marke)) throw new Problem('Sitzungsprüfung fehlgeschlagen. Bitte Seite neu laden.', 403);

    // Aktion → Methode von App, je nachdem, was sie außer dem Besuch bekommt.
    $mitZahlung = ['confirm_transfer' => 'confirmTransfer', 'invoice_export' => 'invoiceExport', 'status' => 'poll',
        'discard' => 'discard', 'reader_status' => 'readerAction', 'receipt_share' => 'receiptShare', 'receipt_recipient' => 'receiptRecipient'];
    $mitEingabe = ['start' => 'start', 'start_invoice' => 'startInvoice', 'switch_method' => 'switchMethod', 'invoice_letter' => 'invoiceLetter', 'invoice_email' => 'invoiceEmail', 'kontakt_fremd' => 'kontaktFremd',
        'invoice_later' => 'invoiceLater', 'invoice_print' => 'invoicePrint', 'rechnung_vorab' => 'rechnungVorab', 'vertrag_ungueltig' => 'vertragUngueltig', 'labor_vertrag' => 'laborVertrag', 'labor_papier' => 'laborPapier',
        'receipt_email' => 'receiptEmail', 'receipt_email_merken' => 'receiptEmailMerken', 'receipt_print' => 'receiptPrint'];
    $nurBesuch = ['patient_kontakt' => 'patientKontakt', 'signatur_offen' => 'signaturOffen'];
    // Pflege des Leistungskatalogs und Testschalter: Antwort nur „ok“.
    $pflege = ['service_save' => ['saveService', null], 'group_save' => ['saveGroup', null], 'mock' => ['mock', null],
        'service_delete' => ['deleteService', 'id'], 'group_delete' => ['deleteGroup', 'id']];

    if (isset($mitZahlung[$aktion])) return $app->{$mitZahlung[$aktion]}($besuch, $text('payment_id'));
    if (isset($mitEingabe[$aktion])) return $app->{$mitEingabe[$aktion]}($besuch, $eingabe);
    if (isset($nurBesuch[$aktion])) return $app->{$nurBesuch[$aktion]}($besuch);
    if (isset($pflege[$aktion])) {
        // Leistungen und Preise ändert nur, wer das Recht dafür hat (wie auf der Seite „Leistungen“); „kassieren“ allein reicht nicht.
        if ($aktion !== 'mock') {
            if (!Suite::can('catalog')) throw new Problem('Für das Bearbeiten der Leistungen fehlt das Recht „Leistungen und GOÄ-Positionen bearbeiten“. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).', 403);
            (new AuditLog((string)$app->config->get('app', 'state_dir')))->write('katalog_' . $aktion, Suite::modul()->benutzer());
        }
        [$methode, $feld] = $pflege[$aktion];
        $app->{$methode}($besuch, $feld === null ? $eingabe : $text($feld));
        return ['ok' => true];
    }
    return match ($aktion) {
        'state' => $app->state($besuch, $browser) + ['katalog' => Suite::can('catalog'), 'nicht_bezahlt' => Suite::can('storno'), 'storno' => Suite::can('storno')],
        // Laufende Kartenzahlung abbrechen oder offene Überweisung beenden; eine ausgestellte Rechnung bekommt dabei ihren Storno (Grund freiwillig).
        'cancel' => $app->cancel($besuch, $text('payment_id'), App::string($eingabe, 'note', 400, false), Suite::modul()->benutzer(), Suite::can('storno')),
        'reader_cancel' => $app->readerAction($besuch, $text('payment_id'), true),
        // Ungeklärte Kartenzahlung von Hand beenden („Am Terminal geprüft: nicht bezahlt“): nur mit dem Recht zum Stornieren, mit Protokoll.
        'karte_nicht_bezahlt' => (static function () use ($app, $besuch, $text, $recht): array {
            $recht('storno', 'Zum Vermerk „nicht bezahlt“ fehlt das Recht „Rechnungen stornieren“. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).');
            return $app->nichtBezahlt($besuch, $text('payment_id'), Suite::modul()->benutzer());
        })(),
        'document' => $app->document($besuch, $text('payment_id'), ($eingabe['bestaetigt'] ?? false) === true, steht: ($eingabe['steht'] ?? false) === true),
        default => throw new Problem('Unbekannte Aktion.', 404),   // auch Tippfehler im Skript
    };
}, JSON_UNESCAPED_UNICODE, 'praxisherz-kasse',
    'Der Vorgang konnte nicht verarbeitet werden. Bitte erneut laden; ein angelegter Zahlungsversuch bleibt erhalten.');
