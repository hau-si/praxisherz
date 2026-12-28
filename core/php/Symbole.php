<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Gemeinsame Symbole für die Basis und alle Module (Wunsch des Nutzers, 02.12.2026: gleiche Bedeutung = gleiches Symbol).
 * Alle Symbole sind Linienzeichnungen im Raster 24 × 24 mit Strichstärke 2 und runden Enden; sie übernehmen die Textfarbe.
 * Module holen sie über PraxisherzModul::symbol('<name>') (core/php/modul/Praxisherz.php) und führen keine eigenen Tabellen.
 * Neue Symbole hier ergänzen, mit einem deutschen Namen nach der Bedeutung (nicht nach dem Aussehen) – Übersicht: docs/MODUL-GESTALTUNG.md.
 */
final class Symbole {
    /** Gruppen nur für die Übersicht in der Doku; die Namen sind über alle Gruppen eindeutig. */
    public const GRUPPEN = [
        'Allgemein' => ['start', 'ort', 'liste', 'suche', 'einstellungen', 'mehr', 'hilfe', 'info', 'person', 'team', 'kalender', 'uhr', 'verlauf', 'statistik', 'flagge', 'arzt', 'ki'],
        'Aktionen' => ['plus', 'minus', 'bearbeiten', 'loeschen', 'haken', 'schliessen', 'ansehen', 'aktualisieren', 'zurueck', 'weiter', 'hoch', 'runter', 'herunter', 'oeffnen', 'kopieren', 'archiv', 'senden', 'drucken', 'export', 'import', 'rueckgaengig', 'sortieren', 'filter', 'griff'],
        'Zahlung' => ['karte', 'bar', 'ueberweisung', 'euro', 'rechnung', 'storno', 'beleg'],
        'Nachrichten' => ['telefon', 'anruf', 'sms', 'mail', 'brief', 'fax', 'eingang', 'adressbuch', 'notiz', 'glocke', 'ton-aus', 'sprache', 'ansage', 'musik', 'tasten', 'mikrofon', 'mikrofon-aus', 'headset', 'auflegen', 'weiterverbinden'],
        'Dokumente und Geräte' => ['dokument', 'pdf', 'kopfzeile', 'fusszeile', 'checkliste', 'bild', 'ordner', 'tabelle', 'link', 'qr', 'etikett', 'geraet', 'bildschirm', 'pad', 'unterschrift', 'warenkorb', 'vorrat', 'stern', 'stern-voll', 'herz', 'herz-voll', 'schloss', 'schluessel'],
        'Zustand' => ['ok', 'warnung', 'fehler', 'wartet', 'pause', 'abspielen', 'anhalten'],
        'Medizin' => ['lunge', 'magen', 'niere', 'gehirn', 'knochen', 'tropfen', 'spritze', 'tablette', 'waage', 'thermometer', 'kind', 'rauchen', 'glas', 'schlaf', 'bewegung', 'ernaehrung', 'reise', 'schutz', 'stimmung', 'schmerz', 'virus', 'puls', 'pflaster', 'schere', 'sturz'],
        'Einrichtungen' => ['arztpraxis', 'krankenhaus', 'apotheke', 'pflegeheim', 'labor', 'pflegedienst', 'hausbesuch', 'sanitaetshaus', 'physiotherapie'],
        'Sonographie' => ['sono-abdomen', 'sono-urogenital', 'sono-carotis', 'sono-echo', 'sono-venen', 'sono-schilddruese', 'sono-thorax', 'sono-aorta', 'leber', 'gallenblase', 'gallenwege', 'pankreas', 'milz', 'darm', 'harnblase', 'prostata', 'uterus'],
    ];

