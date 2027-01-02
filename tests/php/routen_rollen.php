<?php
declare(strict_types=1);
// Jede Route der Basis mit jeder Rolle: nicht angemeldet, Mitarbeiterin ohne Rechte, Konto mit Basis-Recht „core:zeiten“ (Gruppe MFA),
// Basis-Admin – dazu Admin vor dem Code (Stufe „otp“) und Admin ohne frische Bestätigung.
//
// Aufbau:
//   1. ROUTEN = feste Tabelle „Muster aus Web.php → Aufrufe mit Schutzklasse“.
//   2. test_tabelle_deckt_alle_routen() liest die Routen-Muster aus core/php/Web.php aus und vergleicht sie mit der Tabelle:
//      Eine neue Route ohne Eintrag (oder ein Eintrag ohne Route) lässt den Test scheitern.
//   3. Die übrigen Tests rufen jeden Aufruf mit jeder Rolle auf und prüfen Status und dass eine abgelehnte Anfrage nichts verändert.
//
// Findet der Test eine Lücke, die (noch) nicht behoben ist: in BEKANNTE_LUECKEN eintragen (Schlüssel „rolle METHODE /pfad“ → Grund).
// Die Liste soll leer sein; ein Eintrag, der nicht mehr zutrifft, lässt den Test ebenfalls scheitern (dann streichen).
// Nur erfundene Testdaten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Auth, Modules, Oidc, Response, Starter, Web};

// ---- Schutzklassen ---------------------------------------------------------------------------------------------------
const K_OFFEN = 'offen';            // bewusst ohne Anmeldung erreichbar (Anmeldeseite, Passwort vergessen, Hilfe zum Zertifikat …)
const K_SCHLUESSEL = 'schluessel';  // Schnittstelle mit eigenem Schlüssel (Agent, Starter, OpenID Connect, Prüfung für nginx); ohne Cookie-Sitzung
const K_ANGEMELDET = 'angemeldet';  // jede vollständig angemeldete Person
const K_ZEITEN = 'zeiten';          // Basis-Recht der MFA (core:zeiten, core:patienten bzw. core:texte) oder Basis-Admin
const K_ADMIN = 'admin';            // nur Basis-Admin (mit frischer Bestätigung)

/** Bekannte, noch nicht behobene Lücken: „rolle METHODE /pfad“ → Grund. Soll leer sein. */
const BEKANNTE_LUECKEN = [];

const SETUP = 'Praxisherz-Setup.exe';
const HEX32 = '0123456789abcdef0123456789abcdef';

/**
 * Muster (wie es in Web.php steht) → Liste der Aufrufe [Methode, Pfad, Klasse, Zusätze].
 * Zusätze: 'niemand' = erwarteter Status ohne Anmeldung (bei K_OFFEN/K_SCHLUESSEL Pflicht), 'ok' = erwarteter Status für Berechtigte
 * (Vorgabe 200), 'post' = Formularfelder, 'ausgelassen' = Grund, warum der Aufruf für Berechtigte nicht ausgeführt wird.
 * Platzhalter {uid} = Kontonummer der Mitarbeiterin ohne Rechte.
 */
