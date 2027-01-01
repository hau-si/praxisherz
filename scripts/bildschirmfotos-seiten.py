import asyncio, pathlib, re, sys, urllib.parse
from playwright.async_api import TimeoutError as Zeitablauf, async_playwright
# Bildschirmfotos aller Seiten mit erfundenen Daten (Aufruf durch scripts/bildschirmfotos.sh): python3 scripts/bildschirmfotos-seiten.py <Zielordner> <Datenordner> [Name …]
# Benötigt Playwright für Python und Chrome/Chromium. Die Vorschau-Server startet bildschirmfotos.sh.
import datetime, json, os, shutil, socket, subprocess, tempfile, time
OUT = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else 'docs/screenshots')
D = pathlib.Path(sys.argv[2] if len(sys.argv) > 2 else '/tmp/bilder-daten')   # Datenordner aus scripts/bildschirmfotos.sh
B = 'file://' + str((D / 'seiten').resolve()) + '/'
L = 'http://127.0.0.1:' + os.environ.get('BASIS_PORT', '8097')
K = 'http://127.0.0.1:' + os.environ.get('KASSE_PORT', '8099')
M = 'http://127.0.0.1:' + os.environ.get('MODUL_PORT', '8098')
H = 'http://127.0.0.1:' + os.environ.get('HOMEPAGE_PORT', '8096')
P = json.loads((D / 'patient.json').read_text()) if (D / 'patient.json').exists() else {}   # Links des Patienten (init-patient.php)
F = 'http://127.0.0.1:' + os.environ.get('BRIEFKASTEN_PORT', '8095')
# Augenblick der Vorschau (libfaketime in bildschirmfotos.sh): Der Browser bekommt dieselbe Uhrzeit wie die Server
JETZT = time.time() + int(os.environ.get('BILDER_VERSATZ') or 0)
TAG = time.strftime('%Y%m%d', time.localtime(JETZT))
shots = [
  # Basis: eigenständige Seiten aus bildschirmfotos.php (B), lebendige Seiten mit Skript (L)
  ('anmelden', B+'anmelden.html', 1000, 760), ('start', L+'/', 1440, 1480), ('einrichtung', B+'einrichtung.html', 1200, 1150),
  ('starter', B+'starter.html', 1200, 820), ('verbindungen', B+'verbindungen.html', 1200, 1130), ('updates', B+'updates.html', 1200, 820),
  ('benutzer', B+'benutzer.html', 1200, 820), ('gruppen', B+'gruppen.html', 1200, 1000), ('konto', B+'konto.html', 1200, 960),
  ('zeiten', B+'zeiten-planer.html', 1440, 1250), ('feiertage', B+'feiertage.html', 1280, 900), ('bereitschaftsdienst', B+'bereitschaftsdienst.html', 1280, 900),
  ('aushang', B+'aushang.html', 1280, 1000), ('karten', B+'karten.html', 1280, 900),
  ('schutz', B+'schutz.html', 1280, 1850), ('zustaendigkeiten', B+'zustaendigkeiten.html', 1280, 760),
  ('patienten', L+'/verwaltung/patienten?art=patient&id=5', 1440, 1000), ('patientenuebersicht', M+'/verwaltung/patienten?ansicht=uebersicht&id=1', 1440, 1040),
  ('hausbesuche', L+'/verwaltung/hausbesuche', 1440, 1040), ('hausbesuche-handy', L+'/verwaltung/hausbesuche', 430, 932), ('recall', L+'/verwaltung/recall', 1440, 800),
  # Kasse
  ('kasse-start', K+'/kasse/', 1440, 900), ('kasse-vorgaenge', K+'/kasse/vorgaenge', 1440, 900), ('kasse-einstellungen', K+'/kasse/einstellungen', 1440, 1000),
  ('kasse-ablage', K+'/kasse/einstellungen#s-invoice_export', 1100, 900),
  ('kasse-versand-mail', K+'/kasse/', 1440, 900), ('kasse-versand-post', K+'/kasse/', 1440, 900), ('kasse-sammelversand', K+'/kasse/', 1440, 900),
  ('kasse-igel', K+'/kasse/', 1440, 900), ('kasse-goae', K+'/kasse/', 1440, 1000), ('weg-der-rechnung', None, 1400, 690), ('architektur', None, 1600, 900),
  ('kalender-tag', None, 1440, 1330), ('kalender-woche', None, 1440, 920), ('kalender-jahr', None, 1440, 1000), ('kalender-vergeben', None, 1440, 1206), ('kalender-ausfall', None, 1440, 1110), ('kalender-telefonliste', None, 1440, 1240), ('kalender-warteliste', None, 1440, 900),
  ('auswertung-start', M+'/auswertung/uebersicht', 1440, 1100), ('auswertung-patienten', M+'/auswertung/', 1440, 1050), ('auswertung-dmp', M+'/auswertung/dmp', 1440, 1230),
  ('auswertung-bescheide', M+'/auswertung/bescheide', 1440, 1384), ('auswertung-ziffern', M+'/auswertung/ziffern', 1440, 1062), ('auswertung-vergleich', M+'/auswertung/ziffern?ansicht=vergleich', 1440, 1100),  ('auswertung-einlesen', M+'/auswertung/einlesen', 1440, 900),
  # Zuschläge und Vorhaltepauschale rechnen erst ab dem geprüften 4. Quartal 2026: aufnehmen mit BILDER_ZEIT="2027-01-12 10:42" bash scripts/bildschirmfotos.sh docs/screenshots auswertung-zuschlaege auswertung-vorhaltepauschale
  ('auswertung-zuschlaege', M+'/auswertung/zuschlaege?q=2026-4', 1440, 1320), ('auswertung-vorhaltepauschale', M+'/auswertung/zuschlaege?q=2026-4&ansicht=voraussetzungen', 1440, 1700),
  ('terminzettel', M+'/terminzettel/', 1280, 1990),
  ('signatur-vorgaenge', M+'/signatur/', 1440, 1080), ('signatur-pads', M+'/signatur/einstellungen', 1440, 1000), ('signatur-software', M+'/signatur/einstellungen', 1440, 900),
  ('signatur-editor', M+'/signatur/editor', 1440, 1000),
  ('qm-lesemappe', M+'/qm/?als=carla', 1440, 820), ('qm-handbuch', M+'/qm/handbuch?d=2', 1440, 1000), ('qm-dokument', M+'/qm/dokument/2?als=carla', 1440, 1000),
  ('qm-editor', M+'/qm/dokument/2?bearbeiten=1', 1440, 1100), ('qm-import', M+'/qm/import', 1440, 900), ('qm-befragung', M+'/qm/befragung', 1440, 1400),
  ('qm-kuehlschrank', M+'/qm/kuehlschrank', 1440, 1500), ('qm-fehlerbuch', M+'/qm/fehler?e=700002', 1440, 1080), ('qm-besprechung', M+'/qm/besprechung', 1440, 1400),
  ('qm-brett', M+'/qm/brett', 1440, 800), ('qm-gefaehrdung', M+'/qm/gefaehrdung', 1440, 900),
  ('tasks-start', M+'/tasks/?als=carla', 1440, 1040), ('tasks-team', M+'/tasks/team', 1440, 900), ('tasks-geraete', M+'/tasks/geraete', 1440, 960),
  ('tasks-bestellung', M+'/tasks/bestellung?als=carla', 1280, 900), ('tasks-vorrat', M+'/tasks/vorrat?als=carla', 1440, 860),
  ('tasks-ablaeufe', M+'/tasks/ablaeufe?ablauf=1&als=carla', 1280, 900), ('tasks-raster', M+'/tasks/raster', 1440, 900),
  ('personal-team', M+'/personal/team?id=1&reiter=vertrag', 1440, 1000), ('personal-fristen', M+'/personal/team?ansicht=fristen', 1280, 900),
  ('personal-urlaub', M+'/personal/urlaub', 1440, 1100), ('personal-dienstplan', M+'/personal/dienstplan', 1440, 1000), ('personal-start', M+'/personal/?als=carla', 1280, 900),
  ('personal-zeiten', M+'/personal/team?ansicht=zeiten', 1280, 800), ('personal-bewerbungen', M+'/personal/team?ansicht=bewerbungen&b=1', 1440, 1000),
  ('personal-lehrpraxis', M+'/personal/team?ansicht=lehrpraxis', 1440, 1000), ('personal-verbandbuch', M+'/personal/verbandbuch?e=4&als=carla', 1440, 1000),
  ('telefon-vorgaenge', M+'/telefon/', 1720, 1000), ('telefon-rezept', M+'/telefon/?id=' + TAG + '_103000_web-0a1b2c3e', 1720, 900),
  ('telefon-anfrage', M+'/telefon/?id=' + TAG + '_101500_web-0a1b2c3d', 1720, 1000), ('telefon-email', M+'/telefon/?id=' + TAG + '_104000_mail-0a1b2c3d4e5f', 1720, 1480),
  ('telefon-statistik', M+'/telefon/statistik', 1280, 1130), ('telefon-anlage', M+'/telefon/anlage', 1440, 900), ('telefon-einstellungen', M+'/telefon/einstellungen?b=rufnummern', 1440, 1000),
  ('telefon-sprachablauf', M+'/telefon/sprachmenue', 1280, 1300), ('telefon-anrufe', M+'/telefon/anrufe', 1440, 830), ('telefon-rufgruppen', M+'/telefon/rufgruppen', 1280, 860),
  ('telefon-tasten', M+'/telefon/einstellungen?b=tasten', 1440, 1000),
  ('dokumente-start', M+'/dokumente/?id=1', 1720, 1150), ('dokumente-lesen', M+'/dokumente/?id=1', 1720, 1000), ('dokumente-antwort', M+'/dokumente/?id=9&antwort=1', 1720, 1100),
  ('dokumente-mitteilen', M+'/dokumente/vidieren?id=4', 1720, 1180), ('dokumente-fristen', M+'/dokumente/?bereich=frist&id=17', 1720, 1000), ('dokumente-emails', M+'/dokumente/emails?als=carla', 1720, 950),
  ('dokumente-ausgang', M+'/dokumente/ausgang?id=1', 1720, 1000), ('dokumente-merkblaetter', M+'/dokumente/merkblaetter', 1440, 900), ('dokumente-einstellungen', M+'/dokumente/einstellungen', 1280, 900),
  ('doku-gespraech', M+'/doku/?s=' + '4711'.zfill(32), 1440, 1330), ('doku-aufgaben', M+'/doku/aufgaben', 1440, 760),
  ('sono-start', M+'/sono/?id=3', 1440, 1100), ('sono-vergleich', M+'/sono/?id=3&vgl=2', 1440, 1000), ('sono-geraete', M+'/sono/einstellungen?g=1', 1280, 1250),
  ('sono-bausteine', M+'/sono/bausteine?art=abdomen', 1440, 1000),
  ('fragebogen-start', M+'/fragebogen/', 1440, 1000), ('fragebogen-warnzeichen', M+'/fragebogen/?warn=1', 1440, 1000), ('fragebogen-editor', M+'/fragebogen/vorlagen?id=1', 1440, 1200),
  ('fragebogen-scores', M+'/fragebogen/scores', 1440, 1000), ('fragebogen-score-editor', M+'/fragebogen/vorlagen?art=scores&score=1', 1440, 1000),
  ('fragebogen-handy', P.get('bogen'), 390, 844), ('fragebogen-tablet', P.get('tablet'), 1024, 768),
  ('homepage-stellen', H+'/stellen/', 1000, 850), ('homepage-bewerbung', H+'/stellen/', 1000, 1400),
  ('homepage-mitteilungen', M+'/homepage/', 1440, 900), ('homepage-anfrage', None, 1440, 1100), ('homepage-oeffnungszeiten', M+'/homepage/oeffnungszeiten', 1440, 1100),
]