    public const ALLE = [
        // Allgemein
        'tabelle' => '<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M3 10h18M3 15h18M9 4v16M15 4v16"/>',
        'link' => '<path d="M10 14a4 4 0 006 0l3-3a4 4 0 00-6-6l-1 1"/><path d="M14 10a4 4 0 00-6 0l-3 3a4 4 0 006 6l1-1"/>',
        'ort' => '<path d="M12 21.5s7-6.2 7-11.7a7 7 0 10-14 0c0 5.5 7 11.7 7 11.7z"/><circle cx="12" cy="9.8" r="2.6"/>',
        'start' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'liste' => '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
        'suche' => '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/>',
        'einstellungen' => '<path d="M10.6 4.9L11.0 2.6L13.0 2.6L13.4 4.9L16.0 6.0L17.9 4.6L19.4 6.1L18.0 8.0L19.1 10.6L21.4 11.0L21.4 13.0L19.1 13.4L18.0 16.0L19.4 17.9L17.9 19.4L16.0 18.0L13.4 19.1L13.0 21.4L11.0 21.4L10.6 19.1L8.0 18.0L6.1 19.4L4.6 17.9L6.0 16.0L4.9 13.4L2.6 13.0L2.6 11.0L4.9 10.6L6.0 8.0L4.6 6.1L6.1 4.6L8.0 6.0z"/><circle cx="12" cy="12" r="3"/>',
        'mehr' => '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        'hilfe' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 114 2c-.9.6-1.5 1.2-1.5 2.3M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>',
        'person' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.5-6 8-6s8 2 8 6"/>',
        'team' => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><circle cx="17" cy="9" r="2"/><path d="M17 14c2 0 4 1 4 4"/>',
        'kalender' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'uhr' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'verlauf' => '<path d="M4 12a8 8 0 108-8 8 8 0 00-6.3 3.1"/><path d="M4 4v4h4M12 8v4l3 2"/>',
        'statistik' => '<path d="M18 20V10M12 20V4M6 20v-6"/>',
        'flagge' => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
        'arzt' => '<path d="M6 3v6a4 4 0 008 0V3"/><path d="M5 3h2M13 3h2M10 13v2a4 4 0 008 0v-1"/><circle cx="18" cy="12" r="2"/>',
        // Aktionen
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'minus' => '<path d="M5 12h14"/>',
        'bearbeiten' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
        'loeschen' => '<path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/>',
        'haken' => '<path d="M5 12l5 5 9-10"/>',
        'schliessen' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'ansehen' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'aktualisieren' => '<path d="M21 12a9 9 0 01-15.5 6.2M3 12a9 9 0 0115.5-6.2"/><path d="M19 2v4h-4M5 22v-4h4"/>',
        'zurueck' => '<path d="M15 5l-7 7 7 7"/>',
        'weiter' => '<path d="M9 5l7 7-7 7"/>',
        'hoch' => '<path d="M12 19V5M5 12l7-7 7 7"/>',
        'runter' => '<path d="M12 5v14M5 12l7 7 7-7"/>',
        'herunter' => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
        'oeffnen' => '<path d="M7 17L17 7M8 7h9v9"/>',
        'kopieren' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 00-2-2H6a2 2 0 00-2 2v8a2 2 0 002 2h2"/>',
        'archiv' => '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v10a1 1 0 001 1h12a1 1 0 001-1V9M10 13h4"/>',
        'senden' => '<path d="M22 2L11 13M22 2l-7 20-4-9-9-4z"/>',
        'drucken' => '<path d="M7 8V4h10v4M7 17H5a1 1 0 01-1-1v-6a1 1 0 011-1h14a1 1 0 011 1v6a1 1 0 01-1 1h-2"/><rect x="7" y="14" width="10" height="6"/>',
        'export' => '<path d="M12 15V3M7 8l5-5 5 5M5 14v5a2 2 0 002 2h10a2 2 0 002-2v-5"/>',
        'import' => '<path d="M12 3v12M7 10l5 5 5-5M5 14v5a2 2 0 002 2h10a2 2 0 002-2v-5"/>',
        'rueckgaengig' => '<path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 010 12h-3"/>',
        'sortieren' => '<path d="M7 4v16M3 8l4-4 4 4M17 20V4M13 16l4 4 4-4"/>',
        'filter' => '<path d="M3 5h18l-7 8v6l-4-2v-4z"/>',
        'griff' => '<path d="M9 5h.01M9 12h.01M9 19h.01M15 5h.01M15 12h.01M15 19h.01"/>',
        // Zahlung
        'karte' => '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6 15h4"/>',
        'bar' => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>',
        'ueberweisung' => '<path d="M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18"/>',
        'euro' => '<path d="M17 6a7 7 0 100 12M4 10h9M4 14h9"/>',
        'rechnung' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'storno' => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
        'beleg' => '<rect x="6" y="3" width="12" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        // Nachrichten
        'telefon' => '<path d="M5 4h4l2 5-3 2a12 12 0 006 6l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>',
        'anruf' => '<path d="M5 4h4l2 5-3 2a12 12 0 006 6l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/><path d="M15 3h6v6M21 3l-6 6"/>',
        'sms' => '<path d="M21 12a8 8 0 01-11.6 7.1L3 21l1.9-6.4A8 8 0 1121 12z"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'brief' => '<path d="M3 9l9-6 9 6v10a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><path d="M3 9l9 6 9-6"/>',
        'fax' => '<rect x="3" y="9" width="18" height="11" rx="2"/><path d="M7 9V4h10v5M7 14h3M14 14h3M14 17h3"/>',
        'eingang' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1L2 12v6a2 2 0 002 2h16a2 2 0 002-2v-6l-3.5-6.9A2 2 0 0016.8 4H7.2a2 2 0 00-1.7 1.1z"/>',
        'adressbuch' => '<path d="M4 19.5A2.5 2.5 0 016.5 17H20V3H6.5A2.5 2.5 0 004 5.5z"/><path d="M4 19.5A2.5 2.5 0 006.5 22H20v-5"/>',
        'notiz' => '<path d="M4 5h16v11H9l-5 4z"/>',
        'glocke' => '<path d="M6 16V11a6 6 0 0112 0v5l2 2H4z"/><path d="M10 20a2 2 0 004 0"/>',
        'sprache' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
        'mikrofon' => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0014 0M12 18v3"/>',
        'ton-aus' => '<path d="M4 9v6h4l5 4V5L8 9z"/><path d="M17 9.5l5 5M22 9.5l-5 5"/>',
        'mikrofon-aus' => '<path d="M9 9V6a3 3 0 016 0v5M15 14a3 3 0 01-6-1M5 11a7 7 0 0011 5.7M19 11a7 7 0 01-.6 2.8M12 18v3M4 4l16 16"/>',
        'headset' => '<path d="M4 14v-2a8 8 0 0116 0v2M20 18a3 3 0 01-3 3h-3"/><rect x="3" y="13" width="4" height="6" rx="1.5"/><rect x="17" y="13" width="4" height="6" rx="1.5"/>',
        'auflegen' => '<path d="M3 14.5c0-6 18-6 18 0v1.5a1.5 1.5 0 01-1.8 1.5l-2.7-.6a1.5 1.5 0 01-1.2-1.5v-1.6a13 13 0 00-6.6 0v1.6a1.5 1.5 0 01-1.2 1.5l-2.7.6A1.5 1.5 0 013 16z"/>',
        'weiterverbinden' => '<path d="M5 4h4l2 5-3 2a12 12 0 006 6l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/><path d="M14 6h7M18 3l3 3-3 3"/>',
        'ansage' => '<path d="M4 10v4h3l5 4V6L7 10z"/><path d="M16 9a4 4 0 010 6M18.5 6.5a8 8 0 010 11"/>',
        'musik' => '<path d="M9 18V6l10-2v12"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="16.5" cy="16" r="2.5"/>',
        'tasten' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h.01M12 8h.01M15 8h.01M9 12h.01M12 12h.01M15 12h.01M9 16h.01M12 16h.01M15 16h.01"/>',
        // Dokumente und Geräte
        'dokument' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/>',
        'pdf' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 13h6M9 17h6"/>',
        'kopfzeile' => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 9h16"/>',
        'fusszeile' => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 15h16"/>',
        'checkliste' => '<rect x="4" y="4" width="7" height="7" rx="1"/><path d="M14 7h6M4 17l2 2 4-4M14 17h6"/>',
        'bild' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10" r="1.5"/><path d="M21 16l-5-5-8 8"/>',
        'ordner' => '<path d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z"/>',
        'qr' => '<rect x="4" y="4" width="6" height="6"/><rect x="14" y="4" width="6" height="6"/><rect x="4" y="14" width="6" height="6"/><path d="M14 14h2v2h-2zM18 18h2v2h-2zM18 14h2M14 18h2"/>',
        'etikett' => '<path d="M3 12V4h8l10 10-8 8z"/><path d="M7.5 8h.01"/>',
        'geraet' => '<path d="M14.5 6.5a4 4 0 005 5L11 20a2.1 2.1 0 01-3-3z"/><path d="M14.5 6.5L17 4"/>',
        'bildschirm' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
        'pad' => '<rect x="3" y="5" width="18" height="13" rx="2"/><path d="M7 14c2-3 3-3 4-1s2 1 3-1 2 0 3 0"/>',
        'unterschrift' => '<path d="M3 17c3-6 5-6 6-2s3 2 5-2 4 1 7 1M3 21h18"/>',
        'warenkorb' => '<path d="M3 4h2l2.5 11h10l2-8H6.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>',
        'vorrat' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
        'ki' => '<path d="M4 20L14.5 9.5M12.5 7.5l4 4M18 3v4M16 5h4M7 4v3M5.5 5.5h3M20 14v3M18.5 15.5h3"/>',   // Zauberstab mit Funken: alles, was die KI macht (der Stern ist nur Favorit)
        'stern' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
        'stern-voll' => '<path fill="currentColor" d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
        'herz' => '<path d="M12 20s-7-4.4-9-8.6A4.8 4.8 0 0112 6a4.8 4.8 0 019 5.4C19 15.6 12 20 12 20z"/>',
        'herz-voll' => '<path fill="currentColor" d="M12 20s-7-4.4-9-8.6A4.8 4.8 0 0112 6a4.8 4.8 0 019 5.4C19 15.6 12 20 12 20z"/>',
        'schloss' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>',
        'schluessel' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3M14 9l2 2"/>',
        // Sonographie: je Untersuchungsart ein Zeichen (Leber, Niere, Gefäßgabel, Herz mit Kurve, Bein, Schilddrüse)
        'sono-abdomen' => '<path d="M3 10c0-2.5 2-4.5 5-4.5h8.5c2.5 0 4.5 1.3 4.5 3.3 0 3-3.6 4-7 5.4-3 1.3-4.3 4.3-7 4.3-2.6 0-4-3.5-4-8.5z"/><path d="M12 5.5v5"/>',
        'sono-urogenital' => '<path d="M9 3.5c-3.3 0-5.5 3.6-5.5 8.5s2.2 8.5 5.5 8.5c2.4 0 4-1.5 4-3.4 0-1.6-1.6-2.1-1.6-5.1s1.6-3.5 1.6-5.1c0-1.9-1.6-3.4-4-3.4z"/><path d="M11.5 12H15c2 0 3.5 1.5 3.5 4v4.5"/>',
        'sono-carotis' => '<path d="M12 21v-7"/><path d="M12 14c0-4.5-4-4.5-4-11"/><path d="M12 14c0-4.5 4-4.5 4-11"/>',
        'sono-echo' => '<path d="M12 20s-7-4.4-9-8.6A4.8 4.8 0 0112 6a4.8 4.8 0 019 5.4C19 15.6 12 20 12 20z"/><path d="M6.5 12H9l1.5-2.5 2 5 1.5-2.5h3.5"/>',
        'sono-venen' => '<path d="M8.5 3v7.5c0 2 .5 3 .5 5V18H7.5C6 18 5 19 5 20.5h10V15c0-2 1-3 1-5V3"/><path d="M12.5 3v6.5"/>',
        'sono-schilddruese' => '<path d="M7.5 4.5c-2 2.5-2.8 6-2.3 9.8.3 2.4 1.6 4.2 3.3 4.2 1.7 0 2.5-1.7 2.5-3.5h2c0 1.8.8 3.5 2.5 3.5 1.7 0 3-1.8 3.3-4.2.5-3.8-.3-7.3-2.3-9.8-.5 3.5-1.5 6.3-3.5 7.5h-2c-2-1.2-3-4-3.5-7.5z"/>',
        'sono-thorax' => '<path d="M12 3.5v8"/><path d="M12 8.5c-1.3-2-3-3.5-4.5-3.5C5 5 3.5 9.5 3.5 15c0 3 1 4.5 2.8 4.5 2.4 0 4.2-1.4 4.2-4v-4"/><path d="M12 8.5c1.3-2 3-3.5 4.5-3.5C19 5 20.5 9.5 20.5 15c0 3-1 4.5-2.8 4.5-2.4 0-4.2-1.4-4.2-4v-4"/>',
        'sono-aorta' => '<path d="M10 3v4.5c-2 .8-3 2.6-3 4.5s1 3.7 3 4.5L8 21"/><path d="M14 3v4.5c2 .8 3 2.6 3 4.5s-1 3.7-3 4.5l2 4.5"/><path d="M12 18v3"/>',
        // Organe für die Auswahl am Sono-Befund (Wunsch des Nutzers, 23.12.2026)
        'leber' => '<path d="M3 10.5c0-3 2.3-5 5.5-5H17c2.5 0 4 1.2 4 3 0 3.2-3.8 4.5-7 6-2.8 1.3-4 4.5-6.8 4.5C4.5 19 3 15 3 10.5z"/><path d="M14 5.5c0 2.5-.8 4-2.5 5.5"/>',
        'gallenblase' => '<path d="M15.5 2.5c0 1.5-1.5 2-1.5 3.5"/><path d="M14 6c-3.5 1-8 5.5-8 10a5 5 0 0010 0c0-3.5 1.5-5 1.5-7.5C17.5 6.8 16 5.5 14 6z"/>',
        'gallenwege' => '<path d="M12 21v-8"/><path d="M12 13c0-3.5-5-3.5-6.5-9.5"/><path d="M12 13c0-3.5 5-3.5 6.5-9.5"/><path d="M7.5 8L3.5 8.5"/><path d="M16.5 8l4 .5"/>',
        'pankreas' => '<path d="M3 13.5C3 11 5 9.5 7.5 9.5c2 0 3 .8 5 .3C15 9.2 16.5 6.5 19 6.5c1.3 0 2 .8 2 2 0 3.2-5 6-9 6.5-1.5.2-2 3-4.7 3S3 16 3 13.5z"/><path d="M7 13.5c4 0 7.5-1.3 10-3.5"/>',
        'milz' => '<path d="M7.5 4C13 2.5 19 7 19 13c0 4-2 7-4.5 7-2.2 0-1.8-2.5-3.5-4s-6-1.8-6-5.5S5.8 4.5 7.5 4z"/><path d="M9 9.5c2.5.5 4.5 2 5.5 4.5"/>',
        'darm' => '<path d="M5 20V10.5C5 6 6.8 4 10 4h4c3.2 0 5 2 5 6v5.5c0 2.5-1.3 4-3.5 4S12 18.5 12 21"/><path d="M9 9h4.5a1.75 1.75 0 010 3.5h-3a1.75 1.75 0 000 3.5H13"/>',
        'harnblase' => '<path d="M5 3c0 3 .8 4.5 2.5 5.5"/><path d="M19 3c0 3-.8 4.5-2.5 5.5"/><path d="M12 7.5c-4.5 0-7 2.5-7 5.5 0 3.2 3 5.2 5.5 6V21h3v-2c2.5-.8 5.5-2.8 5.5-6 0-3-2.5-5.5-7-5.5z"/>',
        'prostata' => '<path d="M12 2.5v19"/><path d="M12 7c4.5 0 7.5 2 7.5 5.2 0 3.5-3.5 6.3-7.5 6.3s-7.5-2.8-7.5-6.3C4.5 9 7.5 7 12 7z"/>',
        'uterus' => '<path d="M4 9c0-3 3-4 5.5-3h5C17 5 20 6 20 9"/><path d="M8 5.8c0 4.7 2 6.2 2 9.7V20h4v-4.5c0-3.5 2-5 2-9.7"/><path d="M4 9a1.8 1.8 0 100 3.6A1.8 1.8 0 104 9z"/><path d="M20 9a1.8 1.8 0 100 3.6A1.8 1.8 0 1020 9z"/>',
        // Einrichtungen (Empfänger im Fax-Telefonbuch u. a.)
        'arztpraxis' => '<path d="M3 11l9-8 9 8"/><path d="M5 9.5V21h14V9.5"/><path d="M12 11.5v6M9 14.5h6"/>',
        'krankenhaus' => '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M2 21h20M9 8v6M15 8v6M9 11h6M10 21v-3h4v3"/>',
        'apotheke' => '<path d="M4 11h16a8 7 0 01-16 0z"/><path d="M8 21h8M12 18v3"/><path d="M13 11l5-8"/>',
        'pflegeheim' => '<path d="M3 11l9-8 9 8"/><path d="M5 9.5V21h14V9.5"/><path d="M12 18.5l-3-2.8a1.8 1.8 0 012.6-2.5l.4.4.4-.4a1.8 1.8 0 012.6 2.5z"/>',
        'labor' => '<path d="M9 3h6M10 3v6.5L4.6 18.5A1.7 1.7 0 006 21h12a1.7 1.7 0 001.4-2.5L14 9.5V3"/><path d="M7 15h10"/>',
        // Pflegedienst = Auto mit Kreuz, Sanitätshaus = Gehstütze, Physiotherapie = Figur mit gestreckten Armen
        'hausbesuch' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8.5 7V5a1.5 1.5 0 011.5-1.5h4A1.5 1.5 0 0115.5 5v2"/><path d="M12 10.5v6M9 13.5h6"/>',
        'pflegedienst' => '<path d="M3 16v-4l2.5-5h9L17 12h3a1 1 0 011 1v3h-2"/><path d="M9 16h6"/><circle cx="6.5" cy="16.5" r="2"/><circle cx="17" cy="16.5" r="2"/><path d="M10 8.5v3M8.5 10h3"/>',
        'sanitaetshaus' => '<path d="M9 3h6"/><path d="M12 3v9"/><path d="M8.5 9h7"/><path d="M12 12l-3 9M12 12l3 9"/><path d="M7.5 21h3M13.5 21h3"/>',
        'physiotherapie' => '<circle cx="12" cy="4.5" r="2"/><path d="M4 9l8 1.5L20 9"/><path d="M12 10.5V15"/><path d="M12 15l-4 6M12 15l4 6"/>',
        // Medizin (u. a. Symbole der Fragebögen)
        'lunge' => '<path d="M12 3v8M12 8l-3 3M12 8l3 3"/><path d="M8.5 7C5.5 7 4 11 4 16c0 2 1 3 2.5 3S9 18 9 16V9"/><path d="M15.5 7c3 0 4.5 4 4.5 9 0 2-1 3-2.5 3S15 18 15 16V9"/>',
        'magen' => '<path d="M9 3v4c0 2 1 3 3 3h2c3 0 6 2.5 6 6s-3 5-7 5c-5 0-8-3-8-7 0-1.5.5-3 1-4"/>',
        'niere' => '<path d="M14 4c-4 0-8 3.5-8 8s4 8 8 8c3 0 5-1.5 5-4 0-1.5-1-2.5-2.5-3 1.5-.5 2.5-1.5 2.5-3 0-3-2-6-5-6z"/><path d="M12 12H8"/>',
        'gehirn' => '<path d="M12 5a3 3 0 00-5-1 3 3 0 00-3 4 3 3 0 000 5 3 3 0 003 5 3 3 0 005 1z"/><path d="M12 5a3 3 0 015-1 3 3 0 013 4 3 3 0 010 5 3 3 0 01-3 5 3 3 0 01-5 1z"/><path d="M12 5v14"/>',
        'knochen' => '<path d="M8.5 15.5l7-7"/><circle cx="16" cy="6" r="2"/><circle cx="18" cy="8" r="2"/><circle cx="6" cy="16" r="2"/><circle cx="8" cy="18" r="2"/>',
        'tropfen' => '<path d="M12 3c3 4 6 7.5 6 11a6 6 0 01-12 0c0-3.5 3-7 6-11z"/>',
        'spritze' => '<path d="M18 3l3 3M19.5 4.5L16 8"/><path d="M16 8l-9 9-3 1 1-3 9-9z"/><path d="M12 8l4 4M9 11l2 2"/>',
        'tablette' => '<path d="M10.5 3.5a5 5 0 017 7l-7 7a5 5 0 01-7-7z"/><path d="M9 9l6 6"/>',
        'waage' => '<path d="M12 3v18M7 21h10M5 7h14"/><path d="M5 7l-3 6a3 3 0 006 0zM19 7l-3 6a3 3 0 006 0z"/>',
        'thermometer' => '<path d="M10 14V5a2 2 0 014 0v9a4 4 0 11-4 0z"/><path d="M12 9v7"/>',
        'kind' => '<circle cx="12" cy="5" r="2.5"/><path d="M12 8v7M8 10l4 2 4-2M10 21l2-6 2 6"/>',
        'rauchen' => '<rect x="2" y="13" width="16" height="4" rx="1"/><path d="M14 13v4M21 13v4M18 9c0-2 3-2 3-4"/>',
        'glas' => '<path d="M7 3h10l-1 8a4 4 0 01-8 0z"/><path d="M12 15v6M8 21h8"/>',
        'schlaf' => '<path d="M20 14A8 8 0 1110 4a6.5 6.5 0 0010 10z"/>',
        'bewegung' => '<circle cx="14" cy="4" r="2"/><path d="M10 21l2-6 3 3v4M7 11l3-4h4l2 4 3 1M12 15l-1-6"/>',
        'ernaehrung' => '<path d="M12 7c-2-2-7-1-7 5 0 5 3 9 5 9 1 0 1.5-.5 2-.5s1 .5 2 .5c2 0 5-4 5-9 0-6-5-7-7-5z"/><path d="M12 7c0-2 1-3 3-4"/>',
        'reise' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V4h6v3M3 13h18"/>',
        'pflaster' => '<rect x="2" y="7.5" width="20" height="9" rx="4.5" transform="rotate(-45 12 12)"/><path d="M12 10h.01M14 12h.01M10 12h.01M12 14h.01"/>',
        'schere' => '<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M8.2 8.2L20 20M20 4L8.2 15.8"/>',
        'sturz' => '<circle cx="6" cy="6" r="2.3"/><path d="M9 9.5l5 4h6.5M11.5 11.5L9 16M14 13.5l2.5 3.5M3 21h18"/>',
        'schutz' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'stimmung' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 14.5c1 1.3 2 2 3.5 2s2.5-.7 3.5-2M9 9.5h.01M15 9.5h.01"/>',
        'schmerz' => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
        'virus' => '<circle cx="12" cy="12" r="5"/><path d="M12 2v5M12 17v5M2 12h5M17 12h5M5 5l3.5 3.5M15.5 15.5L19 19M19 5l-3.5 3.5M8.5 15.5L5 19"/>',
        'puls' => '<path d="M3 12h4l2-5 4 10 2-5h6"/>',
        // Zustand
        'ok' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'warnung' => '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>',
        'fehler' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5h.01"/>',
        'wartet' => '<path d="M7 3h10M7 21h10M8 3v4l4 5 4-5V3M8 21v-4l4-5 4 5v4"/>',
        'pause' => '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
        'abspielen' => '<path d="M8 5v14l11-7z"/>',
        'anhalten' => '<path d="M8 5v14M16 5v14"/>',
    ];