const ROUTEN = [
    // -- vor der Sitzung (route(), oben) --
    '/_health' => [['GET', '/_health', K_OFFEN, ['niemand' => 200]]],
    '/_starter-pruefen' => [['GET', '/_starter-pruefen', K_SCHLUESSEL, ['niemand' => 401]]],
    '/_starter-pruefen/*' => [['GET', '/_starter-pruefen/kasse', K_SCHLUESSEL, ['niemand' => 401]]],
    '/_agent-pruefen/*' => [['GET', '/_agent-pruefen/telefon', K_SCHLUESSEL, ['niemand' => 403]]],
    '/agent/*' => [['GET', '/agent/gibt-es-nicht', K_SCHLUESSEL, ['niemand' => 401]]],
    '/agent/anmelden' => [['POST', '/agent/anmelden', K_SCHLUESSEL, ['niemand' => 401]]],
    '/agent/sichtschutz' => [['POST', '/agent/sichtschutz', K_SCHLUESSEL, ['niemand' => 403]]],
    '/agent/stempel' => [['POST', '/agent/stempel', K_SCHLUESSEL, ['niemand' => [403, 422]]]],
    '/agent/abholen' => [['POST', '/agent/abholen', K_SCHLUESSEL, ['niemand' => 401]]],
    '/agent/zuordnung' => [['POST', '/agent/zuordnung', K_SCHLUESSEL, ['niemand' => 401]]],
    '/agent/verzeichnis' => [['POST', '/agent/verzeichnis', K_SCHLUESSEL, ['niemand' => 401]]],
    '/agent/karte' => [['POST', '/agent/karte', K_SCHLUESSEL, ['niemand' => 401]]],
    '/agent/ergebnis' => [['POST', '/agent/ergebnis', K_SCHLUESSEL, ['niemand' => 401]]],
    '/agent/zertifikat' => [['POST', '/agent/zertifikat', K_SCHLUESSEL, ['niemand' => 401]]],
    // -- „Unterwegs“ (Hausbesuche am Handy): ab Werk aus, dann überall 404; eingeschaltet eine leere Hülle und eine Schnittstelle mit eigenem Zugang (tests/php/unterwegs.php) --
    '/unterwegs' => [['GET', '/unterwegs', K_OFFEN, ['niemand' => 404]]],
    '/unterwegs/*' => [['GET', '/unterwegs/', K_OFFEN, ['niemand' => 404]], ['GET', '/unterwegs/app.js', K_OFFEN, ['niemand' => 404]], ['POST', '/unterwegs/api/koppeln', K_SCHLUESSEL, ['niemand' => 404]],
        ['POST', '/unterwegs/api/auswahl', K_SCHLUESSEL, ['niemand' => 404]], ['POST', '/unterwegs/api/tour', K_SCHLUESSEL, ['niemand' => 404]], ['POST', '/unterwegs/api/seite', K_SCHLUESSEL, ['niemand' => 404]], ['POST', '/unterwegs/api/abgeben', K_SCHLUESSEL, ['niemand' => 404]]],
    '/starter-arbeitsplatz' => [['POST', '/starter-arbeitsplatz', K_SCHLUESSEL, ['niemand' => 401]], ['GET', '/starter-arbeitsplatz', K_SCHLUESSEL, ['niemand' => 405]]],
    '/starter-notruf' => [['POST', '/starter-notruf', K_SCHLUESSEL, ['niemand' => 401]], ['GET', '/starter-notruf', K_SCHLUESSEL, ['niemand' => 405]]],
    '#^/notruf-stand/([0-9a-f]{32})$#D' => [['GET', '/notruf-stand/' . HEX32, K_SCHLUESSEL, ['niemand' => 404]]],
    '#^/agent/programm/(praxisherz-starter-[a-z0-9-]+(?:\.exe)?)$#D' => [['GET', '/agent/programm/praxisherz-starter-windows-amd64.exe', K_SCHLUESSEL, ['niemand' => 401]]],
    '#^/_auth/([a-z][a-z0-9-]{1,28})$#D' => [['GET', '/_auth/kasse', K_SCHLUESSEL, ['niemand' => 401]]],
    '/.well-known/openid-configuration' => [['GET', '/.well-known/openid-configuration', K_OFFEN, ['niemand' => 200]]],
    '/oidc/jwks' => [['GET', '/oidc/jwks', K_OFFEN, ['niemand' => 200]]],
    '/oidc/token' => [['POST', '/oidc/token', K_SCHLUESSEL, ['niemand' => [400, 401]]], ['GET', '/oidc/token', K_SCHLUESSEL, ['niemand' => 405]]],
    '/oidc/userinfo' => [['GET', '/oidc/userinfo', K_SCHLUESSEL, ['niemand' => 401]]],
    '/sitzung/stand' => [['GET', '/sitzung/stand', K_ANGEMELDET, ['niemand' => 401]]],
    '/notruf' => [['GET', '/notruf', K_ANGEMELDET, ['niemand' => 401]], ['POST', '/notruf', K_ANGEMELDET, ['niemand' => 401, 'ok' => 403, 'eigene_marke' => true]]],
    // -- Seiten ohne vollständige Anmeldung --
    '/anmelden' => [['GET', '/anmelden', K_OFFEN, ['niemand' => 200]], ['POST', '/anmelden', K_OFFEN, ['niemand' => 401, 'post' => ['login' => 'niemand', 'password' => 'falsch']]]],
    '/anmelden/karte' => [['POST', '/anmelden/karte', K_OFFEN, ['niemand' => [200, 403, 404]]]],
    '/anmelden/passkey/optionen' => [['POST', '/anmelden/passkey/optionen', K_OFFEN, ['niemand' => 200]]],
    '/anmelden/passkey' => [['POST', '/anmelden/passkey', K_OFFEN, ['niemand' => [400, 401, 403]]]],
    '/passwort-vergessen' => [['GET', '/passwort-vergessen', K_OFFEN, ['niemand' => 200]], ['POST', '/passwort-vergessen', K_OFFEN, ['niemand' => [200, 429, 503], 'post' => ['email' => 'niemand@example.org']]]],
    '/einrichten' => [['GET', '/einrichten?t=falsch', K_OFFEN, ['niemand' => [400, 403, 404, 410]]], ['POST', '/einrichten', K_OFFEN, ['niemand' => [400, 403, 404, 410], 'post' => ['t' => 'falsch']]]],
    '/abmelden' => [['POST', '/abmelden', K_ANGEMELDET, ['ausgelassen' => 'meldet die Testsitzung ab; ohne CSRF-Marke wird geprüft']]],
    '/wechseln' => [['GET', '/wechseln', K_OFFEN, ['niemand' => 303]]],
    '/hilfe/arbeitsplatz' => [['GET', '/hilfe/arbeitsplatz', K_OFFEN, ['niemand' => 200]]],
    '/hilfe/handy' => [['GET', '/hilfe/handy', K_OFFEN, ['niemand' => 200]], ['GET', '/hilfe/handy?geraet=iphone', K_OFFEN, ['niemand' => 200]]],
    '/hilfe/praxisherz.mobileconfig' => [['GET', '/hilfe/praxisherz.mobileconfig', K_OFFEN, ['niemand' => [200, 404], 'ok' => [200, 404]]]],
    '/arbeitsplatz/koppeln' => [['GET', '/arbeitsplatz/koppeln?code=' . HEX32 . '&weiter=/', K_OFFEN, ['niemand' => 303]]],
    '/uhrzeit/korrigieren' => [['POST', '/uhrzeit/korrigieren', K_ANGEMELDET, ['ok' => 303]]],
    '/uhrzeit/abgleichen' => [['POST', '/uhrzeit/abgleichen', K_ANGEMELDET, ['ok' => [200, 403, 503]]]],
    '/uhrzeit/stellen' => [['POST', '/uhrzeit/stellen', K_ANGEMELDET, ['ok' => [200, 403, 422, 503]]]],
    // Ohne Anmeldung merkt die Basis die Anfrage des Dienstes vor (Tabelle oidc_pending, 10 Minuten) und schickt zur Anmeldung: 'merkt_vor'.
    '/oidc/authorize' => [['GET', '/oidc/authorize', K_ANGEMELDET, ['ok' => [303, 400], 'merkt_vor' => true]]],
    '/oidc/abmelden' => [['GET', '/oidc/abmelden', K_ANGEMELDET], ['POST', '/oidc/abmelden', K_ANGEMELDET, ['ausgelassen' => 'meldet die Testsitzung ab; ohne CSRF-Marke wird geprüft']]],
    '#^/oidc/fortsetzen/([0-9a-f]{32})$#D' => [['GET', '/oidc/fortsetzen/' . HEX32, K_ANGEMELDET, ['ok' => [303, 400, 410]]]],
    '/anmelden/code' => [['GET', '/anmelden/code', K_ANGEMELDET, ['ok' => 404]], ['POST', '/anmelden/code', K_ANGEMELDET, ['ok' => 404]]],
    '/anmelden/code/sms' => [['POST', '/anmelden/code/sms', K_ANGEMELDET, ['ok' => 404]]],
    '/konto/otp' => [],   // Stufe „enroll“ (App einrichten) – die Aufrufe stehen unten bei 'GET /konto/otp' und 'POST /konto/otp'
    '/arbeitsplatz/akte' => [['POST', '/arbeitsplatz/akte', K_ANGEMELDET, ['ok' => 403, 'eigene_marke' => true]]],
    '/patienten/suche' => [['POST', '/patienten/suche', K_ANGEMELDET, ['ok' => 403, 'eigene_marke' => true]]],
    '/patienten/kim-suche' => [['POST', '/patienten/kim-suche', K_ANGEMELDET, ['ok' => 403, 'eigene_marke' => true]]],          // Recht core:patienten, geprüft in kim_kontakt.php
    '/patienten/kim-uebernehmen' => [['POST', '/patienten/kim-uebernehmen', K_ANGEMELDET, ['ok' => 403, 'eigene_marke' => true]]],
    '/patienten/karte' => [['POST', '/patienten/karte', K_ANGEMELDET, ['ok' => 403, 'eigene_marke' => true]]],
    '/patienten/ausdruck/*' => [['GET', '/patienten/ausdruck/' . HEX32, K_ANGEMELDET, ['ok' => [403, 404]]], ['GET', '/patienten/ausdruck/' . HEX32 . '/1', K_ANGEMELDET, ['ok' => [403, 404]]]],          // eigenes Recht core:akte, geprüft in besuchsdruck.php
    '/patienten/akte' => [['POST', '/patienten/akte', K_ANGEMELDET, ['ok' => 403, 'eigene_marke' => true]]],          // eigenes Recht core:akte, geprüft in akte_lesen.php
    '/arbeitsplatz/auswertung-lesen' => [['POST', '/arbeitsplatz/auswertung-lesen', K_ANGEMELDET, ['ok' => 403, 'eigene_marke' => true]]],
    '/arbeitsplatz/auswertung-stand' => [['GET', '/arbeitsplatz/auswertung-stand', K_ANGEMELDET, ['ok' => 404]]],      // eigenes Recht des Moduls, geprüft in t2med_lesen.php
    '/arbeitsplatz/stand' => [['GET', '/arbeitsplatz/stand', K_ANGEMELDET]],
    // -- Tabelle $routes: jede angemeldete Person --
    'GET /' => [['GET', '/', K_ANGEMELDET]],
    'GET /konto' => [['GET', '/konto', K_ANGEMELDET]],
    'POST /neu/gelesen' => [['POST', '/neu/gelesen', K_ANGEMELDET, ['ok' => [200, 303]]]],
    'POST /konto/hinweise' => [['POST', '/konto/hinweise', K_ANGEMELDET, ['ok' => [200, 303]]]],
    'POST /erste-schritte/ausblenden' => [['POST', '/erste-schritte/ausblenden', K_ANGEMELDET, ['ok' => [200, 303]]]],
    'POST /notruf/hinweis' => [['POST', '/notruf/hinweis', K_ANGEMELDET, ['ok' => 303]]],
    'POST /tour/gesehen' => [['POST', '/tour/gesehen', K_ANGEMELDET, ['ok' => [204]]]],
    'GET /hilfe' => [['GET', '/hilfe', K_ANGEMELDET], ['GET', '/hilfe?suche=lizenz', K_ANGEMELDET]],
    '#^/hilfe/([a-z][a-z0-9-]{1,39})$#D' => [['GET', '/hilfe/installation', K_ANGEMELDET], ['GET', '/hilfe/gibt-es-nicht', K_ANGEMELDET, ['ok' => 404]]],
    'GET /patient-oeffnen' => [['GET', '/patient-oeffnen', K_ANGEMELDET]],
    'POST /konto/passwort' => [['POST', '/konto/passwort', K_ANGEMELDET, ['ok' => [303, 403, 422]]]],
    'GET /konto/otp' => [['GET', '/konto/otp', K_ANGEMELDET]],
    'POST /konto/otp' => [['POST', '/konto/otp', K_ANGEMELDET, ['ok' => [303, 422]]]],
    'POST /konto/codes' => [['POST', '/konto/codes', K_ANGEMELDET, ['ausgelassen' => 'ersetzt die Wiederherstellungscodes']]],
    'POST /konto/farbe' => [['POST', '/konto/farbe', K_ANGEMELDET, ['ok' => [200, 303, 422], 'post' => ['farbe' => '3']]]],
    'POST /konto/email' => [['POST', '/konto/email', K_ANGEMELDET, ['ausgelassen' => 'braucht den Mailversand']]],
    'POST /konto/handy' => [['POST', '/konto/handy', K_ANGEMELDET, ['ok' => [200, 303, 422], 'post' => ['handy' => '']]]],
    'POST /konto/t2med' => [['POST', '/konto/t2med', K_ANGEMELDET, ['ok' => [200, 303, 422], 'post' => ['aktion' => 'loeschen']]]],
    'POST /konto/drucken' => [['POST', '/konto/drucken', K_ANGEMELDET, ['ok' => [303, 422], 'post' => ['bon' => '']]]],
    'POST /konto/arbeitsplatz' => [['POST', '/konto/arbeitsplatz', K_ANGEMELDET, ['ok' => 303, 'post' => ['platz' => '']]]],
    'POST /konto/name' => [['POST', '/konto/name', K_ANGEMELDET, ['ok' => [200, 303, 422], 'post' => ['display' => 'Carla Beispiel']]]],
    'POST /konto/email-code' => [['POST', '/konto/email-code', K_ANGEMELDET, ['ok' => [303, 422], 'post' => ['code' => '0000000000000000']]]],
    'POST /konto/geraete' => [['POST', '/konto/geraete', K_ANGEMELDET, ['ausgelassen' => 'meldet Geräte ab']]],
    'POST /konto/passkey/optionen' => [['POST', '/konto/passkey/optionen', K_ANGEMELDET, ['ok' => [200, 303]]]],
    'POST /konto/passkey' => [['POST', '/konto/passkey', K_ANGEMELDET, ['ok' => [303, 400, 403]]]],
    'POST /konto/passkey/entfernen' => [['POST', '/konto/passkey/entfernen', K_ANGEMELDET, ['ok' => [303, 400, 403, 404]]]],
    'GET /bestaetigen' => [['GET', '/bestaetigen', K_ANGEMELDET]],
    'POST /bestaetigen' => [['POST', '/bestaetigen', K_ANGEMELDET, ['ausgelassen' => 'zählt Fehlversuche des Kontos']]],
    'GET /forum' => [['GET', '/forum', K_ANGEMELDET, ['ok' => [200, 409]]]],
    'POST /forum' => [['POST', '/forum', K_ANGEMELDET, ['ok' => [303, 409]]]],
    'POST /bestaetigen/passkey/optionen' => [['POST', '/bestaetigen/passkey/optionen', K_ANGEMELDET, ['ok' => [200, 400, 403, 404, 409]]]],
    'POST /bestaetigen/passkey' => [['POST', '/bestaetigen/passkey', K_ANGEMELDET, ['ok' => [400, 401, 403]]]],
    // -- Öffnungszeiten: Basis-Recht core:zeiten --
    '/verwaltung/zeiten' => [
        ['GET', '/verwaltung/zeiten', K_ZEITEN], ['GET', '/verwaltung/zeiten?ansicht=woche', K_ZEITEN], ['GET', '/verwaltung/zeiten?ansicht=feiertage', K_ZEITEN],
        ['GET', '/verwaltung/zeiten?ansicht=praxen', K_ZEITEN], ['GET', '/verwaltung/zeiten?ansicht=dienst', K_ZEITEN], ['GET', '/verwaltung/zeiten?ansicht=aushang', K_ZEITEN],
        ['GET', '/verwaltung/zeiten?neu=1', K_ZEITEN],
        // Die Liste der Urlaube dürfen alle Angemeldeten lesen (Wunsch des Nutzers, Basis beta.114).
        ['GET', '/verwaltung/zeiten?ansicht=urlaube', K_ANGEMELDET],
        ['POST', '/verwaltung/zeiten', K_ZEITEN, ['post' => ['aktion' => 'notdienst', 'notdienst' => 'Erfundener Hinweis 116117'], 'ok' => 303]],
        ['POST', '/verwaltung/zeiten?ansicht=urlaube', K_ZEITEN, ['post' => ['aktion' => 'praxis-loeschen', 'id' => 'gibtesnicht'], 'ausgelassen' => 'gleiche Route wie oben; hier nur die Ablehnung trotz „ansicht=urlaube“']],
    ],
    '/verwaltung/zeiten/aushang.pdf' => [['GET', '/verwaltung/zeiten/aushang.pdf?e=beispiel', K_ZEITEN]],
    '/verwaltung/zeiten/vertretung.pdf' => [['GET', '/verwaltung/zeiten/vertretung.pdf?p=x', K_ZEITEN, ['ok' => 404]]],
    // -- Texte und Signatur: Basis-Recht core:texte (Gruppe MFA hat es auch) --
    '/verwaltung/texte' => [
        ['GET', '/verwaltung/texte', K_ZEITEN], ['GET', '/verwaltung/texte?weg=fax&neu=1', K_ZEITEN],
        ['POST', '/verwaltung/texte', K_ZEITEN, ['post' => ['aktion' => 'signatur', 'signatur' => 'Ihr Praxisteam'], 'ok' => 303]],
    ],
    // -- Verzeichnis der Verarbeitungstätigkeiten: Basis-Recht core:verarbeitungen, das die Gruppe MFA nicht von Haus aus hat --
    '/verwaltung/verarbeitungen' => [
        ['GET', '/verwaltung/verarbeitungen', K_ZEITEN, ['ok' => [403, 200]]], ['GET', '/verwaltung/verarbeitungen?ansicht=druck', K_ZEITEN, ['ok' => [403, 200]]],
        ['POST', '/verwaltung/verarbeitungen', K_ZEITEN, ['post' => ['aktion' => 'allgemein', 'beauftragt' => ''], 'ok' => [403, 303]]],
    ],
    // -- Patientenverzeichnis: Basis-Recht core:patienten (Gruppe MFA hat es auch) --
    '/verwaltung/patienten*' => [
        ['GET', '/verwaltung/patienten', K_ZEITEN], ['GET', '/verwaltung/patienten?art=fest', K_ZEITEN], ['GET', '/verwaltung/patienten?ansicht=einlesen', K_ZEITEN],
        ['GET', '/verwaltung/patienten?ansicht=einstellungen', K_ZEITEN], ['GET', '/verwaltung/patienten?neu=1', K_ZEITEN],
        ['POST', '/verwaltung/patienten', K_ZEITEN, ['post' => ['aktion' => 'einstellungen', 'ortsvorwahl' => '030'], 'ok' => 303]],
        ['POST', '/verwaltung/patienten/einlesen?von=0&gesamt=10', K_ZEITEN, ['ok' => 422]], ['POST', '/verwaltung/patienten/einlesen/lesen', K_ZEITEN, ['ok' => 422]],
        ['POST', '/verwaltung/patienten/privat?von=0&gesamt=10', K_ZEITEN, ['ok' => 422]], ['POST', '/verwaltung/patienten/privat/lesen', K_ZEITEN, ['ok' => 422]],
        ['POST', '/verwaltung/patienten/hzv?von=0&gesamt=10', K_ZEITEN, ['ok' => 422]], ['POST', '/verwaltung/patienten/hzv/lesen', K_ZEITEN, ['ok' => 422]],
        ['GET', '/verwaltung/patienten?ansicht=ueberfaellig', K_ZEITEN], ['GET', '/verwaltung/patienten/liste-druck?id=1', K_ZEITEN, ['ok' => 404]],
        ['POST', '/verwaltung/patienten', K_ZEITEN, ['post' => ['aktion' => 'liste-erledigt', 'id' => '999999'], 'ok' => 422]],
        ['GET', '/verwaltung/patienten/auskunft?id=1&a=1', K_ZEITEN, ['ok' => 404]], ['POST', '/verwaltung/patienten/auskunft', K_ZEITEN, ['ok' => 422]],
        ['POST', '/verwaltung/patienten', K_ZEITEN, ['post' => ['aktion' => 'auskunft-speichern', 'rid' => '999999'], 'ok' => 422]],
        ['GET', '/verwaltung/patienten/gibt-es-nicht', K_ZEITEN, ['ok' => 404]],
    ],
    // -- Recall: Basis-Recht core:recall (Gruppe MFA hat es auch) --
    '/verwaltung/recall*' => [
        ['GET', '/verwaltung/recall', K_ZEITEN], ['GET', '/verwaltung/recall?ansicht=einstellungen', K_ZEITEN], ['GET', '/verwaltung/recall?neu=1', K_ZEITEN], ['GET', '/verwaltung/recall?anlass=1', K_ZEITEN],
        ['POST', '/verwaltung/recall', K_ZEITEN, ['post' => ['aktion' => 'anhalten'], 'ok' => 303]],
        ['GET', '/verwaltung/recall/gibt-es-nicht', K_ZEITEN, ['ok' => 404]],
    ],
    '/verwaltung/recall/einlesen' => [['POST', '/verwaltung/recall/einlesen?von=0&gesamt=10', K_ZEITEN, ['ok' => 422]]],
    '/verwaltung/recall/einlesen/lesen' => [['POST', '/verwaltung/recall/einlesen/lesen', K_ZEITEN, ['ok' => 422]]],
    // -- Hausbesuche: Basis-Recht core:hausbesuche (Gruppe MFA hat es auch) --
    '/verwaltung/hausbesuche*' => [
        ['GET', '/verwaltung/hausbesuche', K_ZEITEN], ['GET', '/verwaltung/hausbesuche?neu=1', K_ZEITEN], ['GET', '/verwaltung/hausbesuche?ansicht=einstellungen', K_ZEITEN], ['GET', '/verwaltung/hausbesuche/druck', K_ZEITEN], ['GET', '/verwaltung/hausbesuche?ansicht=handy', K_ZEITEN],
        ['POST', '/verwaltung/hausbesuche', K_ZEITEN, ['post' => ['aktion' => 'handy-koppeln'], 'ok' => 422]],
        ['POST', '/verwaltung/hausbesuche', K_ZEITEN, ['post' => ['aktion' => 'erledigt', 'id' => '999999'], 'ok' => 422]],
        ['GET', '/verwaltung/hausbesuche?ansicht=ausdrucke', K_ZEITEN, ['ok' => [403, 200]]], ['POST', '/verwaltung/hausbesuche', K_ZEITEN, ['post' => ['aktion' => 'ausdruck-zuordnen'], 'ok' => [403, 422]]], ['POST', '/verwaltung/hausbesuche', K_ZEITEN, ['post' => ['aktion' => 'ausdruck-einst'], 'ok' => [403, 303]]],
        ['GET', '/verwaltung/hausbesuche/gibt-es-nicht', K_ZEITEN, ['ok' => 404]],
    ],
    // -- Entfernung und Wegegeldzone: Recht auf das Verzeichnis (r…) bzw. die Hausbesuche (b…); die Einstellung ändern nur Admins (tests/php/entfernung.php) --
    '/verwaltung/entfernung' => [['POST', '/verwaltung/entfernung', K_ZEITEN, ['post' => ['aktion' => 'weg', 'von' => 'r999999'], 'ok' => 404]], ['POST', '/verwaltung/entfernung', K_ZEITEN, ['post' => ['aktion' => 'weg', 'von' => 'b999999'], 'ok' => 404]]],
    '/patienten/wahl' => [['GET', '/patienten/wahl?q=muster', K_ZEITEN]],
    // -- Verwaltung: nur Basis-Admin (admin()) --
    '/verwaltung/*' => [['GET', '/verwaltung/gibt-es-nicht', K_ADMIN, ['ok' => 404]], ['POST', '/verwaltung/gibt-es-nicht', K_ADMIN, ['ausgelassen' => 'nur Ablehnung']]],
    '#^/verwaltung/(benutzer|gruppen)(/|$)#' => [],   // keine eigene Route: Wache um die Routen für Benutzer und Gruppen (siehe dort)
    '/verwaltung/benutzer' => [['GET', '/verwaltung/benutzer', K_ADMIN], ['POST', '/verwaltung/benutzer', K_ADMIN, ['post' => ['login' => 'eindringling', 'display' => 'Erika Beispiel', 'admin' => '1'], 'ausgelassen' => 'legt ein Konto an']]],
    '/verwaltung/benutzer/neu' => [['GET', '/verwaltung/benutzer/neu', K_ADMIN]],
    '/verwaltung/gruppen' => [['GET', '/verwaltung/gruppen', K_ADMIN], ['GET', '/verwaltung/gruppen?neu=1', K_ADMIN],
        ['POST', '/verwaltung/gruppen', K_ADMIN, ['post' => ['aktion' => 'speichern', 'name' => 'Eindringlinge', 'modul_admin' => ['kasse'], 'recht' => ['core:zeiten']], 'ausgelassen' => 'ändert Gruppen']]],
    '/verwaltung/zustaendigkeiten' => [['GET', '/verwaltung/zustaendigkeiten', K_ADMIN], ['POST', '/verwaltung/zustaendigkeiten', K_ADMIN, ['post' => ['aktion' => 'speichern', 'id' => '0', 'name' => 'DMP'], 'ok' => 303]]],
    '/verwaltung/vertretung' => [['GET', '/verwaltung/vertretung', K_ADMIN], ['POST', '/verwaltung/vertretung', K_ADMIN, ['post' => ['v' => []], 'ok' => 303]]],
    '#^/verwaltung/benutzer/(\d{1,9})(/link|/loeschen)?$#D' => [
        ['GET', '/verwaltung/benutzer/{uid}', K_ADMIN],
        ['POST', '/verwaltung/benutzer/{uid}', K_ADMIN, ['post' => ['display' => 'Carla', 'admin' => '1', 'active' => '1'], 'ausgelassen' => 'ändert ein Konto']],
        ['POST', '/verwaltung/benutzer/{uid}/link', K_ADMIN, ['ausgelassen' => 'löscht das Passwort des Kontos']],
        ['POST', '/verwaltung/benutzer/{uid}/loeschen', K_ADMIN, ['ausgelassen' => 'löscht das Konto']],
    ],
    '/verwaltung/assistent' => [['GET', '/verwaltung/assistent', K_ADMIN], ['POST', '/verwaltung/assistent', K_ADMIN, ['post' => ['aktion' => 'fertig'], 'ausgelassen' => 'ändert die Einrichtung']]],
    '/verwaltung/sicherheit' => [['GET', '/verwaltung/sicherheit', K_ADMIN], ['GET', '/verwaltung/sicherheit?bereich=diagnose', K_ADMIN], ['GET', '/verwaltung/sicherheit?bereich=viren', K_ADMIN], ['GET', '/verwaltung/sicherheit?bereich=karten', K_ADMIN],
        ['POST', '/verwaltung/sicherheit', K_ADMIN, ['ausgelassen' => 'zeigt nur die Seite; hier nur die Ablehnung']]],
    '/verwaltung/sicherheit/diagnose.txt' => [['GET', '/verwaltung/sicherheit/diagnose.txt', K_ADMIN]],
    '/verwaltung/passwortregeln' => [['POST', '/verwaltung/passwortregeln', K_ADMIN, ['post' => ['laenge' => '8'], 'ausgelassen' => 'ändert die Passwortregeln']]],
    '/verwaltung/karten' => [['POST', '/verwaltung/karten', K_ADMIN, ['post' => ['aktion' => 'einstellungen', 'an' => '1'], 'ausgelassen' => 'ändert die Kartenanmeldung']]],
    '/verwaltung/zugang' => [['GET', '/verwaltung/zugang', K_ADMIN], ['POST', '/verwaltung/zugang', K_ADMIN, ['post' => ['login_personen' => '1'], 'ausgelassen' => 'ändert den Zugang']]],
    '/verwaltung/protokoll' => [['GET', '/verwaltung/protokoll', K_ADMIN]],
    '/verwaltung/firewall' => [['GET', '/verwaltung/firewall', K_ADMIN, ['ok' => [200, 503]]], ['POST', '/verwaltung/firewall', K_ADMIN, ['post' => ['netze' => '192.0.2.0/24'], 'ausgelassen' => 'ändert die Firewall']]],
    '/verwaltung/firewall/bestaetigen' => [['POST', '/verwaltung/firewall/bestaetigen', K_ADMIN, ['ausgelassen' => 'ändert die Firewall']]],
    '/verwaltung/firewall/einschalten' => [['POST', '/verwaltung/firewall/einschalten', K_ADMIN, ['ausgelassen' => 'schaltet die Firewall ein']]],
    '/verwaltung/firewall/aus' => [['POST', '/verwaltung/firewall/aus', K_ADMIN, ['ausgelassen' => 'schaltet die Firewall aus']]],
    '/verwaltung/lizenz' => [['GET', '/verwaltung/lizenz', K_ADMIN], ['POST', '/verwaltung/lizenz', K_ADMIN, ['post' => ['aktion' => 'schluessel', 'schluessel' => 'PH-ERFUNDEN-0000'], 'ausgelassen' => 'ändert die Lizenz']]],
    '/verwaltung/updates' => [['GET', '/verwaltung/updates', K_ADMIN, ['ok' => [200, 503]]], ['POST', '/verwaltung/updates', K_ADMIN, ['post' => ['aktion' => 'installieren'], 'ausgelassen' => 'startet ein Update']]],
    '/verwaltung/module' => [['GET', '/verwaltung/module', K_ADMIN, ['ok' => [200, 503]]], ['POST', '/verwaltung/module', K_ADMIN, ['post' => ['aktion' => 'entfernen', 'modul' => 'kasse'], 'ausgelassen' => 'entfernt ein Modul']]],
    '/verwaltung/verbindungen' => [['GET', '/verwaltung/verbindungen', K_ADMIN, ['ok' => [200, 503]]], ['POST', '/verwaltung/verbindungen', K_ADMIN, ['post' => ['aktion' => 'sms', 'schluessel' => 'erfunden'], 'ausgelassen' => 'ändert Zugangsdaten']]],
    '/verwaltung/verbindungen/avv' => [['GET', '/verwaltung/verbindungen/avv?v=sms', K_ADMIN, ['ok' => [200, 404]]]],
    '/verwaltung/t2med' => [['GET', '/verwaltung/t2med', K_ADMIN, ['ok' => [200, 503]]]],
    '/verwaltung/t2med/stand' => [['GET', '/verwaltung/t2med/stand', K_ADMIN, ['ok' => [200, 503]]]],
    '/verwaltung/t2med/lesen' => [['POST', '/verwaltung/t2med/lesen', K_ADMIN, ['post' => ['aktion' => 'lesen'], 'ok' => [422, 503]]]],
    '/verwaltung/t2med/verzeichnis' => [['POST', '/verwaltung/t2med/verzeichnis', K_ADMIN, ['post' => ['aktion' => 'an'], 'ok' => [422, 503]]]],
    '/verwaltung/t2med/hinweise' => [['POST', '/verwaltung/t2med/hinweise', K_ADMIN, ['post' => ['aktion' => 'an'], 'ok' => [422, 503]]]],
    '/verwaltung/t2med/datensicherung' => [['POST', '/verwaltung/t2med/datensicherung', K_ADMIN, ['post' => ['aktion' => 'suchen', 'pc' => 'x'], 'ok' => [422, 503]]]],
    '/verwaltung/verbindungen/freischaltung' => [['POST', '/verwaltung/verbindungen/freischaltung', K_ADMIN, ['post' => ['aktion' => 'stand'], 'ok' => [422, 503]]]],
    '/verwaltung/t2med/zuordnung' => [['POST', '/verwaltung/t2med/zuordnung', K_ADMIN, ['post' => ['aktion' => 'laden'], 'ok' => [422, 503]]]],
    '/verwaltung/t2med/rechnungen' => [['POST', '/verwaltung/t2med/rechnungen', K_ADMIN, ['post' => ['aktion' => 'an'], 'ok' => [422, 503]]]],
    '/verwaltung/t2med/auswertung' => [['POST', '/verwaltung/t2med/auswertung', K_ADMIN, ['post' => ['aktion' => 'an'], 'ok' => [422, 503]]]],
    '/verwaltung/t2med/probelesen' => [['GET', '/verwaltung/t2med/probelesen', K_ADMIN, ['ok' => [200, 503]]], ['POST', '/verwaltung/t2med/probelesen', K_ADMIN, ['post' => ['nachname' => 'Test'], 'ok' => [422, 503]]]],
    '/verwaltung/t2med/gdt/alle.zip' => [['GET', '/verwaltung/t2med/gdt/alle.zip', K_ADMIN, ['ok' => [200, 404]]]],
    '#^/verwaltung/t2med/gdt/([a-z0-9-]{1,31})\.json$#D' => [['GET', '/verwaltung/t2med/gdt/kasse.json', K_ADMIN, ['ok' => [200, 404]]]],
    '/verwaltung/schutz' => [['POST', '/verwaltung/schutz', K_ADMIN, ['post' => ['aktion' => 'bestaetigen', 'punkt' => 'router'], 'ok' => 303]]],
    '/verwaltung/wartung' => [['POST', '/verwaltung/wartung', K_ADMIN, ['post' => ['aktion' => 'aufraeumen', 'punkte' => ['pakete']], 'ausgelassen' => 'räumt den Server auf']]],
    '/verwaltung/neustart' => [['GET', '/verwaltung/neustart', K_ADMIN], ['POST', '/verwaltung/neustart', K_ADMIN, ['post' => ['aktion' => 'neustart'], 'ausgelassen' => 'startet den Server neu']]],
    '/verwaltung/praxis' => [['GET', '/verwaltung/praxis', K_ADMIN], ['POST', '/verwaltung/praxis', K_ADMIN, ['post' => ['name' => 'Praxis Eindringling'], 'ausgelassen' => 'ändert die Praxisdaten']]],
    '/verwaltung/server' => [['GET', '/verwaltung/server', K_ADMIN], ['POST', '/verwaltung/server', K_ADMIN, ['post' => ['name' => 'eindringling.example.org'], 'ausgelassen' => 'ändert den Servernamen']]],
    '/verwaltung/sso' => [['GET', '/verwaltung/sso', K_ADMIN], ['POST', '/verwaltung/sso', K_ADMIN, ['post' => ['aktion' => 'neu', 'name' => 'Dienst', 'redirect' => 'https://dienst.example.org/cb'], 'ausgelassen' => 'legt einen Dienst an']]],
    '/verwaltung/arbeitsplaetze' => [['GET', '/verwaltung/arbeitsplaetze', K_ADMIN, ['ok' => 303]], ['POST', '/verwaltung/arbeitsplaetze', K_ADMIN, ['post' => ['aktion' => 'erneuern'], 'ausgelassen' => 'erneuert den Starter-Schlüssel']]],
    '#^/verwaltung/arbeitsplaetze/(windows|macos|linux)\.zip$#D' => [['GET', '/verwaltung/arbeitsplaetze/windows.zip', K_ADMIN, ['ok' => [200, 404, 500, 503]]], ['GET', '/verwaltung/arbeitsplaetze/macos.zip', K_ADMIN, ['ok' => [200, 404, 500, 503]]],
        ['GET', '/verwaltung/arbeitsplaetze/linux.zip', K_ADMIN, ['ok' => [200, 404, 500, 503]]]],
    '/verwaltung/arbeitsplaetze/<SETUP_DATEI>' => [['GET', '/verwaltung/arbeitsplaetze/' . SETUP, K_ADMIN, ['ok' => [200, 404, 500, 503]]]],
    '/verwaltung/drucker' => [['GET', '/verwaltung/drucker', K_ADMIN, ['ok' => [200, 503]]], ['POST', '/verwaltung/drucker', K_ADMIN, ['post' => ['aktion' => 'entfernen', 'name' => 'Empfang'], 'ausgelassen' => 'ändert Drucker']]],
    '/verwaltung/uebersichten' => [['GET', '/verwaltung/uebersichten?ansicht=mails', K_ADMIN], ['POST', '/verwaltung/uebersichten', K_ADMIN, ['post' => ['aktion' => 'neu'], 'ok' => 303]]],
    '/verwaltung/einrichtung' => [['GET', '/verwaltung/einrichtung', K_ADMIN, ['ok' => [200, 503]]], ['POST', '/verwaltung/einrichtung', K_ADMIN, ['post' => ['erledigt' => 'ca'], 'ausgelassen' => 'hakt Einrichtungspunkte ab']]],
    '/verwaltung/sicherung' => [['GET', '/verwaltung/sicherung', K_ADMIN, ['ok' => [200, 503]]], ['POST', '/verwaltung/sicherung', K_ADMIN, ['post' => ['aktion' => 'jetzt'], 'ausgelassen' => 'startet eine Sicherung']]],
    '/verwaltung/sicherung/export' => [['GET', '/verwaltung/sicherung/export', K_ADMIN, ['ok' => [200, 404, 500, 503]]]],
    '/verwaltung/sicherung/blatt' => [['GET', '/verwaltung/sicherung/blatt', K_ADMIN, ['ok' => [200, 404, 500, 503]]]],
];

