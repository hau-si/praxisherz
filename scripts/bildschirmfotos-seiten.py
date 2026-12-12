import asyncio, pathlib, sys
from playwright.async_api import async_playwright
# Bildschirmfotos aller Seiten mit erfundenen Daten (Aufruf durch scripts/bildschirmfotos.sh): python3 scripts/bildschirmfotos-seiten.py <Zielordner> <Ordner der Basis-Seiten> [Name …]
# Benötigt Playwright für Python und Chrome/Chromium. Kasse läuft auf Port 8099, Terminzettel, Signatur, QM, Tasks, Fax, Telefon und Homepage auf 8098 (Vorschau-Server des Skripts).
import os
OUT = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else 'docs/screenshots')
B = 'file://' + (sys.argv[2] if len(sys.argv) > 2 else '/tmp/basis').rstrip('/') + '/'
K = 'http://127.0.0.1:8099'
M = 'http://127.0.0.1:8098'
shots = [
  ('anmelden', B+'anmelden.html', 1200, 640), ('start', B+'start.html', 1200, 760), ('einrichtung', B+'einrichtung.html', 1200, 1150),
  ('starter', B+'starter.html', 1200, 1000), ('verbindungen', B+'verbindungen.html', 1200, 1250), ('updates', B+'updates.html', 1200, 700),
  ('benutzer', B+'benutzer.html', 1200, 760), ('gruppen', B+'gruppen.html', 1200, 1250), ('konto', B+'konto.html', 1200, 1200),
  ('zeiten', B+'zeiten.html', 1280, 1250), ('feiertage', B+'feiertage.html', 1280, 900), ('bereitschaftsdienst', B+'bereitschaftsdienst.html', 1280, 900),
  ('aushang', B+'aushang.html', 1280, 1100), ('karten', B+'karten.html', 1280, 1100),
  ('kasse-start', K+'/kasse/', 1280, 860), ('kasse-vorgaenge', K+'/kasse/vorgaenge', 1280, 760), ('kasse-einstellungen', K+'/kasse/einstellungen', 1280, 1100),
  ('kasse-ablage', K+'/kasse/einstellungen#praxis', 1100, 900),
  ('kasse-versand-mail', K+'/kasse/', 1280, 940), ('kasse-versand-post', K+'/kasse/', 1280, 940), ('kasse-sammelversand', K+'/kasse/', 1280, 940),
  ('kasse-igel', K+'/kasse/', 1280, 1000), ('kasse-goae', K+'/kasse/', 1280, 1000), ('weg-der-rechnung', None, 1400, 690), ('architektur', None, 1600, 900),
  ('terminzettel', M+'/terminzettel/', 1280, 1720), ('signatur-vorgaenge', M+'/signatur/', 1280, 900), ('signatur-pads', M+'/signatur/einstellungen', 1280, 1250), ('signatur-software', M+'/signatur/einstellungen', 1280, 1150),
  ('signatur-editor', M+'/signatur/editor', 1440, 1000),
  ('qm-lesemappe', M+'/qm/?als=carla', 1280, 820), ('qm-handbuch', M+'/qm/handbuch?d=2', 1440, 1000), ('qm-dokument', M+'/qm/dokument/2?als=carla', 1280, 900),
  ('qm-editor', M+'/qm/dokument/2?bearbeiten=1', 1280, 1100), ('qm-import', M+'/qm/import', 1280, 860), ('qm-befragung', M+'/qm/befragung', 1280, 1500),
  ('tasks-start', M+'/tasks/?als=carla', 1280, 900), ('tasks-team', M+'/tasks/team', 1440, 900), ('tasks-geraete', M+'/tasks/geraete', 1280, 700), ('tasks-bestellung', M+'/tasks/bestellung?als=carla', 1280, 900), ('tasks-vorrat', M+'/tasks/vorrat?als=carla', 1280, 800), ('tasks-ablaeufe', M+'/tasks/ablaeufe?als=carla', 1280, 900),
  ('personal-team', M+'/personal/team?id=1&reiter=vertrag', 1440, 1000), ('personal-fristen', M+'/personal/team?ansicht=fristen', 1280, 900), ('personal-urlaub', M+'/personal/urlaub', 1440, 1000), ('personal-dienstplan', M+'/personal/dienstplan', 1440, 1000), ('personal-start', M+'/personal/?als=carla', 1280, 900), ('personal-zeiten', M+'/personal/team?ansicht=zeiten', 1280, 800),
  ('fax-senden', M+'/fax/', 1280, 980), ('fax-eingang', M+'/fax/eingang', 1280, 560),
  ('telefon-vorgaenge', M+'/telefon/', 1720, 1000), ('telefon-statistik', M+'/telefon/statistik', 1280, 1130),
  ('telefon-anlage', M+'/telefon/anlage', 1280, 860), ('telefon-einstellungen', M+'/telefon/einstellungen?b=rufnummern', 1280, 900),
  ('telefon-sprachablauf', M+'/telefon/sprachmenue', 1280, 1300), ('telefon-anrufe', M+'/telefon/anrufe', 1280, 800), ('telefon-rufgruppen', M+'/telefon/rufgruppen', 1280, 1000), ('telefon-telefonbuch', M+'/telefon/telefonbuch?id=4', 1280, 900), ('telefon-tasten', M+'/telefon/einstellungen?b=tasten', 1440, 1000),
  ('dokumente-start', M+'/dokumente/?id=1', 1720, 1100), ('dokumente-einstellungen', M+'/dokumente/einstellungen', 1280, 900),
  ('sono-start', M+'/sono/?id=3', 1440, 1000), ('sono-vergleich', M+'/sono/?id=3&vgl=2', 1440, 1000), ('sono-geraete', M+'/sono/einstellungen?g=1', 1280, 1250), ('sono-bausteine', M+'/sono/bausteine?art=abdomen', 1440, 1000),
  ('fragebogen-start', M+'/fragebogen/', 1440, 1000), ('fragebogen-editor', M+'/fragebogen/vorlagen?id=1', 1440, 1000),
  ('fragebogen-scores', M+'/fragebogen/scores', 1440, 1000), ('fragebogen-score-editor', M+'/fragebogen/vorlagen?art=scores&score=1', 1440, 1000),
  ('homepage-mitteilungen', M+'/homepage/', 1440, 900), ('homepage-oeffnungszeiten', M+'/homepage/oeffnungszeiten', 1440, 1100),
]