    /** Symbol als SVG; unbekannte Namen ergeben ein leeres Symbol gleicher Größe (kein Fehler auf der Seite). */
    public static function svg(string $name, string $klasse = 'ico'): string {
        return '<svg class="' . htmlspecialchars($klasse, ENT_QUOTES) . '" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . (self::ALLE[$name] ?? '') . '</svg>';
    }

    public static function gibt(string $name): bool { return isset(self::ALLE[$name]); }

    /**
     * Einheitliche Marke „T2med“ mit rotem Herz (Wunsch des Nutzers, 02.12.2026): kennzeichnet in allen Modulen gleich einen Patienten,
     * der per FHIR aus T2med übergeben wurde. Gestaltung in core.css (.tag.t2med); in Skripten: Praxisherz.t2medMarke().
     */
    /** Hilfe an Ort und Stelle (Entwurf A, 02.12.2026): runder „?“-Knopf; core.js zeigt den Text beim Klick direkt darunter. */
    public static function hilfe(string $text): string {
        return ' <button type="button" class="hilfe-knopf" aria-expanded="false" title="Erklärung zeigen" aria-label="Erklärung zeigen" data-hilfe="' . htmlspecialchars($text, ENT_QUOTES) . '">'
            . self::svg('hilfe') . '</button>';
    }