// ---- Routen aus der Quelle lesen ---------------------------------------------------------------------------------------

/** Alle Routen-Muster, auf die Web.php den Pfad der Anfrage prüft. @return array<string,int> Muster → Zeile */
function routen_aus_quelle(): array {
    $aus = [];
    foreach ((array)file(dirname(__DIR__, 2) . '/core/php/Web.php') as $nr => $zeile) {
        $funde = [];
        if (preg_match_all("/'((?:GET|POST) \\/[^']*)'\\s*=>\\s*fn\\(/", $zeile, $m)) $funde = $m[1];                                   // Tabelle $routes
        if (preg_match("/^\\s*case '(\\/[^']*)':/", $zeile, $m)) $funde[] = $m[1];                                                    // switch ($r->path)
        if (preg_match_all("/\\\$r->path === '(\\/[^']*)'( \\. self::SETUP_DATEI)?/", $zeile, $m, PREG_SET_ORDER)) foreach ($m as $x) $funde[] = $x[1] . (isset($x[2]) ? '<SETUP_DATEI>' : '');
        if (preg_match_all("/in_array\\(\\\$r->path, \\[([^\\]]*)\\]/", $zeile, $m)) foreach ($m[1] as $liste) { preg_match_all("/'(\\/[^']*)'/", $liste, $l); foreach ($l[1] as $p) $funde[] = $p; }
        if (preg_match_all("/preg_match\\('(#\\^\\/[^']*)', \\\$r->path/", $zeile, $m)) foreach ($m[1] as $p) $funde[] = $p;
        if (preg_match_all("/str_starts_with\\(\\\$r->path, '(\\/[^']*)'\\)/", $zeile, $m)) foreach ($m[1] as $p) $funde[] = $p . '*';
        foreach ($funde as $p) $aus[$p] ??= $nr + 1;
    }
    return $aus;
}