# Kalender: eigene Vorschauen mit fester Uhrzeit, denn die Terminzeiten liegen um 10 Uhr. Bild → (Beispieldaten, Seite); Beispieldaten → (Uhrzeit, Schalter von init-kalender.php, weitere Daten)
KALENDER = {'kalender-tag': ('online', '/'), 'kalender-woche': ('arten', '/woche'), 'kalender-jahr': ('jahr', '/jahr'), 'kalender-vergeben': ('arten', '/vergeben'), 'kalender-ausfall': ('ausfall', '/ausfall'), 'kalender-telefonliste': ('liste', '/telefonliste'), 'kalender-warteliste': ('warte', '/warteliste')}
# Uhrzeit allein gilt am Tag der Aufnahme; das Jahr hat Beispieldaten für 2027 und nennt deshalb den Tag dazu
KALENDER_DATEN = {'online': ('10:17', 'ONLINE', ''), 'arten': ('09:32', 'BUCHUNG', 'patientin'), 'jahr': ('2027-01-12 09:40', 'JAHR', ''), 'ausfall': ('09:40', 'ONLINE', 'init-kalender-ausfall.php'), 'liste': ('09:40', 'ONLINE', 'init-kalender-ausfall.php'),
                  'warte': ('09:32', 'ZEITEN', 'init-kalender-warteliste.php')}