    /** Einheitlicher Leerzustand: Symbol, ein Satz, auf Wunsch ein Knopf (fertiges HTML). */
    public static function leer(string $symbol, string $text, string $knopf = ''): string {
        return '<p class="muted leerstand">' . self::svg($symbol) . '<span>' . htmlspecialchars($text, ENT_QUOTES) . '</span>' . $knopf . '</p>';
    }

    /** Woher Angaben kommen bzw. auf welchem Weg sie gehen: Art → [Symbol, Text]. Genau diese fünf, in allen Einstellungen gleich (docs/MODUL-GESTALTUNG.md, „Quelle“). */
    public const QUELLEN = ['sicherung' => ['archiv', 'aus der T2med-Sicherung'], 'fhir' => ['link', 'per FHIR'], 'gdt' => ['geraet', 'per GDT'], 'datei' => ['dokument', 'aus einer Datei'], 'hand' => ['bearbeiten', 'von Hand']];
    public const QUELLEN_HILFE = 'Aus der T2med-Sicherung: Der Praxisherz-Agent liest nachts auf dem T2med-Server die Datensicherung, ändert dort nichts, und der Stand ist meist von gestern. '
        . 'Per FHIR, der Schnittstelle von T2med, liest und schreibt Praxisherz sofort; per GDT geht bei jedem Aufruf eine kleine Datei zwischen T2med und Praxisherz hin und her.';