function test_tabelle_deckt_alle_routen(): void {
    $quelle = routen_aus_quelle();
    check(count($quelle) >= 80, 'Routen aus Web.php nicht gelesen (nur ' . count($quelle) . ') – Erkennung in routen_aus_quelle() anpassen');
    $fehlt = array_diff_key($quelle, ROUTEN);
    check(!$fehlt, 'Neue Route ohne Eintrag in der Tabelle ROUTEN (Schutzklasse festlegen): ' . implode(', ', array_map(fn($p) => $p . ' (Web.php:' . $fehlt[$p] . ')', array_keys($fehlt))));
    $zuviel = array_diff_key(ROUTEN, $quelle);
    check(!$zuviel, 'Eintrag in ROUTEN ohne Route in Web.php (streichen oder Muster anpassen): ' . implode(', ', array_keys($zuviel)));
    check(Web::SETUP_DATEI === SETUP, 'Name der Setup-Datei geändert');
    // Jeder Aufruf passt zu seinem Muster – sonst prüfte der Test eine andere Route, als die Tabelle behauptet.
    foreach (ROUTEN as $muster => $aufrufe) {
        foreach ($aufrufe as [$methode, $pfad]) {
            $p = (string)parse_url(str_replace('{uid}', '7', $pfad), PHP_URL_PATH);
            $passt = match (true) {
                $muster[0] === '#' => preg_match($muster, $p) === 1,
                str_starts_with($muster, 'GET ') || str_starts_with($muster, 'POST ') => $muster === $methode . ' ' . $p,
                str_ends_with($muster, '*') => str_starts_with($p, substr($muster, 0, -1)),
                default => $p === str_replace('<SETUP_DATEI>', SETUP, $muster),
            };
            check($passt, "Aufruf $methode $pfad passt nicht zum Muster $muster");
        }
    }
}