# Schaubild „Weg der Rechnung“: drei Wege (T2med-Verbindungsklick, Rechnung drucken, IGeL-Modul) → Kassieren → Netzwerkordner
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
    """Schaubild „Weg der Rechnung“: drei Wege in die Kasse, dann kassieren (Patient da) oder verschicken (Patient nicht da)."""
    z = [('Weg 1: Verbindungsklick', 52, [('p', 'T2med', ['Knopf anklicken']), ('t', 'Starter am PC', ['ein Schlüssel']), ('t', 'Kasse öffnet', ['mit Patient'])]),
         ('Weg 2: Rechnung drucken', 152, [('p', 'T2med', ['Rechnung drucken']), ('t', 'Drucker vKasse', ['PDF kommt an']), ('t', 'Kasse: Eingang', ['liest Betrag, Nr.'])]),
         ('Weg 3: Freie Eingabe', 252, [('t', 'Freie Eingabe', ['IGeL ohne T2med']), ('t', 'Leistung', ['aus GOÄ-Liste']), ('t', 'Rechnung', ['Endpreis, Faktor'])])]
    svg = '<defs><marker id="a" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse"><path d="M2 1L8 5L2 9" fill="none" stroke="#5F5E5A" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></marker></defs>'
    for titel, y, boxen in z:
        svg += f'<text x="40" y="{y - 12}" font-size="12" fill="#5F5E5A">{titel}</text>'
        for i, (f, t, zeilen) in enumerate(boxen):
            svg += kasten(40 + i * 154, y, 130, 56, f, t, zeilen)
            if i < 2: svg += pfeil(40 + i * 154 + 132, y + 28, 40 + (i + 1) * 154 - 2, y + 28)
        svg += pfeil(480, y + 28, 500, y + 28)
    # Versandwunsch des Patienten (Fragebogen oder Unterschriftenpad) geht ebenfalls in die Kasse
    svg += '<text x="40" y="340" font-size="12" fill="#5F5E5A">Wunsch des Patienten</text>'
    svg += kasten(40, 352, 438, 56, 'g', 'Versandwunsch', ['aus Fragebogen oder Unterschriftenpad: Post oder E-Mail'])
    svg += pfeil(480, 380, 500, 380)
    svg += kasten(502, 52, 130, 356, 't', 'Kasse', ['offene Rechnung', 'mit Versandwunsch;', 'Versand auch für', 'mehrere auf einmal'])
    # rechts: Patient da = kassieren, Patient nicht da = verschicken
    svg += '<text x="680" y="40" font-size="12" fill="#5F5E5A">Patient ist da</text>'
    svg += kasten(680, 52, 190, 70, 't', 'Kassieren', ['Karte, bar oder', 'Überweisung (QR-Code)'])
    svg += '<text x="680" y="150" font-size="12" fill="#5F5E5A">Patient ist nicht da</text>'
    svg += kasten(680, 162, 190, 70, 't', 'Per Post', ['über Letterxpress,', 'auf Wunsch mit Duplikat'])
    svg += kasten(680, 246, 190, 70, 't', 'Per E-Mail', ['PDF verschlüsselt, Passwort', 'per SMS oder Geburtsdatum'])
    for y in (87, 197, 281): svg += pfeil(634, y, 678, y)
    svg += '<text x="680" y="344" font-size="12" fill="#5F5E5A">Jede Rechnung</text>'
    svg += kasten(680, 352, 190, 56, 'g', 'Netzwerkordner', ['PDF je Rechnung, nach Jahr'])
    svg += pfeil(634, 380, 678, 380)
    return f'<html><body style="margin:0;background:#fff;font-family:Inter,sans-serif"><svg xmlns="http://www.w3.org/2000/svg" width="1400" viewBox="0 0 900 440" style="display:block">{svg}</svg></body></html>'