ROOT = pathlib.Path(__file__).resolve().parent.parent
# Patientin mit Handynummer und Einwilligung; Blutabnahme nur bis 9 Uhr, damit die Auswahl ins Bild passt
PATIENTIN = r'''require "core/php/Verzeichnis.php"; $v = "Praxisherz\\Core\\Verzeichnis"; $v::$ordner = $argv[1];
$rid = $v::speichern(0, ["nummer" => "4805", "vorname" => "Lena", "nachname" => "Musterfrau", "geburt" => "06.03.1991", "geschlecht" => "female", "tel" => ["0151 23456785"], "tel_art" => [""], "email" => "lena@example.org"], "patient");
$v::versicherungSetzen($rid, "hzv", "Anna Beispiel"); $v::einwilligungSetzen($rid, "ja", "fragebogen", "Fragebogen", null, "sms");
require "core/php/modul/Praxisherz.php"; require "modules/kalender/src/bootstrap.php"; PraxisherzKalender\Speicher::$data = $argv[2] . "/kalender";
$art = PraxisherzKalender\Speicher::zeile("SELECT kennung FROM terminarten WHERE name = 'Blutabnahme'")["kennung"];
PraxisherzKalender\Terminarten::zeitenSpeichern(new PraxisherzModul("kalender", [], $argv[2] . "/verbindungen", $argv[2] . "/schluessel"), $art, array_fill_keys(["mo", "di", "mi", "do", "fr"], "8-9"));
PraxisherzKalender\T2medSperre::bestaetigen("", "Carla Muster");'''
def kalender_starten(namen, server):
    """Vorschau-Server je Satz Beispieldaten starten; gibt Bild → Adresse zurück. server sammelt (Prozess, Ordner) zum Beenden."""
    urls, ziel = {}, {}
    for name in namen:
        daten, seite = KALENDER[name]
        if daten not in ziel:
            uhr, schalter, mehr = KALENDER_DATEN[daten]
            d = tempfile.mkdtemp(prefix='kalender-')
            jetzt = subprocess.run(['date', '-d', uhr if ' ' in uhr else time.strftime('%Y-%m-%d ', time.localtime(JETZT)) + uhr, '+%s'], env={**os.environ, 'TZ': 'Europe/Berlin'}, capture_output=True, text=True, check=True).stdout.strip()
            env = {**os.environ, 'VORSCHAU_DATEN': d, 'PRAXISHERZ_KALENDER_JETZT': jetzt, 'VORSCHAU_KALENDER_' + schalter: '1', 'VORSCHAU_KALENDER_AUSFALL': 'eingetragen' if daten == 'liste' else '', 'PHP_CLI_SERVER_WORKERS': '3',
                   'PRAXISHERZ_PATIENTEN_ORDNER': d + '/patienten', 'PRAXISHERZ_PATIENTEN_MELDUNGEN': d + '/meldungen'}
            php = lambda *a: subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', *a], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL)  # noqa: E731,B023
            php('scripts/modul-vorschau/init.php')
            if mehr == 'patientin': php('-r', PATIENTIN, d + '/patienten', d)
            elif mehr: php('scripts/modul-vorschau/' + mehr)
            pathlib.Path(d + '/telefon/plaetze.json').write_text('{"anna": "203"}')   # eigenes Telefon gewählt, sonst verlangt „Anrufen“ zuerst eines
            with socket.socket() as s:
                s.bind(('127.0.0.1', 0)); port = s.getsockname()[1]
            server.append((subprocess.Popen(['php', '-d', 'date.timezone=Europe/Berlin', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env, stdout=subprocess.DEVNULL,
                                            stderr=subprocess.DEVNULL, start_new_session=True), d))
            ziel[daten] = f'http://127.0.0.1:{port}/kalender'
        urls[name] = ziel[daten] + seite
    return urls
def kalender_beenden(server):
    for p, d in server:
        os.killpg(p.pid, 15); p.wait(10); shutil.rmtree(d, ignore_errors=True)

# Online-Anfrage auf einer erfundenen Praxis-Homepage: Fenster des WordPress-Plugins (gerendert mit dem nachgebauten WordPress der Tests,
# Schlüssel erfunden – abgeschickt wird nichts). Die Angaben passen zum Anliegen „Jonas Beispiel“ in init-fax-telefon.php (Bild telefon-anfrage).
def anfrage_seite():
    import subprocess, tempfile, shutil
    root = pathlib.Path(__file__).resolve().parent.parent
    plugin = root / 'modules/homepage/wordpress/praxisherz-hinweise'
    php = ("require $argv[1] . '/modules/homepage/tests/wp-nachbau.php'; require $argv[1] . '/modules/homepage/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';"
           " update_option('praxisherz_anfrage', ['schluessel' => base64_encode('PHQ1' . str_repeat(chr(1), 1216)), 'arten' => ['rezept', 'ueberweisung', 'sonstiges'],"
           " 'knopf' => true, 'termin' => 'https://termine.example.org/praxis']); echo praxisherz_anfrage_knopf();")
    knopf = subprocess.run(['php', '-r', php, str(root)], capture_output=True, text=True, check=True).stdout
    d = pathlib.Path(tempfile.mkdtemp(prefix='anfrage-'))
    for f in ('anfrage.css', 'anfrage.js'): shutil.copy(plugin / f, d / f)
    (d / 'index.html').write_text(f'''<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Hausarztpraxis Dr. med. Erika Beispiel</title><link rel="stylesheet" href="anfrage.css">
<style>body{{margin:0;font-family:Georgia,serif;color:#1f2a27;background:#f7f5f0}} header{{display:flex;justify-content:space-between;align-items:center;padding:18px 48px;background:#fff;border-bottom:1px solid #e4e0d6}}
header b{{font-size:1.3rem}} nav a{{margin-left:26px;font-family:system-ui,sans-serif;font-size:.95rem}} .hero{{padding:70px 48px;background:#2f5d50;color:#fff}} .hero h1{{font-weight:400;font-size:2.6rem;margin:0 0 12px}}
.hero p,.sp{{font-family:system-ui,sans-serif}} .sp{{display:flex;gap:28px;padding:40px 48px}} .sp div{{flex:1;background:#fff;padding:22px;border-radius:8px;border:1px solid #e4e0d6}}</style></head>
<body><header><b>Hausarztpraxis Dr. med. Erika Beispiel</b><nav><a>Praxis</a><a>Team</a><a>Leistungen</a><a>Sprechzeiten</a><a>Kontakt</a></nav></header>
<section class="hero"><h1>Willkommen in unserer Praxis</h1><p>Musterstraße 1, 12345 Beispielstadt</p></section>
<section class="sp"><div><h3>Sprechzeiten</h3><p>Mo–Fr 8–12 Uhr<br>Mo, Di, Do 15–18 Uhr</p></div><div><h3>Rezepte und Überweisungen</h3><p>Bequem online anfragen.</p></div><div><h3>Urlaub</h3><p>Keine Schließtage geplant.</p></div></section>
{knopf}<script src="anfrage.js"></script></body></html>''', encoding='utf-8')
    return 'file://' + str(d / 'index.html')
async def anfrage_ausfuellen(pg):
    await pg.click('.ph-af-knopf')
    for art in ('rezept', 'ueberweisung'): await pg.click(f'.ph-af-kachel:has(input[value={art}])')
    for feld, wert in (('vorname', 'Jonas'), ('nachname', 'Beispiel'), ('geburtsdatum', '1968-02-14'), ('telefon', '0170 7654321')): await pg.fill(f'.ph-af [name={feld}]', wert)
    await pg.click('.ph-af-teil[data-art=rezept] .ph-af-plus')
    med = pg.locator('.ph-af-med')
    for i, (n, st, me) in enumerate((('Ramipril', '5 mg', 'N3'), ('Atorvastatin', '20 mg', 'N3'))):
        z = med.nth(i).locator('input'); await z.nth(0).fill(n); await z.nth(1).fill(st); await z.nth(2).fill(me)
    await pg.fill('.ph-af [name=fachrichtung]', 'Kardiologie'); await pg.fill('.ph-af [name=grund]', 'Belastungs-EKG')
    await pg.check('.ph-af [name=einwilligung]'); await pg.wait_for_timeout(400)

# Schaubild „Weg der Rechnung“: vier Wege (Aufruf aus T2med, Rechnung drucken, freie Eingabe, Blutabnahme) → Kassieren oder Versand → Netzwerkordner
FARBEN = {'p': ('#EEEDFE', '#534AB7', '#3C3489'), 't': ('#E1F5EE', '#0F6E56', '#085041'), 'g': ('#F1EFE8', '#5F5E5A', '#444441')}
def kasten(x, y, w, h, f, titel, zeilen):
    fill, stroke, text = FARBEN[f]
    s = f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="8" fill="{fill}" stroke="{stroke}" stroke-width="1"/>'
    mitte = y + h / 2 - (len(zeilen) * 8)
    s += f'<text x="{x + w / 2}" y="{mitte}" text-anchor="middle" dominant-baseline="central" font-weight="600" font-size="14" fill="{text}">{titel}</text>'
    for i, z in enumerate(zeilen):
        s += f'<text x="{x + w / 2}" y="{mitte + 20 + i * 16}" text-anchor="middle" dominant-baseline="central" font-size="12" fill="{stroke}">{z}</text>'
    return s
def pfeil(x1, y1, x2, y2): return f'<line x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}" stroke="#5F5E5A" stroke-width="1.5" marker-end="url(#a)"/>'
def wege_html():
    """Schaubild „Weg der Rechnung“: vier Wege in die Kasse, dann kassieren (Patient da) oder verschicken (Patient nicht da)."""
    z = [('Weg 1: Aufruf aus T2med', 52, [('p', 'T2med', ['Knopf anklicken']), ('t', 'Agent am PC', ['öffnet Praxisherz']), ('t', 'Kasse öffnet', ['mit Patient'])]),
         ('Weg 2: Rechnung drucken', 152, [('p', 'T2med', ['Rechnung drucken']), ('t', 'Drucker vKasse', ['PDF kommt an']), ('t', 'Kasse: Eingang', ['liest Betrag, Nr.'])]),
         ('Weg 3: Freie Eingabe', 252, [('t', 'Freie Eingabe', ['IGeL ohne T2med']), ('t', 'Leistung', ['aus GOÄ-Liste']), ('t', 'Rechnung', ['Endpreis, Faktor'])]),
         ('Weg 4: Blutabnahme mit Zusatzwerten', 352, [('t', 'Fragebogen', ['Patient wählt']), ('t', 'Kalender', ['Laborliste']), ('t', 'Laborauftrag', ['Preise aus Kasse'])])]
    svg = '<defs><marker id="a" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse"><path d="M2 1L8 5L2 9" fill="none" stroke="#5F5E5A" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></marker></defs>'
    for titel, y, boxen in z:
        svg += f'<text x="40" y="{y - 12}" font-size="12" fill="#5F5E5A">{titel}</text>'
        for i, (f, t, zeilen) in enumerate(boxen):
            svg += kasten(40 + i * 154, y, 130, 56, f, t, zeilen)
            if i < 2: svg += pfeil(40 + i * 154 + 132, y + 28, 40 + (i + 1) * 154 - 2, y + 28)
        svg += pfeil(480, y + 28, 500, y + 28)
    # Versandwunsch des Patienten (Fragebogen oder Unterschriftenpad) geht ebenfalls in die Kasse
    svg += '<text x="40" y="440" font-size="12" fill="#5F5E5A">Wunsch des Patienten</text>'
    svg += kasten(40, 452, 438, 56, 'g', 'Versandwunsch', ['aus Fragebogen oder Unterschriftenpad: Post oder E-Mail'])
    svg += pfeil(480, 480, 500, 480)
    svg += kasten(502, 52, 130, 456, 't', 'Kasse', ['offene Rechnung', 'mit Versandwunsch;', 'Versand auch für', 'mehrere auf einmal'])
    # rechts: Patient da = kassieren, Patient nicht da = verschicken
    svg += '<text x="680" y="40" font-size="12" fill="#5F5E5A">Patient ist da</text>'
    svg += kasten(680, 52, 190, 70, 't', 'Kassieren', ['Karte, bar oder', 'Überweisung (QR-Code)'])
    svg += '<text x="680" y="150" font-size="12" fill="#5F5E5A">Patient ist nicht da</text>'
    svg += kasten(680, 162, 190, 70, 't', 'Per Post', ['über Letterxpress,', 'auf Wunsch mit Duplikat'])
    svg += kasten(680, 246, 190, 70, 't', 'Per E-Mail', ['PDF verschlüsselt, Passwort', 'per SMS oder Geburtsdatum'])
    for y in (87, 197, 281): svg += pfeil(634, y, 678, y)
    svg += '<text x="680" y="440" font-size="12" fill="#5F5E5A">Jede Rechnung</text>'
    svg += kasten(680, 452, 190, 56, 'g', 'Netzwerkordner', ['PDF je Rechnung, nach Jahr'])
    svg += pfeil(634, 480, 678, 480)
    return f'<html><body style="margin:0;background:#fff;font-family:Inter,sans-serif"><svg xmlns="http://www.w3.org/2000/svg" width="1400" viewBox="0 0 900 540" style="display:block">{svg}</svg></body></html>'

# Schaubild „Basis und Module“ (README oben): Module, Basis, Arbeitsplätze, Updates und Freischaltung. Farben wie core.css.
MODULE = [('Kalender', 'Termine am Telefon und online vergeben, Warteliste, Arzt fällt aus'), ('Auswertung', 'Umsatz, Ziffern und Hinweise je Patient, Bescheide'),
          ('Kasse', 'Karte, bar, Überweisung, Rechnungen aus T2med, IGeL/GOÄ'), ('Terminzettel', 'Termine aus T2med auf dem Bondrucker'),
          ('Signatur', 'Unterschriften am Pad, PDF in die Akte'), ('Sono', 'Ultraschall: Warteliste, Bilder, Befund aus Bausteinen'),
          ('Qualitätsmanagement', 'QM-Handbuch, Schwarzes Brett, Besprechung, Befragung, Kühlschrank'),
          ('Aufgaben', 'Abhaklisten, Team-Tafel, Gerätebuch, Bestellung, Vorrat'), ('Personal', 'Akte, Gehalt, Zeiterfassung, Urlaub, Dienstplan'),
          ('Fragebogen', 'Fragebögen aufs Handy der Patienten, Antworten in die Akte'), ('Telefon', 'Telefonanlage, Sprachmenü, Anliegen als Text, Fenster „Anruf“'),
          ('Dokumente', 'Posteingang für Fax, Scan, E-Mail und KIM, Antwort auf dem Fax'), ('Doku', 'Gespräch aufnehmen oder diktieren, Entwurf prüfen, Aufgaben an den Empfang'),
          ('Homepage', 'Mitteilungen, Öffnungszeiten, Online-Termine, Anfragen und Stellen')]
BASIS = ['Startseite: was heute wichtig ist und wer fehlt', 'Verzeichnis: Patienten, Wünsche und Einwilligungen', 'Patientenübersicht: alles Offene auf einer Seite', 'Recall: an Vorsorge und Impfung erinnern',
         'Hausbesuche am PC und am Handy', 'Notfallruf an alle PCs', 'Texte für SMS, E-Mail und Fax', 'Zuständigkeiten mit Vertretung',
         'Öffnungszeiten, Urlaub, Vertretung, Feiertage', 'Eine Anmeldung, Passkeys, Mitarbeiterkarte', 'Benutzer, Gruppen, Rechte je Modul', 'Verbindungen: T2med, E-Mail, KIM, SMS, NAS',
         'Drucker und virtuelle Drucker', 'Schutz prüfen, Firewall und Virenschutz', 'Verschlüsselte Sicherung auf dem NAS', 'Updates je Teil, stabil oder beta']
def architektur_html():
    fest = lambda s: s.replace('E-Mail', '<span style="white-space:nowrap">E-Mail</span>')   # nie am Bindestrich umbrechen
    kachel = lambda t, z, k: f'<div class="k {k}"><b>{t}</b><span>{fest(z)}</span></div>' if z else f'<div class="k {k}"><span>{fest(t)}</span></div>'
    mod = ''.join(kachel(t, z, 'm') for t, z in MODULE)
    bas = ''.join(kachel(t, '', 'b') for t in BASIS)
    return ('<html><head><meta charset="utf-8"><style>body{margin:0;background:#f4f7f6;font-family:Inter,"DejaVu Sans",sans-serif;color:#1f2d2a}'
            '.w{padding:44px 52px}h1{margin:0;font-size:40px;color:#14524a}p.u{margin:6px 0 30px;font-size:19px;color:#5b6b67}'
            '.grid{display:grid;grid-template-columns:2fr 1fr;gap:28px}.box{background:#fff;border:1px solid #dfe7e4;border-radius:18px;padding:20px 22px}'
            'h2{margin:0 0 14px;font-size:15px;letter-spacing:.08em;text-transform:uppercase;color:#5b6b67}'
            '.ks{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.k{border-radius:12px;padding:12px 14px;font-size:14px;line-height:1.35}'
            '.m:last-child:nth-child(4n+1){grid-column:1/-1}.m:nth-child(4n+1):nth-last-child(2),.m:last-child:nth-child(4n+2){grid-column:span 2}.k b{display:block;font-size:16px;margin-bottom:3px}.m{background:#e1f5ee;border:1px solid #9fd3c0;color:#0b4a3c}'
            '.b{background:#eef2f1;border:1px solid #d3dcd9}.p{background:#fff7e6;border:1px solid #f0d9a4}.pfeil{text-align:center;color:#5b6b67;font-size:14px;margin:10px 0}'
            '.stack{display:flex;flex-direction:column;gap:12px}.vm{margin-top:18px;text-align:center;border:1px solid #c9d4d0;border-radius:40px;padding:12px;background:#fff;font-size:15px}'
            '</style></head><body><div class="w"><h1>Praxisherz: Basis und Module</h1><p class="u">Ein Server für die Praxis: die Basis einmal, die Module einzeln dazu – alles im Browser.</p>'
            f'<div class="grid"><div><div class="box"><h2>Module (einzeln installierbar)</h2><div class="ks">{mod}</div></div>'
            '<div class="pfeil">↓ melden Rechte, Drucker, Dienste und Verbindungen selbst an</div>'
            f'<div class="box"><h2>Basis (einmal für alle Module)</h2><div class="ks">{bas}</div></div>'
            '<div class="vm">Praxisserver: virtuelle Maschine mit Ubuntu Server 26.04 LTS – mindestens 2 Kerne, 4 GB, 30 GB; empfohlen 4 Kerne, 8 GB, 200 GB</div></div>'
            '<div class="stack"><div class="box"><h2>Arbeitsplätze</h2><div class="stack">'
            + kachel('Praxisherz-Agent', 'ein Programm je PC (Windows, Mac, Linux): Aufruf aus T2med, virtuelle Drucker, „Akte öffnen“, Fenster „Anruf“', 'p')
            + kachel('T2med', 'öffnet Praxisherz mit dem aktuellen Patienten; Befunde, Unterschriften und Fragebögen kommen in die Akte', 'p')
            + kachel('Handy und Tablet', 'Hausbesuche unterwegs, Aufgaben, Fragebögen für Patienten', 'p')
            + '</div></div><div class="box"><h2>T2med-Server (freiwillig)</h2><div class="stack">'
            + kachel('Praxisherz-Agent am T2med-Server', 'liest nachts die Datensicherung von T2med für Auswertung und Hinweise; in T2med ändert er dabei nichts', 'p')
            + '</div></div><div class="box"><h2>Im Internet (freiwillig)</h2><div class="stack">'
            + kachel('Briefkasten', 'eigene Subdomain für Fragebögen; die Antworten liegen dort nur verschlüsselt, der Praxisserver holt sie ab', 'p')
            + kachel('Homepage der Praxis', 'Plugin für WordPress: Mitteilungen, Zeiten und freie Termine; Anfragen liegen dort nur verschlüsselt', 'p')
            + '</div></div><div class="box"><h2>Updates</h2><div class="stack">'
            + kachel('Geprüfte Updates', 'mit Sicherung vorher, bei einem Fehler zurück auf den alten Stand', 'b')
            + kachel('Freischaltung', 'freiwillig: Zusatzinhalte und die Zuordnungsdatei für die Zahlen aus T2med', 'b')
            + '</div></div></div></div></div></body></html>')
# Bilder mit Beträgen, die auch auf praxisherz.de stehen: sichtbarer Hinweis, dass alle Zahlen erfunden sind
ZUFALL = {'auswertung-zuschlaege', 'auswertung-vorhaltepauschale'}
ZUFALL_JS = """(()=>{const d=document.createElement('div');d.textContent='Zufallszahlen: alle Zahlen und Namen erfunden';
d.setAttribute('style','position:absolute;top:50px;right:55px;z-index:9999;padding:7px 16px;border:1px solid #d69e2e;border-radius:8px;background:#fff3cd;color:#7a4b00;font:600 15px/1.3 Inter,system-ui,sans-serif');
document.body.appendChild(d);})()"""
JS = {
  'dokumente-lesen': "document.querySelector('.dk-dokkopf [data-dk-lesen]')?.click();scrollTo(0,0)",
  # Scores: erfundenen Patienten von Hand wählen (liegt im sessionStorage des Tabs), damit Angaben und Verlauf zu sehen sind
  'fragebogen-scores': "if(!(Praxisherz.patient.lesen()||{}).quelle){const p={vorname:'Max',nachname:'Mustermann',name:'Max Mustermann',geburtsdatum:'1970-04-01',quelle:'hand'};sessionStorage.setItem('sc-patient',JSON.stringify({...p,geschlecht:'m'}));Praxisherz.patient.waehlen(p);location.reload()}",
  'terminzettel': "document.querySelectorAll('main details.fold').forEach(d=>{d.open=/Kalender-QR|Absage|Urlaube/.test(d.querySelector('summary').textContent)})",
  'signatur-pads': "[...document.querySelectorAll('.einst-nav button, .einst-nav a')].find(b=>/Unterschriftenpad/.test(b.textContent))?.click();document.querySelectorAll('main details').forEach(d=>{d.open=/Unterschriftenpads/.test(d.querySelector('summary').textContent)})",
  # Die Einstellungen zeigen immer einen Bereich: links den gewünschten wählen
  'signatur-software': "[...document.querySelectorAll('.einst-nav button, .einst-nav a')].find(b=>/Unterschriftenpad/.test(b.textContent))?.click();document.querySelectorAll('main details').forEach(d=>{d.open=/Pad-Software/.test(d.querySelector('summary').textContent);if(/Unterschriftenpads/.test(d.querySelector('summary').textContent))d.hidden=true})",
}
VERSAND = {'kasse-versand-mail', 'kasse-versand-post', 'kasse-sammelversand'}
async def versand_an(route, zuerst='mail'):
    # Vorschau ohne Letterxpress und E-Mail-Verbindung: Antworten der API so ändern, als wären beide eingerichtet (Testmodus).
    try: aktion = json.loads(route.request.post_data or '{}').get('action')
    except ValueError: aktion = None
    antwort = await route.fetch()
    try: d = await antwort.json()
    except ValueError: return await route.fulfill(response=antwort)
    stand = {'email': True, 'passwort': 'sms', 'sms': True, 'live': False}
    if aktion == 'state':
        d['letter'] = {**(d.get('letter') or {}), 'enabled': True, 'mode': 'test'}; d['versand'] = stand
        for r in d.get('invoices') or []:
            r['postable'] = True; r.setdefault('letter', {}).update(postable=True, locked=False)
            r['versand'] = {'gespeichert': True, 'weg': zuerst, 'duplikat': zuerst == 'post', 'passwort': 'sms' if zuerst == 'mail' else '',
                            'email': 'max.mustermann@example.org', 'handy': '0170 1234567'}   # Karte oben und Liste links nennen denselben Weg
    if aktion == 'open_inbox':
        d['letter'] = {'enabled': True, 'mode': 'test'}; d['versand'] = stand; d.setdefault('rights', {})['letter'] = True
        wege = [{'weg': 'mail', 'duplikat': False}, {'weg': 'post', 'duplikat': True}]
        if zuerst == 'post': wege.reverse()
        for i, r in enumerate(d.get('items') or []): r['versand'] = wege[i % 2]
    if aktion == 'processed': d.setdefault('rights', {})['letter'] = True
    await route.fulfill(response=antwort, json=d)
async def versand_bild(pg, name):
    f = next(x for x in pg.frames if 'kassieren' in x.url)
    if name == 'kasse-sammelversand':
        await pg.evaluate("document.querySelectorAll('#inbox input.versand-wahl').forEach(k=>{if(!k.checked)k.click()})"); await pg.wait_for_timeout(800)
        await pg.evaluate("[...document.querySelectorAll('#versand-leiste button')].find(b=>/verschicken/.test(b.textContent))?.click()")
    else:
        weg = 'mail' if name == 'kasse-versand-mail' else 'post'
        await f.evaluate(f"document.querySelector('.invoice-weg input[value={weg}]')?.click()"); await pg.wait_for_timeout(1200)
        if weg == 'mail':
            await f.evaluate("(()=>{const fs=[...document.querySelectorAll('.invoice-line input')].filter(i=>i.offsetParent&&/email|tel|text/.test(i.type));"
                             "const set=(i,v)=>{i.value=v;i.dispatchEvent(new Event('input',{bubbles:true}))};if(fs[0])set(fs[0],'max.mustermann@example.org');if(fs[1])set(fs[1],'0170 1234567')})()")
    await pg.wait_for_timeout(1000)
async def modul_antwort(route):
    """Startseite der Basis: Hinweise und Aufträge der Module aus der Modul-Vorschau, angemeldet ist Carla (MFA)."""
    u = urllib.parse.urlsplit(route.request.url)
    if u.path.split('/')[1] == 'personal': return await route.fulfill(json={'hinweise': []})   # sonst wird das Bild zu lang
    ziel = (K if u.path.startswith('/kasse/') else M) + u.path + '?' + (u.query + '&' if u.query else '') + 'als=carla'
    antwort = await route.fetch(url=ziel)
    if u.path == '/qm/hinweise' and antwort.ok: return await route.fulfill(json={**await antwort.json(), 'hinweise': []})   # nur die Team-Ecke
    await route.fulfill(response=antwort)
async def eingerichtet(route):
    """Kasse wie nach abgeschlossener Einrichtung: keine rote Zahl an „Einstellungen“ (SumUp und T2med laufen in der Vorschau nur im Testmodus)."""
    if 'setup_count' not in (route.request.post_data or ''): return await route.fallback()
    antwort = await route.fetch(); d = await antwort.json()
    await route.fulfill(response=antwort, json={**d, 'count': 0})
async def auf(pg, auswahl, warten=600):
    await pg.locator(auswahl).first.click(); await pg.mouse.move(2, 2)
    await pg.evaluate('scrollTo(0, 0)'); await pg.wait_for_timeout(warten)
async def bogen_waehlen(pg):
    """Fragebogen: Patient aus dem Verzeichnis und zwei Bögen gewählt."""
    await pg.locator('#fb-patient input[type=search], #fb-patient input').first.fill('Mustermann'); await pg.wait_for_timeout(1200)
    await pg.locator('#fb-patient').get_by_text('Mustermann, Max').first.click(); await pg.wait_for_timeout(1200)
    for i in (0, 1): await pg.locator('.fb-kachel input[type=checkbox]:visible').nth(i).check()
    await pg.mouse.move(2, 2); await pg.evaluate('scrollTo(0, 0)'); await pg.wait_for_timeout(500)
async def vertrag_waehlen(pg):
    """Signatur: Patientin aus dem Verzeichnis, Vorlage und Pad gewählt."""
    await pg.locator('#n-phwahl input').first.fill('Musterfrau'); await pg.wait_for_timeout(1200)
    await pg.locator('#n-phwahl').get_by_text('Musterfrau, Erika').first.click(); await pg.wait_for_timeout(1200)
    await pg.locator('.us-korb select').first.select_option(index=1)
    await pg.mouse.move(2, 2); await pg.evaluate('scrollTo(0, 0)'); await pg.wait_for_timeout(1500)
async def termin_waehlen(pg):
    """Kalender: Patientin aus dem Verzeichnis, Blutabnahme in sechs Wochen am Vormittag (vergeben wird nichts)."""
    await pg.locator('.pk-platz input[type=search]').fill('Musterfrau Lena'); await pg.locator('.ph-treffer li[data-i]').first.click(); await pg.wait_for_timeout(1200)
    for t in ('Blutabnahme', '6 Wochen', 'vormittags'): await pg.get_by_text(t, exact=True).first.click(); await pg.wait_for_timeout(900)
    await pg.mouse.move(2, 2); await pg.evaluate('scrollTo(0, 0)'); await pg.wait_for_timeout(300)
async def tag_geklaert(pg):
    """Kalender: Die beiden Buchungen von der Homepage sind schon geklärt, sonst füllt der Hinweis die halbe Seite."""
    while await pg.locator('.kal-klaeren button:has-text("Erledigt")').count(): await pg.locator('.kal-klaeren button:has-text("Erledigt")').first.click(); await pg.wait_for_timeout(1000)
    await pg.locator('.start-tools a', has_text='Tag').first.click(); await pg.wait_for_timeout(1000); await pg.mouse.move(2, 2); await pg.evaluate('scrollTo(0, 0)'); await pg.wait_for_timeout(300)
async def liste_anrufen(pg):
    """Telefonliste: ein Patient wird gerade angerufen, seine Zeile zeigt die nächsten freien Zeiten."""
    await pg.locator('.kal-tl-z', has_text='Muster, Otto').first.get_by_role('button', name='Anrufen').click()
    await pg.mouse.move(2, 2); await pg.evaluate('scrollTo(0, 0)'); await pg.wait_for_timeout(1500)
async def bogen_handy(pg):
    """Aufnahmebogen am Handy des Patienten: Geburtsdatum, dann bis zu den Erkrankungen, zwei angekreuzt (abgeschickt wird nichts)."""
    await pg.locator('input[type=date]').fill('1970-04-01'); await pg.get_by_role('button', name='Beginnen').click(); await pg.wait_for_timeout(600)
    await pg.get_by_role('button', name='Weiter').click(); await pg.wait_for_timeout(600)      # Titel und Einleitung erst nach dem Geburtsdatum
    await pg.locator('main textarea').first.fill('Husten seit zwei Wochen'); await pg.get_by_role('button', name='Weiter').click(); await pg.wait_for_timeout(600)
    for t in ('Bluthochdruck', 'Asthma'): await pg.get_by_text(t).first.click()
    await pg.wait_for_timeout(400); await pg.evaluate('scrollTo(0, 0)')
async def daten_tablet(pg):
    """„Daten prüfen“ am Tablet der Anmeldung: Geburtsdatum eingeben, dann die Seite „Stimmen Ihre Daten?“."""
    await pg.get_by_text('Kurze Prüfung Ihrer Daten für').wait_for(timeout=20000)
    for name, wert in (('Tag', '01'), ('Monat', '04'), ('Jahr', '1970')): await pg.get_by_label(name).fill(wert)
    await pg.get_by_role('button', name='Das bin ich').click()
    await pg.get_by_role('heading', name='Stimmen Ihre Daten?').wait_for(); await pg.wait_for_timeout(500)
async def bewerben(pg):
    """Formular der Stellenliste auf der erfundenen Homepage ausfüllen (abgeschickt wird nichts)."""
    await pg.get_by_label('Bewerbung schicken: Famulatur').click(); await pg.wait_for_timeout(800)
    for feld, wert in (('vorname', 'Lena'), ('nachname', 'Beispiel'), ('email', 'lena@example.org'), ('telefon', '0170 0000000'), ('uni', 'Universität Musterstadt'), ('semester', '7'),
                       ('adresse', 'Beispielweg 1, 12345 Musterstadt'), ('ziele', 'Sicherer im Ultraschall werden')): await pg.fill(f'[name={feld}]', wert)
    await pg.locator('[name=famulatur]').select_option(index=1)
    for i in (2, 3): await pg.locator('.ph-bw-woche').nth(i).click()
    await pg.wait_for_timeout(400)
# Klicks und Eingaben vor der Aufnahme (Name → Schritte)
AKTIONEN = {
  'fragebogen-handy': bogen_handy, 'fragebogen-tablet': daten_tablet, 'homepage-bewerbung': bewerben,
  'telefon-email': lambda pg: auf(pg, 'button:has-text("Antworten"), summary:has-text("Antworten"), a:has-text("Antworten")'),
  'signatur-vorgaenge': vertrag_waehlen, 'kalender-vergeben': termin_waehlen, 'kalender-tag': tag_geklaert, 'kalender-telefonliste': liste_anrufen,
  'kalender-ausfall': lambda pg: auf(pg, '.kal-af-termine > summary', 300),
  'kasse-einstellungen': lambda pg: auf(pg, '.einst-nav >> text=Versand'),
  'fragebogen-start': bogen_waehlen,
  'dokumente-antwort': lambda pg: auf(pg, 'button:has-text("Medikation wie bisher")', 1500),
  'dokumente-mitteilen': lambda pg: auf(pg, 'summary:has-text("Mitteilen")'),
}
async def main():
    only = sys.argv[3:]
    OUT.mkdir(parents=True, exist_ok=True)
    server = []
    try: kalender = kalender_starten([s[0] for s in shots if s[0] in KALENDER and (not only or s[0] in only)], server)
    except BaseException: kalender_beenden(server); raise
    async with async_playwright() as p:
        chrome = next(c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c))
        # Deutsche Oberfläche des Browsers: Datumsfelder TT.MM.JJJJ, „Datei auswählen“
        b = await p.chromium.launch(executable_path=chrome, args=['--no-proxy-server', '--no-sandbox', '--lang=de-DE'], env={**os.environ, 'LANG': 'de_DE.UTF-8', 'LANGUAGE': 'de', 'LC_ALL': 'de_DE.UTF-8'})
        platz = asyncio.Semaphore(4)   # vier Seiten gleichzeitig

        async def bild(name, url, w, h):
            async with platz:
                url = kalender.get(name, url)
                handy = {'is_mobile': True, 'has_touch': True, 'device_scale_factor': 2} if w < 760 else {}
                pg = await b.new_page(viewport={'width': w, 'height': h}, locale='de-DE', timezone_id='Europe/Berlin', **handy)
                if os.environ.get('BILDER_VERSATZ'): await pg.clock.install(time=datetime.datetime.fromtimestamp(JETZT, datetime.timezone.utc))
                if url and url.startswith(L): await pg.route(re.compile(re.escape(L) + '/(kasse|terminzettel|signatur|qm|tasks|personal|fragebogen|telefon|dokumente|sono|homepage|kalender|auswertung|doku)/'), modul_antwort)
                if name in VERSAND: await pg.route('**/api.php', lambda r: versand_an(r, 'post' if name == 'kasse-versand-post' else 'mail'))
                if url and url.startswith(K): await pg.route('**/api.php', eingerichtet)
                if name == 'homepage-anfrage':
                    await pg.goto(anfrage_seite()); await pg.wait_for_timeout(500); await anfrage_ausfuellen(pg)
                    await pg.screenshot(path=str(OUT / (name + '.png'))); await pg.close(); print(name); return
                if name in ('weg-der-rechnung', 'architektur'):
                    await pg.set_content(wege_html() if name == 'weg-der-rechnung' else architektur_html()); await pg.wait_for_timeout(500)
                    await pg.screenshot(path=str(OUT / (name + '.png')), full_page=True); await pg.close(); print(name); return
                await pg.goto(url, wait_until='load')
                try: await pg.wait_for_load_state('networkidle', timeout=6000)
                except Zeitablauf: pass   # Seiten, die dauernd nachfragen, kommen nie zur Ruhe
                await pg.wait_for_timeout(1500)
                if name in ('kasse-igel', 'kasse-goae'):
                    await pg.click('#free-entry'); await pg.wait_for_timeout(1500)
                    f = next(x for x in pg.frames if 'kassieren' in x.url)
                    if name == 'kasse-igel':
                        boxen = pg.frame_locator('iframe').locator('#services input[type=checkbox]'); await boxen.nth(1).check(); await boxen.nth(2).check()
                    else:
                        await f.evaluate("document.getElementById('manage-toggle').click()"); await pg.wait_for_timeout(1500)
                        await f.fill('#service-label', 'Ultraschall Schilddrüse'); await f.evaluate("document.getElementById('goae-fields').open=true")
                        await f.fill('#service-goae', '410'); await pg.wait_for_timeout(1200)
                        await f.get_by_text('Einfachsatz und Rahmen übernehmen').click(); await pg.wait_for_timeout(600)
                        await f.fill('#service-target', '30,00'); await f.dispatch_event('#service-target', 'input'); await pg.wait_for_timeout(900)
                        await f.evaluate("document.querySelector('label[for=service-base]').scrollIntoView({block:'start'});document.getElementById('service-target').blur()")
                    await pg.wait_for_timeout(700)
                if name in JS: await pg.evaluate(JS[name]); await pg.wait_for_timeout(1200)
                if name in ZUFALL: await pg.evaluate(ZUFALL_JS); await pg.wait_for_timeout(200)
                if name in VERSAND: await versand_bild(pg, name)
                if name in AKTIONEN: await AKTIONEN[name](pg)
                if name == 'kasse-ablage':
                    await pg.evaluate("document.querySelectorAll('details').forEach(d=>{if(d.querySelector('#s-invoice_export')||d.id==='s-invoice_export')d.open=true})")
                    await pg.evaluate("(()=>{const c=document.querySelector('#s-invoice_export input[type=checkbox]'); if(c&&!c.checked){c.click();}})()"); await pg.evaluate("(()=>{const s=document.querySelector('#s-invoice_export select[name=when]'); if(s){s.value='received'; s.dispatchEvent(new Event('change',{bubbles:true}));}})()"); await pg.wait_for_timeout(600)
                    await pg.evaluate("location.hash = 's-invoice_export'"); await pg.wait_for_timeout(300)
                    loc = pg.locator('#s-invoice_export'); await loc.scroll_into_view_if_needed(); await loc.screenshot(path=str(OUT / (name + '.png')))
                else:
                    await pg.screenshot(path=str(OUT / (name + '.png')), full_page=False)
                await pg.close(); print(name)
        try: await asyncio.gather(*(bild(*s) for s in shots if not only or s[0] in only))
        finally: kalender_beenden(server)
        await b.close()
asyncio.run(main())