// ---- Umgebung und Rollen -----------------------------------------------------------------------------------------------

/** Umgebung mit allen Rollen. @return array{env: Env, uid: int, rollen: array<string,Browser>} */
function rr_umgebung(): array {
    static $einmal = null;   // eine Umgebung für alle Tests (Anmeldungen sind teuer); jede Prüfung vergleicht den Stand vor und nach ihrer Anfrage
    return $einmal ??= rr_umgebung_bauen();
}

function rr_umgebung_bauen(): array {
    $env = new Env();
    $crt = $env->dir . '/server.crt';
    exec('openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($env->dir . '/k.key') . ' -out ' . escapeshellarg($crt) . ' -subj /CN=praxisherz.example.org -days 2 2>/dev/null', $o, $code);
    check($code === 0 && is_file($crt), 'Testzertifikat nicht erzeugt');
    copy($crt, $env->dir . '/ca.crt');
    $starter = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $crt);
    $oidc = new Oidc($env->db, $env->users, $env->secrets, $env->config);
    $web = static function (Browser $b) use ($env, $starter, $oidc): void {
        // Ein Auth je Browser: Der Konstruktor rechnet jedes Mal einen Passwort-Prüfwert (0,3 s) – bei über tausend Anfragen zu langsam.
        $auth = new Auth($env->db, $env->users, $env->audit, $b->ip);
        $b->web = fn() => new Web($env->config, $env->db, $env->users, $auth, $env->passkeys, $env->modules, $env->audit,
            static fn(string $uri) => '<svg xmlns="http://www.w3.org/2000/svg"/>', null, null, null, null, null, null, $oidc, null, null, $starter);
    };
    // Basis-Admin „anna“ (mit Code, frisch bestätigt). Als Erste anlegen: Das erste Konto wird sonst von selbst Admin.
    [$admin] = admin_browser($env, 'anna');
    $web($admin);
    // Mitarbeiterin ohne Gruppe und ohne Rechte.
    [$uid] = $env->user('carla');
    check($env->users->roles($uid) === [] && $env->users->basisRechte($uid) === [] && $env->users->access($uid) === [], 'Konto ohne Rechte hat Rechte');
    // Mitarbeiterin der Gruppe MFA: hat von Haus aus das Basis-Recht core:zeiten.
    [$zid] = $env->user('dora');
    $env->users->setRoles($zid, ['MFA']);
    check($env->users->basisRechte($zid) === ['zeiten', 'patienten', 'recall', 'hausbesuche', 'texte'], 'Gruppe MFA ohne Rechte core:zeiten, core:patienten, core:recall, core:hausbesuche und core:texte');
    $rollen = ['admin' => $admin];
    foreach (['mitarbeiterin' => 'carla', 'zeiten' => 'dora'] as $rolle => $login) {
        $b = new Browser($env); $web($b);
        $b->post('/anmelden', ['login' => $login, 'password' => 'Wiesen-Blume-Fahrrad-7']);
        check($b->last->status === 303 && $b->last->header('Location') === '/', "$login nicht angemeldet");
        $b->get('/konto');
        check($b->last->status === 200 && $b->csrf !== '', "$login: keine Sitzungsmarke");
        $rollen[$rolle] = $b;
    }
    // Zweiter Admin „bert“: einmal nur mit Passwort (Stufe „otp“, Code fehlt), einmal vollständig, aber ohne frische Bestätigung.
    [$bid, $geheim] = $env->user('bert', true, otp: true);
    $vor = new Browser($env); $web($vor);
    $vor->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($vor->last->header('Location') === '/anmelden/code', 'Admin ohne Code nicht in Stufe otp');
    $vor->follow();
    $rollen['admin-vor-code'] = $vor;
    $alt = new Browser($env); $web($alt);
    $alt->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $alt->follow();
    $alt->post('/anmelden/code', ['code' => code_now($geheim)]);
    check($alt->last->status === 303 && $alt->last->header('Location') === '/', 'zweiter Admin nicht angemeldet');
    $alt->get('/konto');
    $env->db->query('UPDATE sessions SET confirmed_at=0 WHERE user_id=? AND stage=?', [$bid, 'full']);
    $rollen['admin-unbestaetigt'] = $alt;
    $niemand = new Browser($env, '192.0.2.77'); $web($niemand);   // eigene Adresse: Fehlversuche ohne Anmeldung bremsen die anderen Rollen nicht
    $rollen = ['niemand' => $niemand] + $rollen;
    return ['env' => $env, 'uid' => $uid, 'rollen' => $rollen];
}

