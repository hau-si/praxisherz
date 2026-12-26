CREATE TABLE IF NOT EXISTS services (
    id TEXT PRIMARY KEY, label TEXT NOT NULL, price_cents INTEGER NOT NULL CHECK(price_cents > 0),
    active INTEGER NOT NULL DEFAULT 1, updated_at INTEGER NOT NULL,
    goae_code TEXT NOT NULL DEFAULT '', factor TEXT NOT NULL DEFAULT '',
    fee_type TEXT NOT NULL DEFAULT 'standard', on_request INTEGER NOT NULL DEFAULT 0,
    vat INTEGER NOT NULL DEFAULT 0, base_cents INTEGER NOT NULL DEFAULT 0, default_reason TEXT NOT NULL DEFAULT '',
    signature INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS service_groups (
    id TEXT PRIMARY KEY, label TEXT NOT NULL, service_ids_json TEXT NOT NULL,
    active INTEGER NOT NULL DEFAULT 1, updated_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS visits (
    id TEXT PRIMARY KEY, context_id TEXT NOT NULL, patient_id TEXT NOT NULL,
    patient_name TEXT NOT NULL, patient_birthdate TEXT NOT NULL DEFAULT '', patient_address TEXT NOT NULL DEFAULT '[]',
    oauth_cipher TEXT NOT NULL, created_at INTEGER NOT NULL, expires_at INTEGER NOT NULL,
    completed_at INTEGER, mock_document_fail INTEGER NOT NULL DEFAULT 0,
    signatur_offen INTEGER NOT NULL DEFAULT 0, patient_nummer TEXT NOT NULL DEFAULT '', signiert_at INTEGER NOT NULL DEFAULT 0, signiert_fuer TEXT NOT NULL DEFAULT '', platz TEXT NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS visits_context ON visits(context_id, patient_id);
CREATE TABLE IF NOT EXISTS launch_tickets (
    hash TEXT PRIMARY KEY, visit_id TEXT NOT NULL REFERENCES visits(id), expires_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS browsers (
    hash TEXT PRIMARY KEY, csrf TEXT NOT NULL, expires_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS visit_access (
    browser_hash TEXT NOT NULL REFERENCES browsers(hash) ON DELETE CASCADE,
    visit_id TEXT NOT NULL REFERENCES visits(id), PRIMARY KEY(browser_hash, visit_id)
);
CREATE TABLE IF NOT EXISTS payments (
    id TEXT PRIMARY KEY, visit_id TEXT NOT NULL REFERENCES visits(id),
    request_id TEXT NOT NULL UNIQUE, request_hash TEXT NOT NULL,
    reference TEXT NOT NULL UNIQUE, reader_id TEXT NOT NULL,
    amount_cents INTEGER NOT NULL CHECK(amount_cents > 0), currency TEXT NOT NULL DEFAULT 'EUR',
    services_json TEXT NOT NULL,
    payment_status TEXT NOT NULL, doc_status TEXT NOT NULL DEFAULT 'pending',
    checkout_id TEXT, client_transaction_id TEXT, transaction_id TEXT,
    created_at INTEGER NOT NULL, paid_at INTEGER, checked_at INTEGER NOT NULL DEFAULT 0,
    fhir_resource_id TEXT, fhir_written_at INTEGER, error_message TEXT NOT NULL DEFAULT '',
    invoice_json TEXT, inbox_id TEXT, t2med_invoice TEXT,
    export_status TEXT NOT NULL DEFAULT '', export_error TEXT NOT NULL DEFAULT '', export_path TEXT NOT NULL DEFAULT '',
    auto_print INTEGER NOT NULL DEFAULT 0, print_status TEXT NOT NULL DEFAULT '', print_error TEXT NOT NULL DEFAULT '', print_info TEXT NOT NULL DEFAULT '', druck_platz TEXT NOT NULL DEFAULT '',
    t2med_done_at INTEGER, payment_method TEXT NOT NULL DEFAULT 'card',
    corrected_cents INTEGER, voided_at INTEGER, correction_note TEXT NOT NULL DEFAULT '',
    akte_weg TEXT NOT NULL DEFAULT '', ohne_unterschrift_von TEXT NOT NULL DEFAULT '', ohne_unterschrift_at INTEGER,
    ohne_umsatz_seit INTEGER, geklaert TEXT NOT NULL DEFAULT '', issued_at INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS reader_busy ON payments(reader_id)
    WHERE payment_status IN ('starting','pending','unknown','cancel_requested');
CREATE INDEX IF NOT EXISTS payment_visit ON payments(visit_id, created_at);
CREATE TABLE IF NOT EXISTS mock_records (
    payment_id TEXT PRIMARY KEY REFERENCES payments(id), resource_json TEXT NOT NULL, created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS receipt_emails (
    request_id TEXT PRIMARY KEY, payment_id TEXT NOT NULL REFERENCES payments(id),
    recipient TEXT NOT NULL, status TEXT NOT NULL, created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS receipt_prints (
    request_id TEXT PRIMARY KEY, payment_id TEXT NOT NULL REFERENCES payments(id),
    status TEXT NOT NULL, created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS invoice_inbox (
    id TEXT PRIMARY KEY, invoice_number TEXT NOT NULL, invoice_date TEXT NOT NULL,
    amount_cents INTEGER NOT NULL CHECK(amount_cents > 0),
    patient_name TEXT NOT NULL, patient_birthdate TEXT NOT NULL,
    received_at INTEGER NOT NULL, superseded_at INTEGER,
    pdf BLOB, export_status TEXT NOT NULL DEFAULT '', export_error TEXT NOT NULL DEFAULT '', export_path TEXT NOT NULL DEFAULT '',
    printed_at INTEGER, lxp_status TEXT NOT NULL DEFAULT '', lxp_job_id TEXT NOT NULL DEFAULT '', lxp_sent_at INTEGER, lxp_mode TEXT NOT NULL DEFAULT '', lxp_error TEXT NOT NULL DEFAULT '',
    lxp_duplikat INTEGER NOT NULL DEFAULT 0, mail_status TEXT NOT NULL DEFAULT '', mail_sent_at INTEGER, mail_weg TEXT NOT NULL DEFAULT '',
    brief_wartet INTEGER, brief_info TEXT NOT NULL DEFAULT ''
);
-- Versandweg je Patient (Schlüssel = HMAC über Name und Geburtsdatum, kein Klartext; Kontakt verschlüsselt).
CREATE TABLE IF NOT EXISTS patient_versand (
    schluessel TEXT PRIMARY KEY, weg TEXT NOT NULL DEFAULT '', duplikat INTEGER NOT NULL DEFAULT 0, kontakt TEXT NOT NULL DEFAULT '', updated_at INTEGER NOT NULL, quelle TEXT NOT NULL DEFAULT ''
);
-- Unterschriebene Verträge aus Signatur und Fragebogen (Vertraege.php, seit Stand 38): Patient nur als Prüfwert (Nummer; Name und Geburtsdatum),
-- leistungen = JSON [{id, name, code}], betrag in Cent (NULL = im Vertrag steht keiner), zahlung = JSON {Leistung: [[Zahlung, Cent], …]} = damit kassiert, neueste zuerst,
-- bis = letzter Tag (JJJJ-MM-TT, seit Stand 39), wenn der Vertrag für alle Behandlungen eines Zeitraums gilt ('' = eine Behandlung; dann zahlung = {erste Zahlung: [[Zahlung, Cent], …]}),
-- weg = 1: an der Kasse als ungültig markiert (z. B. widerrufen).
CREATE TABLE IF NOT EXISTS vertraege (
    kennung TEXT PRIMARY KEY, quelle TEXT NOT NULL, nummer TEXT NOT NULL DEFAULT '', person TEXT NOT NULL DEFAULT '', titel TEXT NOT NULL DEFAULT '',
    leistungen TEXT NOT NULL, betrag INTEGER, am INTEGER NOT NULL, zahlung TEXT NOT NULL DEFAULT '', weg INTEGER NOT NULL DEFAULT 0, bis TEXT NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS vertraege_nummer ON vertraege(nummer);
CREATE INDEX IF NOT EXISTS vertraege_person ON vertraege(person);
CREATE INDEX IF NOT EXISTS invoice_inbox_number ON invoice_inbox(invoice_number, superseded_at);
CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY, value TEXT NOT NULL, updated_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS admin_sessions (
    token_hash TEXT PRIMARY KEY, csrf TEXT NOT NULL, created_at INTEGER NOT NULL, expires_at INTEGER NOT NULL, role TEXT NOT NULL DEFAULT 'admin',
    remember INTEGER NOT NULL DEFAULT 0, net TEXT NOT NULL DEFAULT '', label TEXT NOT NULL DEFAULT '', last_used INTEGER NOT NULL DEFAULT 0, confirmed_at INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS doc_numbers (
    number TEXT PRIMARY KEY, kind TEXT NOT NULL, payment_id TEXT, created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS stornos (
    id TEXT PRIMARY KEY, payment_id TEXT NOT NULL REFERENCES payments(id), number TEXT NOT NULL UNIQUE,
    original_number TEXT NOT NULL DEFAULT '', amount_cents INTEGER NOT NULL, method TEXT NOT NULL DEFAULT '',
    note TEXT NOT NULL DEFAULT '', created_at INTEGER NOT NULL, patient_name TEXT NOT NULL DEFAULT '', invoice_json TEXT,
    akte TEXT NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS stornos_payment ON stornos(payment_id);
-- Eigene Rechnungsvorlagen (Rechnungsvorlagen.php): Erkennungsmerkmal und Beschriftungen je Feld, keine Patientendaten.
CREATE TABLE IF NOT EXISTS invoice_templates (
  id TEXT PRIMARY KEY, name TEXT NOT NULL, marker TEXT NOT NULL, labels TEXT NOT NULL DEFAULT '{}',
  hits INTEGER NOT NULL DEFAULT 0, last_hit INTEGER, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL
);
-- Buchhaltung (Buchhaltung.php): DATEV-Buchungsstapel je Monat (CSV wird gespeichert, damit ein erneuter Download gleich bleibt)
-- und Übertragung an Lexware Office. Posten = 'z:<Zahlung>' (Zahlungseingang) oder 's:<Storno>' (Gegenbuchung); keine Patientendaten.
CREATE TABLE IF NOT EXISTS buch_stapel (
  id INTEGER PRIMARY KEY AUTOINCREMENT, monat TEXT NOT NULL, erstellt INTEGER NOT NULL, art TEXT NOT NULL DEFAULT 'hand',
  anzahl INTEGER NOT NULL, summe_cents INTEGER NOT NULL, csv BLOB NOT NULL, ablage TEXT NOT NULL DEFAULT '', ablage_text TEXT NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS buch_stapel_monat ON buch_stapel(monat);
CREATE TABLE IF NOT EXISTS buch_datev (
  posten TEXT PRIMARY KEY, stapel INTEGER NOT NULL REFERENCES buch_stapel(id), monat TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS buch_lexware (
  posten TEXT PRIMARY KEY, monat TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'offen', extern_id TEXT NOT NULL DEFAULT '',
  fehler TEXT NOT NULL DEFAULT '', versuche INTEGER NOT NULL DEFAULT 0, naechster INTEGER NOT NULL DEFAULT 0, gesendet INTEGER
);
CREATE INDEX IF NOT EXISTS buch_lexware_status ON buch_lexware(status, naechster);