    /** Eine Marke zur Quelle, ohne Hilfe (Tabellen, Überschriften von Klappkarten). Unbekannt = nichts. */
    public static function quelle(string $art): string {
        return isset(self::QUELLEN[$art]) ? '<span class="tag quelle q-' . $art . '">' . self::svg(self::QUELLEN[$art][0]) . self::QUELLEN[$art][1] . '</span>' : '';
    }

    /** Zeile unter der Überschrift: „Quelle: [Marke] …“ mit „?“. $wort = „Quelle“ (kommt von T2med) oder „Weg in die Akte“ (geht nach T2med); $dazu = kurzer Zusatz als Text. @param string|list<string> $arten */
    public static function quellen(string|array $arten, string $wort = 'Quelle', string $dazu = ''): string {
        $m = implode(' ', array_filter(array_map(self::quelle(...), (array)$arten)));
        return $m === '' ? '' : '<p class="quelle-zeile"><span class="quelle-wort">' . htmlspecialchars($wort, ENT_QUOTES) . ':</span> ' . $m . ($dazu !== '' ? ' <span class="muted">' . htmlspecialchars($dazu, ENT_QUOTES) . '</span>' : '') . self::hilfe(self::QUELLEN_HILFE) . '</p>';
    }

    public static function t2medMarke(string $titel = 'Patient aus T2med übergeben'): string {
        return '<span class="tag t2med" title="' . htmlspecialchars($titel, ENT_QUOTES) . '">' . self::svg('herz-voll') . 'T2med</span>';
    }