/** Alle Aufrufe der Tabelle als flache Liste. @return list<array{0:string,1:string,2:string,3:array}> */
function rr_aufrufe(int $uid): array {
    $aus = [];
    foreach (ROUTEN as $aufrufe) foreach ($aufrufe as $a) $aus[] = [$a[0], str_replace('{uid}', (string)$uid, $a[1]), $a[2], $a[3] ?? []];
    return $aus;
}

/** Stand, den eine abgelehnte Anfrage nicht ändern darf: Datenbank (ohne Sitzungen und Bremsen) und Dateien (Protokoll, Aufträge an Dienste). */
function rr_stand(Env $env): array {
    $aus = [];
    foreach ($env->db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if (in_array($t, ['sessions', 'throttle'], true)) continue;
        $zeilen = $env->db->query('SELECT * FROM "' . $t . '"')->fetchAll(PDO::FETCH_ASSOC);
        // Flüchtiges der Sitzung selbst (Rückmeldung, Ziel nach der Anmeldung, Bremsen) zählt nicht als Aktion.
        if ($t === 'settings') $zeilen = array_values(array_filter($zeilen, fn($z) => !preg_match('/^(flash|next|bremse|throttle|sperre)[:.]/', (string)$z['key'])));
        $aus['tabelle ' . $t] = md5((string)json_encode($zeilen));
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($env->dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile() || preg_match('/\.(db|sqlite)(-wal|-shm|-journal)?$/', $f->getFilename())) continue;
        $aus['datei ' . substr($f->getPathname(), strlen($env->dir))] = md5_file($f->getPathname());
    }
    return $aus;
}

function rr_unterschied(array $vor, array $nach): string {
    $d = [];
    foreach ($vor + $nach as $k => $_) if (($vor[$k] ?? null) !== ($nach[$k] ?? null)) $d[] = $k;
    return implode(', ', $d);
}

/** Sammelt Verstöße; bekannte Lücken werden abgehakt statt gemeldet. */
final class Befunde {
    /** @var list<string> */
    public array $neu = [];
    /** @var array<string,true> */
    public array $bekannt = [];
    public int $geprueft = 0;
    /** @var array<string,true> über alle Tests: bekannte Lücken, die noch bestehen */
    public static array $gesehen = [];
    public function pruefe(bool $ok, string $rolle, string $methode, string $pfad, string $text): void {
        $this->geprueft++;
        if ($ok) return;
        $k = "$rolle $methode $pfad";
        if (isset(BEKANNTE_LUECKEN[$k])) { $this->bekannt[$k] = self::$gesehen[$k] = true; return; }
        $this->neu[] = "$k: $text";
    }
    public function abschluss(string $was): void {
        check(!$this->neu, count($this->neu) . " Verstöße ($was):\n  " . implode("\n  ", $this->neu));
        check($this->geprueft > 0, "$was: nichts geprüft");
    }
}

function rr_passt(Response $r, int|array $erwartet): bool { return in_array($r->status, (array)$erwartet, true); }
function rr_zur_anmeldung(Response $r): bool { return $r->status === 303 && preg_match('#^/anmelden(\?|$)#', (string)$r->header('Location')) === 1; }
function rr_kurz(Response $r): string { return 'HTTP ' . $r->status . ($r->header('Location') !== null ? ' → ' . $r->header('Location') : ''); }