# Schaubild „Basis und Module“ (README oben): Module, Basis, Arbeitsplätze, Updates und Lizenz. Farben wie core.css.
MODULE = [('Kasse', 'Karte, bar, Überweisung, Rechnungen aus T2med, IGeL/GOÄ'), ('Terminzettel', 'Termine aus T2med auf dem Bondrucker'),
          ('Signatur', 'Unterschriften am Pad, PDF in die Akte'), ('Sono', 'Ultraschall: Warteliste, Bilder, Befund aus Bausteinen'),
          ('Qualitätsmanagement', 'QM-Handbuch, vidieren, Lesebestätigung'),
          ('Aufgaben', 'Abhaklisten, Team-Tafel, Gerätebuch, Bestellung, Vorrat'), ('Personal', 'Akte, Gehalt, Zeiterfassung, Urlaub, Dienstplan'),
          ('Fragebogen', 'Fragebögen aufs Handy der Patienten, Antworten in die Akte'), ('Telefon', 'Telefonanlage, Sprachmenü, Anliegen als Text'),
          ('Fax', 'Faxdrucker, Telefonbuch, Faxeingang'), ('Homepage', 'Mitteilungen und Öffnungszeiten auf die Homepage')]
BASIS = ['Eine Anmeldung, Passkeys, OTP für Admins', 'Benutzer, Gruppen, Rechte je Modul', 'Firewall und Netzwerk', 'Verbindungen: T2med, E-Mail, SMS, NAS',
         'Öffnungszeiten, Feiertage, Bereitschaftsdienst', 'Drucker und virtuelle Drucker', 'Verschlüsselte Sicherung auf dem NAS', 'Updates je Teil, stabil oder beta']
