-- Nachgestellter alter Stand der Kasse, eigens für tests/invoice.php geschrieben (Herkunft: README.md in diesem Ordner).
-- Grundlage: src/schema.sql ohne alles, was Database::nachtraege() ergänzt. Tabellen, die es hier nicht gibt, legt die Umstellung neu an.
-- Kommt eine Spalte neu dazu, bleibt diese Datei unverändert: Genau dann prüft der Test, ob die Umstellung sie nachträgt.

-- Leistungen: nur Name und Festpreis
CREATE TABLE services (
    id TEXT PRIMARY KEY,
    label TEXT NOT NULL,
    price_cents INTEGER NOT NULL CHECK(price_cents > 0),
    active INTEGER NOT NULL DEFAULT 1,
    updated_at INTEGER NOT NULL
);

-- Besuch ohne Anschrift, Patientennummer und Unterschrift
CREATE TABLE visits (
    id TEXT PRIMARY KEY,
    context_id TEXT NOT NULL,
    patient_id TEXT NOT NULL,
    patient_name TEXT NOT NULL,
    patient_birthdate TEXT NOT NULL DEFAULT '',
    oauth_cipher TEXT NOT NULL,
    created_at INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    completed_at INTEGER,
    mock_document_fail INTEGER NOT NULL DEFAULT 0
);

-- Kartenzahlung ohne Rechnungsstand, Storno, Druck und Export
CREATE TABLE payments (
    id TEXT PRIMARY KEY,
    visit_id TEXT NOT NULL REFERENCES visits(id),
    request_id TEXT NOT NULL UNIQUE,
    request_hash TEXT NOT NULL,
    reference TEXT NOT NULL UNIQUE,
    reader_id TEXT NOT NULL,
    amount_cents INTEGER NOT NULL CHECK(amount_cents > 0),
    currency TEXT NOT NULL DEFAULT 'EUR',
    services_json TEXT NOT NULL,
    payment_status TEXT NOT NULL,
    doc_status TEXT NOT NULL DEFAULT 'pending',
    checkout_id TEXT,
    client_transaction_id TEXT,
    transaction_id TEXT,
    created_at INTEGER NOT NULL,
    paid_at INTEGER,
    checked_at INTEGER NOT NULL DEFAULT 0,
    fhir_resource_id TEXT,
    fhir_written_at INTEGER,
    error_message TEXT NOT NULL DEFAULT ''
);
-- Bis Stand 30 zählte auch eine stornierte Zahlung; die Umstellung ersetzt den Index.
CREATE UNIQUE INDEX visit_unfinished_payment ON payments(visit_id)
    WHERE payment_status IN ('starting','pending','unknown','cancel_requested','successful');

-- Rechnungseingang ohne PDF, Versand und Druck
CREATE TABLE invoice_inbox (
    id TEXT PRIMARY KEY,
    invoice_number TEXT NOT NULL,
    invoice_date TEXT NOT NULL,
    amount_cents INTEGER NOT NULL CHECK(amount_cents > 0),
    patient_name TEXT NOT NULL,
    patient_birthdate TEXT NOT NULL,
    received_at INTEGER NOT NULL,
    superseded_at INTEGER
);

CREATE TABLE admin_sessions (
    token_hash TEXT PRIMARY KEY,
    csrf TEXT NOT NULL,
    created_at INTEGER NOT NULL,
    expires_at INTEGER NOT NULL
);

-- Diese Tabellen kamen später dazu und haben selbst schon Nachträge bekommen
CREATE TABLE patient_versand (
    schluessel TEXT PRIMARY KEY,
    weg TEXT NOT NULL DEFAULT '',
    duplikat INTEGER NOT NULL DEFAULT 0,
    kontakt TEXT NOT NULL DEFAULT '',
    updated_at INTEGER NOT NULL
);
CREATE TABLE stornos (
    id TEXT PRIMARY KEY,
    payment_id TEXT NOT NULL REFERENCES payments(id),
    number TEXT NOT NULL UNIQUE,
    original_number TEXT NOT NULL DEFAULT '',
    amount_cents INTEGER NOT NULL,
    method TEXT NOT NULL DEFAULT '',
    note TEXT NOT NULL DEFAULT '',
    created_at INTEGER NOT NULL,
    patient_name TEXT NOT NULL DEFAULT '',
    invoice_json TEXT
);
CREATE TABLE vertraege (
    kennung TEXT PRIMARY KEY,
    quelle TEXT NOT NULL,
    nummer TEXT NOT NULL DEFAULT '',
    person TEXT NOT NULL DEFAULT '',
    titel TEXT NOT NULL DEFAULT '',
    leistungen TEXT NOT NULL,
    betrag INTEGER,
    am INTEGER NOT NULL,
    zahlung TEXT NOT NULL DEFAULT '',
    weg INTEGER NOT NULL DEFAULT 0
);