/** Anfrage; POST wahlweise mit gültiger Marke der Sitzung, ohne Marke oder mit falscher. */
function rr_anfrage(Browser $b, string $methode, string $pfad, array $zus, string $marke = 'gueltig', array $kopf = []): Response {
    if ($methode === 'GET') return $b->get($pfad, $kopf);
    $csrf = match ($marke) { 'gueltig' => $b->csrf, 'ohne' => '', default => str_repeat('0', 64) };
    $merk = $b->csrf;
    $r = $b->req('POST', $pfad, ($zus['post'] ?? []) + ($csrf !== '' ? ['csrf' => $csrf] : []), $kopf);
    $b->csrf = $merk;   // die Marke der Sitzung behalten, auch wenn die Antwortseite keine enthält
    return $r;
}

// ---- Die Prüfungen -----------------------------------------------------------------------------------------------------

/** Ohne Anmeldung: Weiterleitung zur Anmeldung bzw. 401/403 – außer bewusst öffentliche Routen; nie eine Aktion. */
function test_nicht_angemeldet(): void {
    ['env' => $env, 'uid' => $uid, 'rollen' => $rollen] = rr_umgebung();
    $b = $rollen['niemand'];
    $bef = new Befunde();
    foreach (rr_aufrufe($uid) as [$methode, $pfad, $klasse, $zus]) {
        if ($klasse === K_OFFEN || $klasse === K_SCHLUESSEL) {
            check(isset($zus['niemand']), "$methode $pfad: erwarteter Status ohne Anmeldung fehlt in der Tabelle");
            $r = rr_anfrage($b, $methode, $pfad, $zus);
            $bef->pruefe(rr_passt($r, $zus['niemand']), 'niemand', $methode, $pfad, 'erwartet ' . implode('/', (array)$zus['niemand']) . ', bekommen ' . rr_kurz($r));
            if ($klasse === K_SCHLUESSEL) $bef->pruefe($r->status !== 200 && $r->status !== 204, 'niemand', $methode, $pfad, 'Schnittstelle antwortet ohne Schlüssel mit ' . $r->status);
            $b->cookie = null;   // eine begonnene Anmeldung (z. B. Passkey-Abfrage) nicht in die nächste Anfrage tragen
            continue;
        }
        $vor = rr_stand($env);
        $r = rr_anfrage($b, $methode, $pfad, $zus);
        $ok = isset($zus['niemand']) ? rr_passt($r, $zus['niemand']) : (rr_zur_anmeldung($r) || in_array($r->status, [401, 403], true));
        $bef->pruefe($ok, 'niemand', $methode, $pfad, 'ohne Anmeldung erreichbar: ' . rr_kurz($r));
        $d = rr_unterschied($vor, rr_stand($env));
        if (!empty($zus['merkt_vor'])) $d = $d === 'tabelle oidc_pending' ? '' : $d;
        $bef->pruefe($d === '', 'niemand', $methode, $pfad, 'ohne Anmeldung etwas verändert: ' . $d);
        $bef->pruefe($b->cookie === null, 'niemand', $methode, $pfad, 'Sitzung ohne Anmeldung bekommen');
        $b->cookie = null;
    }
    // Die öffentliche Hilfeseite zeigt ohne Anmeldung keine Verwaltung (Starter-Schlüssel, Liste der Arbeitsplätze).
    $r = $b->get('/hilfe/arbeitsplatz');
    $bef->pruefe(!str_contains($r->body, 'name="csrf"') && !str_contains($r->body, '/verwaltung/arbeitsplaetze'), 'niemand', 'GET', '/hilfe/arbeitsplatz', 'öffentliche Hilfeseite zeigt Verwaltungsteile');
    $bef->abschluss('nicht angemeldet');
}

/** Schnittstellen mit eigenem Schlüssel: Eine Browser-Sitzung (auch die eines Admins) ersetzt den Schlüssel nicht. */
function test_schluessel_schnittstellen_kennen_keine_sitzung(): void {
    ['env' => $env, 'uid' => $uid, 'rollen' => $rollen] = rr_umgebung();
    $bef = new Befunde();
    $b = $rollen['admin'];
    foreach (rr_aufrufe($uid) as [$methode, $pfad, $klasse, $zus]) {
        if ($klasse !== K_SCHLUESSEL || str_starts_with($pfad, '/_auth/')) continue;
        $r = rr_anfrage($b, $methode, $pfad, $zus);
        $bef->pruefe(rr_passt($r, $zus['niemand']), 'admin', $methode, $pfad, 'Admin-Sitzung statt Schlüssel angenommen: ' . rr_kurz($r));
    }
    // Prüfung für nginx (/_auth/<modul>): nur vollständig Angemeldete mit Zugang zum Modul.
    foreach (['niemand' => 401, 'admin-vor-code' => 401, 'mitarbeiterin' => 403] as $rolle => $status) {
        $r = $rollen[$rolle]->get('/_auth/kasse');
        $bef->pruefe($r->status === $status && $r->header('X-Praxisherz-Benutzer') === null, $rolle, 'GET', '/_auth/kasse', "erwartet $status, bekommen " . rr_kurz($r));
    }
    $bef->pruefe($rollen['mitarbeiterin']->get('/_auth/gibtesnicht')->status === 404, 'mitarbeiterin', 'GET', '/_auth/gibtesnicht', 'unbekanntes Modul nicht 404');
    $env->users->setAccess($uid, 'kasse', false, ['paid']);
    $r = $rollen['mitarbeiterin']->get('/_auth/kasse');
    $bef->pruefe($r->status === 204 && $r->header('X-Praxisherz-Rolle') === 'mitarbeiter' && $r->header('X-Praxisherz-Rechte') === 'paid', 'mitarbeiterin', 'GET', '/_auth/kasse', 'mit Zugang: ' . rr_kurz($r));
    $bef->abschluss('Schnittstellen mit Schlüssel');
}

/** Mitarbeiterin ohne Rechte und Konto mit core:zeiten: Verwaltung nie 200, nie eine Aktion; Öffnungszeiten nur mit Recht. */
function test_mitarbeiterin_und_zeiten_recht(): void {
    ['env' => $env, 'uid' => $uid, 'rollen' => $rollen] = rr_umgebung();
    $bef = new Befunde();
    foreach (['mitarbeiterin', 'zeiten'] as $rolle) {
        $b = $rollen[$rolle];
        foreach (rr_aufrufe($uid) as [$methode, $pfad, $klasse, $zus]) {
            if ($klasse === K_OFFEN || $klasse === K_SCHLUESSEL) continue;
            $darf = $klasse === K_ANGEMELDET || ($klasse === K_ZEITEN && $rolle === 'zeiten');
            if (!$darf) {
                $vor = rr_stand($env);
                $r = rr_anfrage($b, $methode, $pfad, $zus);   // POST mit gültiger Marke der eigenen Sitzung: Es darf allein am Recht scheitern.
                $bef->pruefe($r->status === 403, $rolle, $methode, $pfad, 'ohne Recht nicht abgelehnt: ' . rr_kurz($r));
                // Die Ablehnung kommt von der Rechteprüfung, nicht von einer (im Test) ungültigen Marke.
                check(!str_contains($r->body, 'veraltet'), "$rolle $methode $pfad: an der CSRF-Marke gescheitert – der Test prüft so das Recht nicht");
                $bef->pruefe(!str_contains($r->body, 'name="csrf"'), $rolle, $methode, $pfad, 'Ablehnung enthält ein Formular');
                $bef->pruefe(($d = rr_unterschied($vor, rr_stand($env))) === '', $rolle, $methode, $pfad, 'trotz Ablehnung etwas verändert: ' . $d);
                continue;
            }
            if (isset($zus['ausgelassen'])) continue;
            $r = rr_anfrage($b, $methode, $pfad, $zus);
            $bef->pruefe(rr_passt($r, $zus['ok'] ?? 200), $rolle, $methode, $pfad, 'erwartet ' . implode('/', (array)($zus['ok'] ?? 200)) . ', bekommen ' . rr_kurz($r));
        }
        // Die Urlaubsliste ohne Recht ist nur lesbar: keine Formulare zum Ändern.
        if ($rolle === 'mitarbeiterin') {
            $r = $b->get('/verwaltung/zeiten?ansicht=urlaube');
            $bef->pruefe($r->status === 200 && !str_contains($r->body, 'action="/verwaltung/zeiten"'), $rolle, 'GET', '/verwaltung/zeiten?ansicht=urlaube', 'Urlaubsliste ohne Recht enthält ein Formular zum Ändern');
        }
        // Seitenleiste und Startseite bieten ohne Admin-Rolle keine Einrichtung an.
        $r = $b->get('/');
        $bef->pruefe($r->status === 200 && !str_contains($r->body, 'href="/verwaltung/benutzer"') && !str_contains($r->body, 'href="/verwaltung/sicherheit"'), $rolle, 'GET', '/', 'Startseite verlinkt die Verwaltung');
        check($b->get('/konto')->status === 200, "$rolle: Sitzung nach dem Durchlauf verloren");
    }
    // Die abgelehnten Aufrufe haben wirklich nichts bewirkt.
    check($env->users->byLogin('eindringling') === null, 'Konto „eindringling“ wurde angelegt');
    check((int)$env->users->find($uid)['admin'] === 0 && $env->users->find($uid)['password_hash'] !== '', 'Konto der Mitarbeiterin verändert');
    check(!isset((new Praxisherz\Core\Groups($env->db, $env->modules))->all()['Eindringlinge']), 'Gruppe „Eindringlinge“ wurde angelegt');
    check($env->config->practice === 'Praxis Beispiel', 'Praxisname geändert');
    $bef->abschluss('Mitarbeiterin und core:zeiten');
}