def architektur_html():
    kachel = lambda t, z, k: f'<div class="k {k}"><b>{t}</b><span>{z}</span></div>' if z else f'<div class="k {k}"><span>{t}</span></div>'
    mod = ''.join(kachel(t, z, 'm') for t, z in MODULE)
    bas = ''.join(kachel(t, '', 'b') for t in BASIS)
    return ('<html><head><meta charset="utf-8"><style>body{margin:0;background:#f4f7f6;font-family:Inter,"DejaVu Sans",sans-serif;color:#1f2d2a}'
            '.w{padding:44px 52px}h1{margin:0;font-size:40px;color:#14524a}p.u{margin:6px 0 30px;font-size:19px;color:#5b6b67}'
            '.grid{display:grid;grid-template-columns:2fr 1fr;gap:28px}.box{background:#fff;border:1px solid #dfe7e4;border-radius:18px;padding:20px 22px}'
            'h2{margin:0 0 14px;font-size:15px;letter-spacing:.08em;text-transform:uppercase;color:#5b6b67}'
            '.ks{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.k{border-radius:12px;padding:12px 14px;font-size:14px;line-height:1.35}'
            '.k b{display:block;font-size:16px;margin-bottom:3px}.m{background:#e1f5ee;border:1px solid #9fd3c0;color:#0b4a3c}'
            '.b{background:#eef2f1;border:1px solid #d3dcd9}.p{background:#fff7e6;border:1px solid #f0d9a4}.pfeil{text-align:center;color:#5b6b67;font-size:14px;margin:10px 0}'
            '.stack{display:flex;flex-direction:column;gap:12px}.vm{margin-top:18px;text-align:center;border:1px solid #c9d4d0;border-radius:40px;padding:12px;background:#fff;font-size:15px}'
            '</style></head><body><div class="w"><h1>Praxisherz: Basis und Module</h1><p class="u">Ein Server für die Praxis: die Basis einmal, die Module einzeln dazu – alles im Browser.</p>'
            f'<div class="grid"><div><div class="box"><h2>Module (einzeln installierbar)</h2><div class="ks">{mod}</div></div>'
            '<div class="pfeil">↓ melden Rechte, Drucker, Dienste und Verbindungen selbst an</div>'
            f'<div class="box"><h2>Basis (einmal für alle Module)</h2><div class="ks">{bas}</div></div>'
            '<div class="vm">Praxisserver: virtuelle Maschine mit Ubuntu Server 26.04 LTS – mindestens 2 Kerne, 4 GB, 50 GB; empfohlen 4 Kerne, 8 GB, 200 GB</div></div>'
            '<div class="stack"><div class="box"><h2>Arbeitsplätze</h2><div class="stack">'
            + kachel('Praxisherz-Agent', 'ein Programm je PC: Starter für T2med, Zertifikat, virtuelle Drucker, „Akte öffnen“', 'p')
            + kachel('T2med', 'startet Kasse, Signatur, Sono, Fragebogen und Telefon mit dem aktuellen Patienten', 'p')
            + '</div></div><div class="box"><h2>Updates und Lizenz</h2><div class="stack">'
            + kachel('Signierte Releases', 'Sicherung vor jedem Update, Rücksprung bei Fehlern', 'b')
            + kachel('Lizenzserver', 'Lizenzschlüssel, monatliche Prüfung, Updates nur mit gültigem Schlüssel', 'b')
            + '</div></div></div></div></div></body></html>')
JS = {
  # Scores: erfundenen Patienten von Hand wählen (liegt im sessionStorage des Tabs), damit Angaben und Verlauf zu sehen sind
  'fragebogen-scores': "if(!sessionStorage.getItem('sc-patient')){sessionStorage.setItem('sc-patient',JSON.stringify({name:'Max Mustermann',geburtsdatum:'1950-04-01',geschlecht:'m'}));location.reload()}",
  'terminzettel': "document.querySelectorAll('main p.fehler').forEach(e=>{if(/Bondrucker/.test(e.textContent))e.remove()});document.querySelectorAll('details.fold').forEach((d,i)=>{if(i<2)d.open=true})",
  'signatur-pads': "document.querySelectorAll('main details').forEach(d=>{d.open=/Unterschriftenpads/.test(d.querySelector('summary').textContent)})",
  'signatur-software': "document.querySelectorAll('main details').forEach(d=>{d.open=/Pad-Software/.test(d.querySelector('summary').textContent)})",
}
alt_name = []
VERSAND = {'kasse-versand-mail', 'kasse-versand-post', 'kasse-sammelversand'}
async def versand_an(route):
    # Vorschau ohne Letterxpress und E-Mail-Verbindung: Antworten der API so ändern, als wären beide eingerichtet (Testmodus).
    import json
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
    if aktion == 'open_inbox':
        d['letter'] = {'enabled': True, 'mode': 'test'}; d['versand'] = stand; d.setdefault('rights', {})['letter'] = True
        wege = [{'weg': 'mail', 'duplikat': False}, {'weg': 'post', 'duplikat': True}]
        for i, r in enumerate(d.get('items') or []): r['versand'] = wege[i % 2]
    if aktion == 'processed': d.setdefault('rights', {})['letter'] = True
    await route.fulfill(response=antwort, json=d)