    /**
     * Patientenleiste (docs/MODUL-GESTALTUNG.md) in allen Modulen gleich, oben über der Arbeitsfläche. $p: name (oder nachname und vorname = „Mustermann, Max“), info („geb. … · Nr. …“ unter dem
     * Namen), t2med (true = Patient per FHIR aus T2med: rotes Herz), quelle (telefonbuch = blaues Buch = Verzeichnis,
     * hand = „Von Hand“), akte (true = Akte auch ohne T2med/Telefonbuch öffnen), etikett (Titel des grauen Zeichens), nummer (Patientennummer;
     * mit modul und csrf öffnet ein Klick auf das linke Feld oder den Namen die Akte über /arbeitsplatz/akte), id, klasse.
     * $knoepfe: fertiges HTML rechts (Entfernen mit patientWeg()).
     * Mit modul, csrf und Patientennummer bzw. Name und Geburtsdatum (geburtsdatum oder „geb. TT.MM.JJJJ“ in info) ergänzt core.js die Karte in jedem
     * Modul gleich: Anrufen, SMS, Einwilligungen, „Offen für diesen Patienten“. ohne = was die Seite schon selbst hat (Liste aus anrufen, sms, offen,
     * einwilligung), vorgang = Kennung des gerade geöffneten Vorgangs (wird nicht noch einmal genannt), sicher = false: Zuordnung nur geraten, nichts ergänzen.
     * wohnt = [heim (rid), bereich (bid oder 0), text]: Der Vorgang kommt aus diesem Heim; wohnt der Patient laut Verzeichnis nirgends, bietet die Karte
     * „Wohnt in …?“ mit einem Klick an.
     * besuch = [grund, dringend]: Die Karte bekommt den Knopf „Hausbesuch“ (Praxis → Hausbesuche); Grund und Vorgang gehen mit. Ohne diese Angabe nennt sie nur einen schon vorgemerkten.
     * liste = [text, woher, dringend, aendern, auswahl, eigener]: „Auf die Liste“ (für den nächsten Kontakt) setzt den Vorgang mit einem Klick mit diesem Text (≤ 200 Zeichen) darauf. woher = Herkunft in Worten
     * („Brief der Kardiologie“), dringend = vorher eine Rückfrage, aendern = Text erst zum Ändern zeigen, auswahl = mehrere Texte zum Auswählen,
     * eigener = das Modul hat dafür selbst einen Knopf (Praxisherz.liste): Die Karte zeigt nur „Liste“ und die Zahl.
     */
    public static function patientKarte(array $p, string $knoepfe = ''): string {
        $h = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES);
        $t2 = ($p['t2med'] ?? false) === true;
        $buch = !$t2 && ($p['quelle'] ?? '') === 'telefonbuch';
        $nr = ltrim(trim((string)($p['nummer'] ?? '')), '0');
        $modul = (string)($p['modul'] ?? '');
        $csrf = (string)($p['csrf'] ?? '');
        $akte = ($t2 || $buch || ($p['akte'] ?? false) === true) && preg_match('/^[1-9][0-9]{0,11}$/D', $nr) && preg_match('/^[a-z][a-z0-9-]{1,28}$/D', $modul) && $csrf !== '';
        $klasse = trim('patient-karte' . ($akte ? ' mit-akte' : '') . ' ' . (string)($p['klasse'] ?? ''));
        $o = '<section class="' . $h($klasse) . '"' . (($p['id'] ?? '') !== '' ? ' id="' . $h($p['id']) . '"' : '')
            . self::karteWer($p, $modul, $csrf)
            . ($akte ? ' data-pk-nummer="' . $h($nr) . '" data-pk-modul="' . $h($modul) . '" data-pk-csrf="' . $h($csrf) . '"' : '')
            . ' aria-label="Patient">';
        $etikett = ($p['etikett'] ?? '') === 'Telefonbuch' ? 'Verzeichnis' : ($p['etikett'] ??  ($buch ? 'Verzeichnis' : (($p['quelle'] ?? '') === 'hand' ? 'Von Hand' : 'Patient')));
        $inhalt = $t2 ? self::svg('herz-voll', 'ico pk-herz') . '<span>T2med</span>' : self::svg($buch ? 'adressbuch' : 'person', 'ico pk-person') . '<span>' . $h($etikett) . '</span>';
        $o .= $akte ? '<button type="button" class="pk-marke pk-akte' . ($t2 ? '' : ' neutral') . ($buch ? ' buch' : '') . '" title="Patientenakte in T2med öffnen">' . $inhalt . '<small class="pk-akte-text">Akte öffnen</small></button>'
            : '<div class="pk-marke' . ($t2 ? '' : ' neutral') . ($buch ? ' buch' : '') . '"' . ($t2 ? ' title="Patient aus T2med übergeben"' : ($buch ? ' title="Patient aus dem Verzeichnis"' : ($etikett !== 'Patient' ? ' title="Patient: ' . $h($etikett) . '"' : ''))) . '>' . $inhalt . '</div>';
        $name = '<strong>' . $h(implode(', ', array_filter([(string)($p['nachname'] ?? ''), (string)($p['vorname'] ?? '')], static fn(string $t): bool => $t !== '')) ?: ($p['name'] ?? '')) . '</strong>';
        $o .= '<div class="pk-text">' . ($akte ? '<button type="button" class="pk-name pk-akte" title="Patientenakte in T2med öffnen">' . $name . '</button>' : $name)
            . '<span class="pk-info">' . $h(str_replace('Patientennummer ', 'Nr. ', (string)($p['info'] ?? ''))) . '</span></div>';
        return $o . ($knoepfe !== '' ? '<div class="pk-knoepfe">' . $knoepfe . '</div>' : '') . '</section>';
    }

    /** Was ein Vertretungspatient bekommt und was nicht, überall derselbe Satz */
    public const VERTRETUNG = 'Keine Vorschläge zu DMP, Recall, Vorsorge, Impfungen, HZV-Teilnahme und zur Chronikerziffer mit H. Termine, Rechnungen und Befunde gehen weiter.';
    /**
     * Knopf „Vertretungspatient“ in der Übersicht der Basis und im Modul Auswertung: gesetzt wird er nur nach einer Rückfrage, zurückgenommen mit einem Klick.
     * Mit $hzv steht darunter „HZV bei anderem Arzt“: ein Klick genügt, nichts davon ist Pflicht. Sagt T2med es schon, ist es vorbelegt, und ein noch nicht markierter Patient bekommt den Vorschlag zum Markieren.
     * @param \Closure(string $wert, string $knopf): string $form baut das Formular; $wert = '1' setzen, '0' zurücknehmen, 'hzv' = Angabe zur HZV (Feld „hzv“ steckt im Knopf: '' | nein | Vertrag)
     * @param ?array{wert:string, ab:string, q:string, vertraege:array<string,string>, erkannt:array{0:string,1:string,2:string}, eigen:array{0:string,1:string}} $hzv wert, ab = Angabe von Hand und ihr Quartal; q = Quartal, um das es geht;
     *        vertraege = Kennung → Name; erkannt = Vertrag laut T2med bei einer anderen Praxis [Kennung, Name, Quartal], eigen = laut T2med hier eingeschrieben [Name, Quartal]; '' = nichts bekannt
     */
    public static function vertretung(bool $an, \Closure $form, ?array $hzv = null): string {
        $h = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); $laut = $h($hzv['erkannt'][1] ?? '');
        $was = 'Der Patient gehört zu einer anderen Praxis und kommt nur zur Vertretung. ' . self::VERTRETUNG . ' Zurücknehmen geht jederzeit.';
        if (!$an && $laut !== '') return '<div class="ph-fremd ph-vertr" role="note">' . self::svg('arztpraxis') . '<p><strong>HZV bei einer anderen Praxis:</strong> ' . $laut . ' (laut T2med). Kommt der Patient nur zur Vertretung?</p>' . $form('1', '<button class="secondary">Als Vertretungspatient markieren</button>') . self::hilfe($was . ' Die HZV-Vertretung in T2med müssen Sie trotzdem selbst aktivieren.') . '</div>';
        if (!$an) return '<div class="ph-vertr">' . $form('1', '<button class="secondary mit-icon" data-frage="Als Vertretung markieren?">' . self::svg('arztpraxis') . 'Vertretungspatient</button>') . self::hilfe($was) . '</div>';
        return '<div class="ph-fremd ph-vertr" role="note">' . self::svg('arztpraxis') . '<p><strong>Vertretungspatient.</strong> ' . (($hzv['eigen'][0] ?? '') !== '' ? 'Laut T2med ist er aber bei Ihnen in der HZV (' . $h($hzv['eigen'][0]) . '). Kommt er noch zur Vertretung? Sonst zurücknehmen.' : self::VERTRETUNG) . '</p>' . $form('0', '<button class="secondary">Zurücknehmen</button>') . ($hzv === null ? '' : self::vertretungHzv($form, $hzv)) . '</div>';
    }
    /**
     * Gilt die Angabe „HZV bei anderem Arzt“ von Hand im Quartal $q? Erst ab ihrem Quartal, nie gegen eine Teilnahme hier im selben oder in einem späteren Quartal ($eigen) und nicht mehr, sobald T2med in einem späteren Quartal
     * eine andere Praxis nennt ($laut). '' = T2med sagt nichts. Dieselbe Reihenfolge wie Patientenhinweise::einschreibung im Modul Auswertung.
     */
    public static function handZaehlt(string $wert, string $ab, string $q, string $laut, string $eigen): bool { return $wert !== '' && $ab <= $q && ($eigen === '' || $eigen < $ab) && ($laut === '' || $laut <= $ab); }
    /** „HZV bei anderem Arzt“: was gilt und woher es kommt, darunter je Antwort ein Knopf */
    private static function vertretungHzv(\Closure $form, array $hzv): string {
        $h = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); [$lv, $laut, $lq] = $hzv['erkannt']; $wert = $hzv['wert'];
        $gilt = self::handZaehlt($wert, $hzv['ab'], $hzv['q'], $lq, $hzv['eigen'][1]); $o = '';
        $l = ['nein' => 'nein'] + $hzv['vertraege'] + ($wert !== '' ? ['' => 'weiß nicht'] : []); if ($wert !== '' && !isset($l[$wert])) $l = [$wert => $wert] + $l;
        foreach ($l as $w => $name) { $an = $gilt && (string)$w === $wert; $o .= '<button class="vg-chip' . ($an ? ' on' : '') . '" name="hzv" value="' . $h((string)$w) . '"' . ($an ? ' aria-pressed="true"' : '') . '>' . $h((string)$name) . ((string)$w !== '' && (string)$w === $lv ? ' (laut T2med)' : '') . '</button>'; }
        $wahl = $form('hzv', '<input type="hidden" name="war" value="' . $h($wert) . '"><span class="vg-chips">' . $o . '</span>'); $hand = $h((string)($l[$wert] ?? ''));
        $steht = match (true) {
            $gilt => '<strong>' . $hand . '</strong> (von Hand ab ' . self::quartal($hzv['ab']) . ($laut !== '' && $lv !== $wert ? '; laut T2med: ' . $h($laut) : '') . ')',
            $laut !== '' => '<strong>' . $h($laut) . '</strong> (laut T2med' . ($wert !== '' && $lv !== $wert ? '; von Hand ' . self::quartal($hzv['ab']) . ': ' . $hand : '') . ')',
            $wert !== '' => $hand . ' (von Hand ab ' . self::quartal($hzv['ab']) . ', gilt hier nicht)',
            default => '',
        };
        return '<div class="ph-vertr-hzv">' . ($steht === '' ? '<p>HZV bei anderem Arzt?</p>' . $wahl : '<details><summary>HZV bei anderem Arzt: ' . $steht . ' <span class="ph-vertr-mehr">Ändern</span></summary>' . $wahl . '</details>') . '</div>';
    }
    private static function quartal(string $q): string { return $q === '' ? '' : $q[5] . '/' . substr($q, 0, 4); }

    /** Attribute, mit denen core.js die Karte ergänzt; '' ohne sicheren Patienten (Karte bleibt, wie sie ist). Der Patient steht nur hier in der Seite. */
    public static function karteWer(array $p, string $modul, string $csrf): string {
        if (($p['sicher'] ?? true) === false || $csrf === '' || !preg_match('/^[a-z][a-z0-9-]{1,28}$/D', $modul)) return '';
        $nr = ltrim(trim((string)($p['nummer'] ?? '')), '0');
        if (!preg_match('/^[1-9][0-9]{0,11}$/D', $nr)) $nr = '';
        $geb = (string)($p['geburtsdatum'] ?? '');
        if ($geb === '' && preg_match('/geb\. (\d{1,2}\.\d{1,2}\.\d{4})/', (string)($p['info'] ?? ''), $m)) $geb = $m[1];
        $nach = (string)($p['nachname'] ?? '') !== '' ? (string)$p['nachname'] : (string)($p['name'] ?? '');
        $vor = (string)($p['nachname'] ?? '') !== '' ? (string)($p['vorname'] ?? '') : '';
        if ($nr === '' && ($geb === '' || !preg_match('/\pL\S*[\s,]+\S*\pL/u', trim($vor . ' ' . $nach)))) return '';
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES);
        return ' data-pk-wer="' . $h((string)json_encode(['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) . '" data-pk-von="' . $h($modul) . '" data-pk-marke="' . $h($csrf) . '"'
            . (($p['ohne'] ?? []) ? ' data-pk-ohne="' . $h(implode(' ', (array)$p['ohne'])) . '"' : '') . ((string)($p['vorgang'] ?? '') !== '' ? ' data-pk-vorgang="' . $h((string)$p['vorgang']) . '"' : '')
            . (is_array($p['besuch'] ?? null) ? ' data-pk-besuch="' . $h((string)json_encode(['grund' => mb_substr(trim((string)($p['besuch']['grund'] ?? '')), 0, 300), 'dringend' => ($p['besuch']['dringend'] ?? false) === true], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) . '"' : '')
            . (is_array($p['liste'] ?? null) ? ' data-pk-liste="' . $h((string)json_encode(self::listenText($p['liste']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) . '"' : '')
            . (is_array($p['wohnt'] ?? null) ? ' data-pk-wohnt="' . $h((string)json_encode($p['wohnt'], JSON_UNESCAPED_UNICODE)) . '"' : '');
    }

    /** Vorschlag für „Auf die Liste“: ein Text je Zeile, gekürzt auf das, was die Liste annimmt (Kontaktliste::TEXT_MAX). */
    private static function listenText(array $l): array {
        $kurz = static function (mixed $t, int $max = 200): string {
            $t = trim((string)preg_replace('/\s+/u', ' ', is_scalar($t) ? (string)$t : ''));
            return mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 1)) . '…' : $t;
        };
        $auswahl = array_values(array_unique(array_filter(array_map($kurz(...), array_slice(is_array($l['auswahl'] ?? null) ? array_values($l['auswahl']) : [], 0, 20)), 'strlen')));
        return ['text' => $kurz($l['text'] ?? ''), 'woher' => $kurz($l['woher'] ?? '', 60), 'dringend' => ($l['dringend'] ?? false) === true, 'aendern' => ($l['aendern'] ?? false) === true, 'auswahl' => $auswahl] + (($l['eigener'] ?? false) === true ? ['eigener' => true] : []);
    }

    /** Knopf „Patient entfernen“ der Patientenkarte: Mülltonne mit Titel. $attr = weitere Attribute (fertiges HTML), $typ = button oder submit. */
    public static function patientWeg(string $titel = 'Patient entfernen', string $attr = '', string $typ = 'button'): string {
        $t = htmlspecialchars($titel, ENT_QUOTES);
        return '<button type="' . ($typ === 'submit' ? 'submit' : 'button') . '" class="pk-knopf pk-weg pk-symbol" title="' . $t . '" aria-label="' . $t . '"'
            . ($attr !== '' ? ' ' . $attr : '') . '>' . self::svg('loeschen') . '</button>';
    }

    /** Alle Symbole als eine SVG-Datei mit <symbol id="…"> (core/public/assets/symbole.svg) – für Skripte: <svg class="ico"><use href="/assets/symbole.svg#name"/></svg>. */
    public static function sammlung(): string {
        $o = '<svg xmlns="http://www.w3.org/2000/svg">' . "\n";
        foreach (self::ALLE as $name => $pfad) $o .= '<symbol id="' . $name . '" viewBox="0 0 24 24">' . $pfad . '</symbol>' . "\n";
        return $o . '</svg>' . "\n";
    }
}