/** Basis-Admin: jede Seite erreichbar (die Tabelle zeigt also auf echte Routen); zerstörerische Aktionen werden nicht ausgelöst. */
function test_admin_erreicht_alles(): void {
    ['uid' => $uid, 'rollen' => $rollen] = rr_umgebung();
    $bef = new Befunde();
    $b = $rollen['admin'];
    foreach (rr_aufrufe($uid) as [$methode, $pfad, $klasse, $zus]) {
        if ($klasse === K_OFFEN || $klasse === K_SCHLUESSEL || isset($zus['ausgelassen'])) continue;
        $r = rr_anfrage($b, $methode, $pfad, $zus);
        $ok = $zus['ok'] ?? 200;
        $bef->pruefe(rr_passt($r, $ok), 'admin', $methode, $pfad, 'erwartet ' . implode('/', (array)$ok) . ', bekommen ' . rr_kurz($r));
        if ($klasse !== K_ANGEMELDET || $methode === 'GET') $bef->pruefe($r->status !== 403, 'admin', $methode, $pfad, 'Admin abgelehnt');
    }
    check($b->get('/verwaltung/benutzer')->status === 200, 'Admin: Sitzung nach dem Durchlauf verloren');
    $bef->abschluss('Administrator');
}

/** POST ohne gültige CSRF-Marke oder von fremder Herkunft: abgelehnt, für jede Rolle, ohne Wirkung. */
function test_post_ohne_csrf_marke(): void {
    ['env' => $env, 'uid' => $uid, 'rollen' => $rollen] = rr_umgebung();
    $bef = new Befunde();
    foreach (['mitarbeiterin', 'zeiten', 'admin'] as $rolle) {
        $b = $rollen[$rolle];
        foreach (rr_aufrufe($uid) as [$methode, $pfad, $klasse, $zus]) {
            if ($methode !== 'POST' || $klasse === K_SCHLUESSEL) continue;
            foreach (['ohne', 'falsch'] as $marke) {
                if ($klasse === K_OFFEN) continue;
                $vor = rr_stand($env);
                $r = rr_anfrage($b, $methode, $pfad, $zus, $marke);
                $bef->pruefe($r->status === 403, $rolle, $methode, $pfad, "Marke $marke nicht abgelehnt: " . rr_kurz($r));
                $bef->pruefe(($d = rr_unterschied($vor, rr_stand($env))) === '', $rolle, $methode, $pfad, "Marke $marke: trotzdem etwas verändert: " . $d);
            }
            // Fremde Herkunft (anderer Ursprung im Browser), trotz gültiger Marke; gilt auch für die öffentlichen Formulare.
            $vor = rr_stand($env);
            $r = rr_anfrage($b, $methode, $pfad, $zus, 'gueltig', ['origin' => 'https://evil.example']);
            $bef->pruefe($r->status === 403, $rolle, $methode, $pfad, 'fremde Herkunft nicht abgelehnt: ' . rr_kurz($r));
            $bef->pruefe(($d = rr_unterschied($vor, rr_stand($env))) === '', $rolle, $methode, $pfad, 'fremde Herkunft: trotzdem etwas verändert: ' . $d);
            $r = rr_anfrage($b, $methode, $pfad, $zus, 'gueltig', ['origin' => null]);
            $bef->pruefe($r->status === 403, $rolle, $methode, $pfad, 'ohne Herkunftsangabe nicht abgelehnt: ' . rr_kurz($r));
        }
        check($b->get('/konto')->status === 200, "$rolle: Sitzung nach dem Durchlauf verloren (Abmelden ohne Marke hat gewirkt?)");
    }
    // Andere Methoden gibt es nicht.
    foreach (['PUT', 'DELETE', 'PATCH'] as $m) {
        $r = $rollen['admin']->req($m, '/verwaltung/benutzer/' . $uid, ['csrf' => $rollen['admin']->csrf]);
        $bef->pruefe($r->status === 405, 'admin', $m, '/verwaltung/benutzer/' . $uid, 'Methode nicht abgelehnt: ' . rr_kurz($r));
    }
    check($env->users->find($uid) !== null, 'Konto gelöscht');
    $bef->abschluss('POST ohne CSRF-Marke');
}

/** Admin vor dem Code (nur Passwort) und Admin ohne frische Bestätigung: keine Verwaltung, keine Aktion. */
function test_admin_ohne_code_und_ohne_bestaetigung(): void {
    ['env' => $env, 'uid' => $uid, 'rollen' => $rollen] = rr_umgebung();
    $bef = new Befunde();
    $vorCode = $rollen['admin-vor-code'];
    $alt = $rollen['admin-unbestaetigt'];
    foreach (rr_aufrufe($uid) as [$methode, $pfad, $klasse, $zus]) {
        if ($klasse === K_OFFEN || $klasse === K_SCHLUESSEL) continue;
        $p = (string)parse_url($pfad, PHP_URL_PATH);
        // Stufe „otp“: alles führt zur Code-Eingabe. Ausnahmen: die Code-Eingabe selbst, Abmelden (ohne Marke erlaubt, solange nicht
        // vollständig angemeldet), die Restzeit der Sitzung, die Uhr-Korrektur (eigener Test uhrzeit.php) und der Einstieg für OpenID Connect.
        if (!in_array($p, ['/anmelden/code', '/anmelden/code/sms', '/abmelden', '/sitzung/stand', '/notruf', '/uhrzeit/korrigieren', '/uhrzeit/abgleichen', '/uhrzeit/stellen', '/oidc/authorize', '/oidc/abmelden'], true)) {
            $vor = rr_stand($env);
            $r = rr_anfrage($vorCode, $methode, $pfad, $zus);
            $bef->pruefe($r->status === 303 && $r->header('Location') === '/anmelden/code', 'admin-vor-code', $methode, $pfad, 'ohne Code erreichbar: ' . rr_kurz($r));
            $bef->pruefe(($d = rr_unterschied($vor, rr_stand($env))) === '', 'admin-vor-code', $methode, $pfad, 'ohne Code etwas verändert: ' . $d);
        }
        // Ohne frische Bestätigung: Verwaltung führt zur Bestätigung (Passwort und Code), nichts wird ausgeführt.
        if ($klasse === K_ADMIN) {
            $vor = rr_stand($env);
            $r = rr_anfrage($alt, $methode, $pfad, $zus);
            $bef->pruefe($r->status === 303 && str_starts_with((string)$r->header('Location'), '/bestaetigen?weiter='), 'admin-unbestaetigt', $methode, $pfad, 'ohne Bestätigung erreichbar: ' . rr_kurz($r));
            $bef->pruefe(($d = rr_unterschied($vor, rr_stand($env))) === '', 'admin-unbestaetigt', $methode, $pfad, 'ohne Bestätigung etwas verändert: ' . $d);
        }
    }
    $r = $vorCode->get('/anmelden/code');
    check($r->status === 200, 'Admin vor dem Code: Code-Eingabe nicht mehr erreichbar (' . $r->status . ')');
    $bef->abschluss('Admin ohne Code bzw. ohne Bestätigung');
}

/** Jede bekannte Lücke muss noch bestehen – sonst den Eintrag streichen. Läuft als letzter Test (Reihenfolge der Datei). */
function test_zz_bekannte_luecken_bestehen_noch(): void {
    $weg = array_diff_key(BEKANNTE_LUECKEN, Befunde::$gesehen);
    check(!$weg, 'Bekannte Lücke besteht nicht mehr – Eintrag in BEKANNTE_LUECKEN streichen: ' . implode(', ', array_keys($weg)));
    foreach (BEKANNTE_LUECKEN as $k => $grund) echo "\nBEKANNTE LÜCKE (noch offen): $k – $grund";
}

run_tests();