async def versand_bild(pg, name):
    f = next(x for x in pg.frames if 'kassieren' in x.url)
    if name == 'kasse-sammelversand':
        await pg.evaluate("document.querySelectorAll('#inbox input.versand-wahl').forEach(k=>{if(!k.checked)k.click()})"); await pg.wait_for_timeout(800)
        await pg.evaluate("[...document.querySelectorAll('#versand-leiste button')].find(b=>/versenden/.test(b.textContent))?.click()")
    else:
        weg = 'mail' if name == 'kasse-versand-mail' else 'post'
        await f.evaluate(f"[...document.querySelectorAll('.pay-method input')].find(i=>i.value==='{weg}')?.click()"); await pg.wait_for_timeout(1200)
        if weg == 'mail':
            await f.evaluate("(()=>{const fs=[...document.querySelectorAll('.invoice-pay-box input')].filter(i=>i.offsetParent&&/email|tel|text/.test(i.type));"
                             "const set=(i,v)=>{i.value=v;i.dispatchEvent(new Event('input',{bubbles:true}))};if(fs[0])set(fs[0],'max.mustermann@example.org');if(fs[1])set(fs[1],'0170 1234567')})()")
    await pg.wait_for_timeout(1000)
async def main():
    only = sys.argv[3:]
    OUT.mkdir(parents=True, exist_ok=True)
    async with async_playwright() as p:
        b = await p.chromium.launch(executable_path=next(c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), args=['--no-proxy-server', '--no-sandbox'])
        for name, url, w, h in shots:
            if only and name not in only: continue
            pg = await b.new_page(viewport={'width': w, 'height': h})
            if name in VERSAND: await pg.route('**/api.php', versand_an)
            if name in ('weg-der-rechnung', 'architektur'):
                await pg.set_content(wege_html() if name == 'weg-der-rechnung' else architektur_html()); await pg.wait_for_timeout(500)
                await pg.screenshot(path=str(OUT / (name + '.png')), full_page=True); await pg.close(); print(name); continue
            await pg.goto(url, wait_until='networkidle'); await pg.wait_for_timeout(1500)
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
                    await f.evaluate("document.getElementById('service-base').scrollIntoView({block:'start'})")
                await pg.wait_for_timeout(700)
            if name in JS: await pg.evaluate(JS[name]); await pg.wait_for_timeout(1200)
            if name in VERSAND: await versand_bild(pg, name)
            # Kein alter Name auf den Bildern: sichtbarer Text aller Rahmen der Seite prüfen.
            for fr in pg.frames:
                text = await fr.evaluate('document.body ? document.body.innerText : ""')
                for zeile in text.splitlines():
                    if 'kienzle' in zeile.lower(): alt_name.append(f'{name}: {zeile.strip()[:120]}')
            if name == 'kasse-ablage':
                await pg.evaluate("document.querySelectorAll('details').forEach(d=>{if(d.querySelector('#s-invoice_export')||d.id==='s-invoice_export')d.open=true})")
                await pg.evaluate("(()=>{const c=document.querySelector('#s-invoice_export input[type=checkbox]'); if(c&&!c.checked){c.click();}})()"); await pg.evaluate("(()=>{const s=document.querySelector('#s-invoice_export select[name=when]'); if(s){s.value='received'; s.dispatchEvent(new Event('change',{bubbles:true}));}})()"); await pg.wait_for_timeout(600)
                await pg.evaluate("location.hash = 's-invoice_export'"); await pg.wait_for_timeout(300)
                loc = pg.locator('#s-invoice_export'); await loc.scroll_into_view_if_needed(); await loc.screenshot(path=str(OUT / (name + '.png')))
            else:
                await pg.screenshot(path=str(OUT / (name + '.png')), full_page=False)
            await pg.close(); print(name)
        await b.close()
    if alt_name:
        print('FEHLER: „Kienzle“ ist auf Bildern sichtbar:', *alt_name, sep='\n  ')
        sys.exit(1)
asyncio.run(main())
